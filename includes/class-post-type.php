<?php
/**
 * Регистрация CPT `event`, мета-полей, нативного метабокса и колонок админки.
 *
 * Все операции выполняются исключительно через нативные API ядра WordPress
 * (без ACF, Pods и сторонних библиотек метабоксов).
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
 * Класс управления типом записей `event` и его мета-данными.
 */
final class Post_Type {

	/**
	 * Слаг кастомного типа записей.
	 */
	public const POST_TYPE = 'event';

	/**
	 * Ключ мета-поля даты события (хранится строго в ISO-формате Y-m-d).
	 */
	public const META_DATE = 'event_date';

	/**
	 * Ключ мета-поля места проведения / адреса.
	 */
	public const META_PLACE = 'event_place';

	/**
	 * Ключ необязательного мета-поля координат `lat,lng` для точного пина на карте.
	 */
	public const META_COORDS = 'event_coords';

	/**
	 * Действие nonce для сохранения метабокса.
	 */
	private const NONCE_ACTION = 'evext_save_event_meta';

	/**
	 * Имя скрытого поля nonce в форме метабокса.
	 */
	private const NONCE_FIELD = 'evext_event_meta_nonce';

	/**
	 * Подключает все хуки жизненного цикла CPT и административного интерфейса.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_meta_fields' ), 11 );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta_box' ), 10, 2 );

		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'register_admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_admin_column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( $this, 'register_sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'handle_admin_sorting' ) );
	}

	/**
	 * Единый шлюз проверки прав доступа на управление событиями.
	 *
	 * По ТЗ работать с CPT могут только Администратор и Редактор.
	 * Для этого CPT зарегистрирован с capability_type => 'page', а здесь
	 * дополнительно проверяем `edit_pages` и право на конкретную запись (защита от IDOR).
	 *
	 * @param int $post_id ID записи (0 — проверка общего доступа к управлению событиями).
	 * @return bool
	 */
	public static function user_can_manage( int $post_id = 0 ): bool {
		$allowed = current_user_can( 'edit_pages' );

		if ( $allowed && $post_id > 0 ) {
			$allowed = current_user_can( 'edit_post', $post_id );
		}

		/**
		 * Фильтр для переопределения политики прав управления событиями.
		 *
		 * @param bool $allowed Итоговое решение о доступе.
		 * @param int  $post_id ID проверяемого события или 0.
		 */
		return (bool) apply_filters( 'evext_user_can_manage', $allowed, $post_id );
	}

	/**
	 * Регистрирует кастомный тип записей `event`.
	 *
	 * Использует `capability_type => 'page'` и `map_meta_cap => true`, чтобы из коробки
	 * доступ к созданию/редактированию/удалению был только у ролей Administrator и Editor.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		$labels = array(
			'name'                  => _x( 'События', 'Post type general name', 'events-extension' ),
			'singular_name'         => _x( 'Событие', 'Post type singular name', 'events-extension' ),
			'menu_name'             => _x( 'События', 'Admin Menu text', 'events-extension' ),
			'add_new'               => __( 'Добавить событие', 'events-extension' ),
			'add_new_item'          => __( 'Добавить новое событие', 'events-extension' ),
			'new_item'              => __( 'Новое событие', 'events-extension' ),
			'edit_item'             => __( 'Редактировать событие', 'events-extension' ),
			'view_item'             => __( 'Посмотреть событие', 'events-extension' ),
			'all_items'             => __( 'Все события', 'events-extension' ),
			'search_items'          => __( 'Искать события', 'events-extension' ),
			'not_found'             => __( 'События не найдены.', 'events-extension' ),
			'not_found_in_trash'    => __( 'В корзине событий нет.', 'events-extension' ),
			'featured_image'        => __( 'Обложка события', 'events-extension' ),
			'set_featured_image'    => __( 'Задать обложку', 'events-extension' ),
			'remove_featured_image' => __( 'Удалить обложку', 'events-extension' ),
		);

		$args = array(
			'labels'          => $labels,
			'public'          => true,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'show_in_rest'    => true,
			// Отключаем встроенный архив CPT, чтобы правило перезаписи ^events/?$
			// не перехватывало обычную страницу WordPress со слагом /events/ (где
			// размещается шорткод [events_list]). Одиночные записи событий при этом
			// по-прежнему доступны по адресу /events/<slug>/.
			'has_archive'     => false,
			'rewrite'         => array( 'slug' => 'events' ),
			'menu_position'   => 20,
			'menu_icon'       => 'dashicons-calendar-alt',
			'capability_type' => 'page',
			'map_meta_cap'    => true,
			'supports'        => array( 'title', 'editor', 'thumbnail' ),
		);

		register_post_type( self::POST_TYPE, $args );
	}

	/**
	 * Регистрирует мета-поля с валидацией, санитизацией и доступом через REST API.
	 *
	 * `show_in_rest => true` требуется для совместимости с блочным редактором
	 * и Real-Time Collaboration в WordPress 7.x.
	 *
	 * @return void
	 */
	public function register_meta_fields(): void {
		$auth_callback = static function ( bool $allowed, string $meta_key, int $object_id ): bool {
			unset( $allowed, $meta_key );
			return self::user_can_manage( $object_id );
		};

		register_post_meta(
			self::POST_TYPE,
			self::META_DATE,
			array(
				'type'              => 'string',
				'description'       => __( 'Дата проведения события в формате ГГГГ-ММ-ДД.', 'events-extension' ),
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( self::class, 'sanitize_date' ),
				'auth_callback'     => $auth_callback,
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_PLACE,
			array(
				'type'              => 'string',
				'description'       => __( 'Место проведения или адрес события.', 'events-extension' ),
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => $auth_callback,
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_COORDS,
			array(
				'type'              => 'string',
				'description'       => __( 'Координаты точки на карте в формате lat,lng (широта,долгота).', 'events-extension' ),
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( self::class, 'sanitize_coords' ),
				'auth_callback'     => $auth_callback,
			)
		);
	}

	/**
	 * Строго валидирует и нормализует дату к ISO-формату `Y-m-d`.
	 *
	 * Защищает от несуществующих дат вроде `2026-02-31` и любого мусорного ввода.
	 * Хранение в `Y-m-d` гарантирует точное сравнение `>=` и сортировку в SQL.
	 *
	 * @param mixed $value Сырое входное значение.
	 * @return string Валидная дата `Y-m-d` или пустая строка.
	 */
	public static function sanitize_date( mixed $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$clean = trim( (string) $value );

		if ( '' === $clean ) {
			return '';
		}

		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $clean ) ) {
			return '';
		}

		$clean = sanitize_text_field( $clean );

		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$date     = DateTimeImmutable::createFromFormat( '!Y-m-d', $clean, $timezone );

		if ( false === $date || $date->format( 'Y-m-d' ) !== $clean ) {
			return '';
		}

		return $clean;
	}

	/**
	 * Валидирует координаты в формате `lat,lng` (например, `55.7558,37.6173`).
	 *
	 * @param mixed $value Сырое входное значение.
	 * @return string Нормализованная строка `lat,lng` или пустая строка.
	 */
	public static function sanitize_coords( mixed $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$clean = trim( (string) $value );

		if ( '' === $clean ) {
			return '';
		}

		if ( 1 !== preg_match( '/^(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $clean, $matches ) ) {
			return '';
		}

		$clean = sanitize_text_field( $clean );

		$lat = (float) $matches[1];
		$lng = (float) $matches[2];

		if ( $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0 ) {
			return '';
		}

		return $matches[1] . ',' . $matches[2];
	}

	/**
	 * Добавляет нативный метабокс «Детали события» на экран редактирования CPT `event`.
	 *
	 * @return void
	 */
	public function add_meta_box(): void {
		add_meta_box(
			'evext_event_details',
			__( 'Детали события', 'events-extension' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Выводит HTML-поля метабокса с CSRF-nonce и экранированием значений.
	 *
	 * @param WP_Post $post Текущая редактируемая запись события.
	 * @return void
	 */
	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$event_date   = (string) get_post_meta( $post->ID, self::META_DATE, true );
		$event_place  = (string) get_post_meta( $post->ID, self::META_PLACE, true );
		$event_coords = (string) get_post_meta( $post->ID, self::META_COORDS, true );
		?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="evext_event_date"><?php esc_html_e( 'Дата события', 'events-extension' ); ?></label>
					</th>
					<td>
						<input
							type="date"
							id="evext_event_date"
							name="evext_event_date"
							value="<?php echo esc_attr( $event_date ); ?>"
							class="regular-text"
							required
						/>
						<p class="description">
							<?php esc_html_e( 'В шорткоде отображается в формате дд.мм.гггг с учётом часового пояса WordPress.', 'events-extension' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="evext_event_place"><?php esc_html_e( 'Место проведения', 'events-extension' ); ?></label>
					</th>
					<td>
						<input
							type="text"
							id="evext_event_place"
							name="evext_event_place"
							value="<?php echo esc_attr( $event_place ); ?>"
							class="large-text"
							placeholder="<?php esc_attr_e( 'Например: Москва, ул. Тверская, 1', 'events-extension' ); ?>"
						/>
						<p class="description">
							<?php esc_html_e( 'Используется для вывода в карточке и поиска адреса на Яндекс/Google-карте.', 'events-extension' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="evext_event_coords"><?php esc_html_e( 'Координаты (необязательно)', 'events-extension' ); ?></label>
					</th>
					<td>
						<input
							type="text"
							id="evext_event_coords"
							name="evext_event_coords"
							value="<?php echo esc_attr( $event_coords ); ?>"
							class="regular-text"
							placeholder="55.7558, 37.6173"
						/>
						<p class="description">
							<?php esc_html_e( 'Формат: широта,долгота. Если заполнено, карта покажет точную метку.', 'events-extension' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Безопасно сохраняет данные метабокса при сохранении записи `event`.
	 *
	 * Проверяет nonce, пропускает автосохранения и ревизии, сверяет права
	 * через центральный шлюз `user_can_manage( $post_id )`.
	 *
	 * @param int     $post_id ID сохраняемой записи.
	 * @param WP_Post $post    Объект сохраняемой записи.
	 * @return void
	 */
	public function save_meta_box( int $post_id, WP_Post $post ): void {
		unset( $post );

		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! self::user_can_manage( $post_id ) ) {
			return;
		}

		$fields = array(
			self::META_DATE   => isset( $_POST['evext_event_date'] ) ? self::sanitize_date( wp_unslash( $_POST['evext_event_date'] ) ) : '',
			self::META_PLACE  => isset( $_POST['evext_event_place'] ) ? sanitize_text_field( wp_unslash( $_POST['evext_event_place'] ) ) : '',
			self::META_COORDS => isset( $_POST['evext_event_coords'] ) ? self::sanitize_coords( wp_unslash( $_POST['evext_event_coords'] ) ) : '',
		);

		foreach ( $fields as $meta_key => $meta_value ) {
			if ( '' === $meta_value ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				update_post_meta( $post_id, $meta_key, $meta_value );
			}
		}
	}

	/**
	 * Добавляет колонки «Дата события» и «Место проведения» в таблицу списка в админке.
	 *
	 * @param array<string, string> $columns Существующие колонки списка.
	 * @return array<string, string>
	 */
	public function register_admin_columns( array $columns ): array {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;

			if ( 'title' === $key ) {
				$new_columns[ self::META_DATE ]  = __( 'Дата события', 'events-extension' );
				$new_columns[ self::META_PLACE ] = __( 'Место проведения', 'events-extension' );
			}
		}

		return $new_columns;
	}

	/**
	 * Заполняет содержимое кастомных колонок в списке событий wp-admin.
	 *
	 * Дата хранится в ISO `Y-m-d` ради точной SQL-сортировки, поэтому для вывода
	 * `дд.мм.гггг` переиспользуем Frontend::format_event_date() без дублирования логики.
	 *
	 * @param string $column  Имя колонки.
	 * @param int    $post_id ID записи события.
	 * @return void
	 */
	public function render_admin_column( string $column, int $post_id ): void {
		if ( self::META_DATE === $column ) {
			$raw_date = (string) get_post_meta( $post_id, self::META_DATE, true );
			echo esc_html( '' !== $raw_date ? Frontend::format_event_date( $raw_date ) : '—' );
			return;
		}

		if ( self::META_PLACE === $column ) {
			$place = (string) get_post_meta( $post_id, self::META_PLACE, true );
			echo esc_html( '' !== $place ? $place : '—' );
		}
	}

	/**
	 * Делает колонку «Дата события» сортируемой в таблице wp-admin.
	 *
	 * @param array<string, string> $columns Список сортируемых колонок.
	 * @return array<string, string>
	 */
	public function register_sortable_columns( array $columns ): array {
		$columns[ self::META_DATE ] = self::META_DATE;

		return $columns;
	}

	/**
	 * Перенаправляет сортировку в списке CPT `event` в админке на мета-поле даты.
	 *
	 * @param WP_Query $query Текущий объект запроса WordPress.
	 * @return void
	 */
	public function handle_admin_sorting( WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		if ( self::META_DATE === $query->get( 'orderby' ) ) {
			$query->set( 'meta_key', self::META_DATE );
			$query->set( 'meta_type', 'DATE' );
			$query->set( 'orderby', 'meta_value' );
		}
	}
}
