<?php
/**
 * Фронтенд-рендеринг шорткода [events_list], выборка ближайших событий и карты.
 *
 * Ассеты регистрируются заранее, а подключаются строго на тех страницах,
 * где реально отрендерен шорткод.
 *
 * @package Events_Extension
 */

declare(strict_types=1);

namespace Events_Extension;

use DateTimeImmutable;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Класс публичной части плагина Events Extension.
 */
final class Frontend {

	/**
	 * Имя шорткода для вывода списка событий.
	 */
	public const SHORTCODE = 'events_list';

	/**
	 * Количество событий на одну страницу/порцию подгрузки по умолчанию.
	 */
	public const DEFAULT_PER_PAGE = 3;

	/**
	 * Верхний предел выборки на запрос (защита от перегрузки БД через параметры).
	 */
	public const MAX_PER_PAGE = 20;

	/**
	 * Допустимые провайдеры встроенных карт.
	 */
	public const ALLOWED_MAPS = array( 'yandex', 'google', 'none' );

	/**
	 * Хэндл стилей и скрипта фронтенда.
	 */
	private const ASSET_HANDLE = 'evext-frontend';

	/**
	 * Флаг однократной регистрации CSS/JS-ассетов.
	 *
	 * Нужен, чтобы безопасно вызывать register_assets() лениво из шорткода
	 * в блочных темах (FSE), не дублируя регистрацию на wp_enqueue_scripts.
	 *
	 * @var bool
	 */
	private bool $assets_registered = false;

	/**
	 * Флаг однократной локализации JS-конфига при нескольких шорткодах на странице.
	 *
	 * @var bool
	 */
	private bool $assets_localized = false;

	/**
	 * Регистрирует шорткод и отложенную регистрацию CSS/JS-ассетов.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Регистрирует шорткод `[events_list]`.
	 *
	 * @return void
	 */
	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

	/**
	 * Регистрирует (но не подключает глобально) CSS и JS фронтенда.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		if ( $this->assets_registered ) {
			return;
		}

		$this->assets_registered = true;

		$css_path = EVEXT_DIR . 'assets/css/frontend.css';
		$js_path  = EVEXT_DIR . 'assets/js/frontend.js';

		$css_ver = is_readable( $css_path ) ? (string) filemtime( $css_path ) : EVEXT_VERSION;
		$js_ver  = is_readable( $js_path ) ? (string) filemtime( $js_path ) : EVEXT_VERSION;

		wp_register_style(
			self::ASSET_HANDLE,
			plugins_url( 'assets/css/frontend.css', EVEXT_FILE ),
			array(),
			$css_ver
		);

		wp_register_script(
			self::ASSET_HANDLE,
			plugins_url( 'assets/js/frontend.js', EVEXT_FILE ),
			array(),
			$js_ver,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * Подключает ассеты и передаёт конфигурацию AJAX только там, где есть шорткод.
	 *
	 * @return void
	 */
	private function enqueue_assets(): void {
		// В блочных темах (FSE) template-canvas.php вызывает get_the_block_template_html()
		// и шорткоды ДО wp_head() / wp_enqueue_scripts. Ленивая регистрация гарантирует,
		// что хэндлы уже существуют для wp_enqueue_* и wp_localize_script() в обеих
		// архитектурах (FSE и Classic), при нулевой загрузке на страницах без шорткода.
		if ( ! wp_style_is( self::ASSET_HANDLE, 'registered' ) || ! wp_script_is( self::ASSET_HANDLE, 'registered' ) ) {
			$this->register_assets();
		}

		wp_enqueue_style( self::ASSET_HANDLE );
		wp_enqueue_script( self::ASSET_HANDLE );

		if ( $this->assets_localized ) {
			return;
		}

		$this->assets_localized = true;

		wp_localize_script(
			self::ASSET_HANDLE,
			'evextConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Ajax::NONCE_ACTION ),
				'action'  => Ajax::ACTION,
				'i18n'    => array(
					'loading' => __( 'Загрузка…', 'events-extension' ),
					'more'    => __( 'Показать больше', 'events-extension' ),
					'error'   => __( 'Не удалось загрузить события. Попробуйте позже.', 'events-extension' ),
					'empty'   => __( 'Больше ближайших событий нет.', 'events-extension' ),
				),
			)
		);
	}

	/**
	 * Строит WP_Query для получения ближайших опубликованных событий.
	 *
	 * Использует `wp_date( 'Y-m-d' )` с учётом часового пояса из настроек WordPress
	 * и детерминированную сортировку `(event_date ASC, ID ASC)`, чтобы события
	 * с одинаковой датой не дублировались между страницами AJAX-пагинации.
	 *
	 * @param int $paged    Номер страницы (начиная с 1).
	 * @param int $per_page Количество записей на страницу.
	 * @return WP_Query
	 */
	public static function query_upcoming_events( int $paged = 1, int $per_page = self::DEFAULT_PER_PAGE ): WP_Query {
		$safe_paged    = max( 1, $paged );
		$safe_per_page = min( self::MAX_PER_PAGE, max( 1, $per_page ) );
		$today         = wp_date( 'Y-m-d' );

		$args = array(
			'post_type'      => Post_Type::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $safe_per_page,
			'paged'          => $safe_paged,
			'meta_key'       => Post_Type::META_DATE,
			'meta_type'      => 'DATE',
			'orderby'        => array(
				'meta_value' => 'ASC',
				'ID'         => 'ASC',
			),
			'meta_query'     => array(
				array(
					'key'     => Post_Type::META_DATE,
					'value'   => is_string( $today ) ? $today : gmdate( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
			),
		);

		/**
		 * Позволяет изменить аргументы запроса ближайших событий.
		 *
		 * @param array<string, mixed> $args          Аргументы WP_Query.
		 * @param int                  $safe_paged    Номер запрашиваемой страницы.
		 * @param int                  $safe_per_page Количество записей на страницу.
		 */
		$args = (array) apply_filters( 'evext_upcoming_query_args', $args, $safe_paged, $safe_per_page );

		return new WP_Query( $args );
	}

	/**
	 * Преобразует дату из ISO `Y-m-d` в читаемый формат `дд.мм.гггг` с часовым поясом WP.
	 *
	 * Для даты без времени часовой пояс сам день не меняет, но связка `wp_timezone()` +
	 * `wp_date()` нужна для единого WP API: исключает сдвиг ±1 день при конвертации через
	 * timestamp и даёт локализацию/готовность к форматам с месяцем (`j F Y`) или временем.
	 *
	 * @param string $iso_date Дата в формате `Y-m-d`.
	 * @return string Дата в формате `d.m.Y` или исходное значение, если формат не распознан.
	 */
	public static function format_event_date( string $iso_date ): string {
		$clean = Post_Type::sanitize_date( $iso_date );

		if ( '' === $clean ) {
			return $iso_date;
		}

		$timezone = wp_timezone();
		$date     = DateTimeImmutable::createFromFormat( '!Y-m-d', $clean, $timezone );

		if ( false === $date ) {
			return $iso_date;
		}

		$formatted = wp_date( 'd.m.Y', $date->getTimestamp(), $timezone );

		return is_string( $formatted ) ? $formatted : $date->format( 'd.m.Y' );
	}

	/**
	 * Нормализует провайдера карты к одному из разрешённых значений.
	 *
	 * @param string $provider Значение провайдера (`yandex`, `google` или `none`).
	 * @return string
	 */
	public static function normalize_map_provider( string $provider ): string {
		$normalized = strtolower( sanitize_key( $provider ) );

		if ( ! in_array( $normalized, self::ALLOWED_MAPS, true ) ) {
			$normalized = 'yandex';
		}

		/**
		 * Позволяет переопределить провайдер карт для вывода событий.
		 *
		 * @param string $normalized Имя провайдера (`yandex`, `google`, `none`).
		 */
		$filtered = (string) apply_filters( 'evext_map_provider', $normalized );

		return in_array( $filtered, self::ALLOWED_MAPS, true ) ? $filtered : 'yandex';
	}

	/**
	 * Формирует безопасный URL для встроенного iframe Яндекс или Google-карты.
	 *
	 * Важно: виджет Яндекс.Карт ожидает порядок координат `долгота,широта` (lon,lat),
	 * тогда как стандартно люди вводят `широта,долгота` (lat,lng) — здесь делаем разворот.
	 *
	 * @param string $place    Адрес или название места.
	 * @param string $coords   Координаты `lat,lng` (может быть пусто).
	 * @param string $provider Провайдер (`yandex`, `google`, `none`).
	 * @return string Готовый URL для iframe или пустая строка.
	 */
	public static function build_map_embed_url( string $place, string $coords, string $provider ): string {
		$safe_provider = self::normalize_map_provider( $provider );
		$safe_coords   = Post_Type::sanitize_coords( $coords );
		$safe_place    = trim( $place );

		if ( 'none' === $safe_provider || ( '' === $safe_coords && '' === $safe_place ) ) {
			return '';
		}

		if ( 'google' === $safe_provider ) {
			$query = '' !== $safe_coords ? $safe_coords : $safe_place;
			$url   = 'https://maps.google.com/maps?q=' . rawurlencode( $query ) . '&z=15&output=embed';
		} elseif ( '' !== $safe_coords ) {
			list( $lat, $lng ) = explode( ',', $safe_coords );
			$lon_lat           = rawurlencode( $lng . ',' . $lat );
			$url               = 'https://yandex.ru/map-widget/v1/?ll=' . $lon_lat . '&z=15&pt=' . $lon_lat . ',pm2rdm';
		} else {
			$url = 'https://yandex.ru/map-widget/v1/?mode=search&text=' . rawurlencode( $safe_place ) . '&z=15';
		}

		/**
		 * Позволяет заменить или отключить embed URL карты для конкретного события.
		 *
		 * @param string $url           Сформированный URL.
		 * @param string $safe_provider Провайдер карты.
		 * @param string $safe_place    Адрес.
		 * @param string $safe_coords   Координаты `lat,lng`.
		 */
		return (string) apply_filters( 'evext_map_embed_url', $url, $safe_provider, $safe_place, $safe_coords );
	}

	/**
	 * Формирует прямую ссылку для открытия места в Яндекс или Google-картах.
	 *
	 * @param string $place    Адрес или название места.
	 * @param string $coords   Координаты `lat,lng`.
	 * @param string $provider Провайдер (`yandex`, `google`, `none`).
	 * @return string
	 */
	public static function build_map_external_url( string $place, string $coords, string $provider ): string {
		$safe_provider = self::normalize_map_provider( $provider );
		$safe_coords   = Post_Type::sanitize_coords( $coords );
		$safe_place    = trim( $place );

		if ( 'none' === $safe_provider || ( '' === $safe_coords && '' === $safe_place ) ) {
			return '';
		}

		if ( 'google' === $safe_provider ) {
			$query = '' !== $safe_coords ? $safe_coords : $safe_place;
			return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query );
		}

		if ( '' !== $safe_coords ) {
			list( $lat, $lng ) = explode( ',', $safe_coords );
			return 'https://yandex.ru/maps/?pt=' . rawurlencode( $lng . ',' . $lat ) . '&z=15&l=map';
		}

		return 'https://yandex.ru/maps/?text=' . rawurlencode( $safe_place );
	}

	/**
	 * Формирует HTML одной карточки события.
	 *
	 * Используется как при первичном рендере шорткода, так и при AJAX-подгрузке,
	 * чтобы разметка гарантированно совпадала.
	 *
	 * @param WP_Post $post         Объект записи события.
	 * @param string  $map_provider Провайдер карты (`yandex`, `google`, `none`).
	 * @return string
	 */
	public static function render_event_card( WP_Post $post, string $map_provider = 'yandex' ): string {
		$iso_date       = (string) get_post_meta( $post->ID, Post_Type::META_DATE, true );
		$formatted_date = '' !== $iso_date ? self::format_event_date( $iso_date ) : '';
		$place          = (string) get_post_meta( $post->ID, Post_Type::META_PLACE, true );
		$coords         = (string) get_post_meta( $post->ID, Post_Type::META_COORDS, true );
		$embed_url      = self::build_map_embed_url( $place, $coords, $map_provider );
		$external_url   = self::build_map_external_url( $place, $coords, $map_provider );
		$title          = get_the_title( $post );
		$permalink      = get_permalink( $post );

		ob_start();
		?>
		<article class="evext-card">
			<div class="evext-card__body">
				<?php if ( '' !== $formatted_date ) : ?>
					<time class="evext-card__date" datetime="<?php echo esc_attr( $iso_date ); ?>">
						<?php echo esc_html( $formatted_date ); ?>
					</time>
				<?php endif; ?>

				<h3 class="evext-card__title">
					<?php if ( is_string( $permalink ) && '' !== $permalink ) : ?>
						<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $title ); ?>
					<?php endif; ?>
				</h3>

				<?php if ( '' !== $place ) : ?>
					<p class="evext-card__place">
						<span class="evext-card__label"><?php esc_html_e( 'Место:', 'events-extension' ); ?></span>
						<?php echo esc_html( $place ); ?>
					</p>
				<?php endif; ?>
			</div>

			<?php if ( '' !== $embed_url ) : ?>
				<div class="evext-card__map">
					<iframe
						class="evext-card__iframe"
						src="<?php echo esc_url( $embed_url ); ?>"
						title="<?php echo esc_attr( sprintf( /* translators: %s: название события. */ __( 'Карта: %s', 'events-extension' ), $title ) ); ?>"
						loading="lazy"
						referrerpolicy="no-referrer-when-downgrade"
					></iframe>
					<?php if ( '' !== $external_url ) : ?>
						<a
							class="evext-card__map-link"
							href="<?php echo esc_url( $external_url ); ?>"
							target="_blank"
							rel="noopener noreferrer"
						>
							<?php esc_html_e( 'Открыть на карте', 'events-extension' ); ?>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</article>
		<?php
		$html = (string) ob_get_clean();

		/**
		 * Фильтр для кастомизации разметки карточки события.
		 *
		 * @param string  $html         HTML карточки.
		 * @param WP_Post $post         Объект записи события.
		 * @param string  $map_provider Провайдер карты.
		 */
		return (string) apply_filters( 'evext_event_card_html', $html, $post, $map_provider );
	}

	/**
	 * Обработчик шорткода `[events_list per_page="3" map="yandex|google|none"]`.
	 *
	 * @param array<string, mixed>|string $atts Атрибуты шорткода.
	 * @return string
	 */
	public function render_shortcode( array|string $atts = array() ): string {
		$parsed = shortcode_atts(
			array(
				'per_page' => self::DEFAULT_PER_PAGE,
				'map'      => 'yandex',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$per_page     = min( self::MAX_PER_PAGE, max( 1, absint( $parsed['per_page'] ) ) );
		$map_provider = self::normalize_map_provider( (string) $parsed['map'] );

		$this->enqueue_assets();

		$query = self::query_upcoming_events( 1, $per_page );

		ob_start();
		?>
		<section
			class="evext-events"
			data-per-page="<?php echo esc_attr( (string) $per_page ); ?>"
			data-map="<?php echo esc_attr( $map_provider ); ?>"
		>
			<?php if ( $query->have_posts() ) : ?>
				<div class="evext-list">
					<?php
					foreach ( $query->posts as $event_post ) {
						if ( $event_post instanceof WP_Post ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Карточка экранируется внутри render_event_card().
							echo self::render_event_card( $event_post, $map_provider );
						}
					}
					?>
				</div>

				<p class="evext-status" aria-live="polite" hidden></p>

				<?php if ( $query->max_num_pages > 1 ) : ?>
					<div class="evext-actions">
						<button
							type="button"
							class="evext-load-more"
							data-next-page="2"
						>
							<?php esc_html_e( 'Показать больше', 'events-extension' ); ?>
						</button>
					</div>
				<?php endif; ?>
			<?php else : ?>
				<p class="evext-empty">
					<?php esc_html_e( 'Ближайших событий пока нет.', 'events-extension' ); ?>
				</p>
			<?php endif; ?>
		</section>
		<?php
		wp_reset_postdata();

		return (string) ob_get_clean();
	}
}
