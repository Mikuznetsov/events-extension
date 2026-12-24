<?php
/**
 * Рендеринг шорткода [events_list], выборка предстоящих событий и формирование карт.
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

final class Frontend {

	public const SHORTCODE        = 'events_list';
	public const DEFAULT_PER_PAGE = 3;
	public const MAX_PER_PAGE     = 20;
	public const ALLOWED_MAPS     = array( 'yandex', 'google', 'none' );

	private const ASSET_HANDLE = 'evext-frontend';

	private bool $assets_registered = false;
	private bool $assets_localized  = false;

	public function register(): void {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function register_shortcode(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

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
	 * Подключает ассеты только на страницах с шорткодом.
	 * В FSE-темах шорткоды выполняются до `wp_enqueue_scripts`, поэтому при необходимости
	 * выполняем ленивую регистрацию хэндлов прямо перед enqueue/localize.
	 */
	private function enqueue_assets(): void {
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
	 * Выборка ближайших опубликованных событий (`event_date >= сегодня` по часовому поясу WP).
	 * Сортировка `(event_date ASC, ID ASC)` фиксирует порядок записей с одинаковой датой между страницами AJAX.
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
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_key'       => Post_Type::META_DATE,
			'meta_type'      => 'DATE',
			'orderby'        => array(
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value' => 'ASC',
				'ID'         => 'ASC',
			),
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				array(
					'key'     => Post_Type::META_DATE,
					'value'   => is_string( $today ) ? $today : gmdate( 'Y-m-d' ),
					'compare' => '>=',
					'type'    => 'DATE',
				),
			),
		);

		$args = (array) apply_filters( 'evext_upcoming_query_args', $args, $safe_paged, $safe_per_page );

		return new WP_Query( $args );
	}

	/**
	 * Форматирует ISO `Y-m-d` в `d.m.Y` через `!Y-m-d` + `wp_timezone()`, исключая сдвиг ±1 день относительно UTC.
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

	public static function normalize_map_provider( string $provider ): string {
		$normalized = strtolower( sanitize_key( $provider ) );

		if ( ! in_array( $normalized, self::ALLOWED_MAPS, true ) ) {
			$normalized = 'yandex';
		}

		$filtered = (string) apply_filters( 'evext_map_provider', $normalized );

		return in_array( $filtered, self::ALLOWED_MAPS, true ) ? $filtered : 'yandex';
	}

	/**
	 * Собирает embed URL карты. Виджет Яндекс.Карт принимает координаты в порядке `lon,lat`,
	 * поэтому входные `lat,lng` для него разворачиваются.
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

		return (string) apply_filters( 'evext_map_embed_url', $url, $safe_provider, $safe_place, $safe_coords );
	}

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
	 * Единый шаблон карточки события для SSR шорткода и AJAX-подгрузки.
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

		return (string) apply_filters( 'evext_event_card_html', $html, $post, $map_provider );
	}

	/**
	 * @param array<string, mixed>|string $atts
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
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
