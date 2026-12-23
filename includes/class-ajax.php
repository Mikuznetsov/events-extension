<?php
/**
 * AJAX-обработчик подгрузки следующих ближайших событий.
 *
 * Реализует нативные хуки `wp_ajax_` и `wp_ajax_nopriv_` с защитой nonce
 * и возвратом JSON через стандартный `wp_send_json_success()`.
 *
 * @package Events_Extension
 */

declare(strict_types=1);

namespace Events_Extension;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Класс AJAX-эндпоинта «Показать больше».
 */
final class Ajax {

	/**
	 * Имя AJAX-действия WordPress.
	 */
	public const ACTION = 'evext_load_more';

	/**
	 * Действие nonce для проверки запросов с фронтенда.
	 */
	public const NONCE_ACTION = 'evext_load_more';

	/**
	 * Регистрирует обработчики для авторизованных пользователей и гостей.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_load_more' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle_load_more' ) );
	}

	/**
	 * Возвращает следующую порцию карточек ближайших событий в формате JSON.
	 *
	 * @return void
	 */
	public function handle_load_more(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Ошибка проверки безопасности. Обновите страницу и повторите попытку.', 'events-extension' ) ),
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce уже проверен выше через check_ajax_referer().
		$page = isset( $_POST['page'] ) ? max( 2, absint( wp_unslash( $_POST['page'] ) ) ) : 2;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$per_page = isset( $_POST['per_page'] ) ? absint( wp_unslash( $_POST['per_page'] ) ) : Frontend::DEFAULT_PER_PAGE;
		$per_page = min( Frontend::MAX_PER_PAGE, max( 1, $per_page ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$map_raw      = isset( $_POST['map'] ) ? sanitize_key( wp_unslash( $_POST['map'] ) ) : 'yandex';
		$map_provider = Frontend::normalize_map_provider( $map_raw );

		$query = Frontend::query_upcoming_events( $page, $per_page );
		$html  = '';
		$count = 0;

		foreach ( $query->posts as $event_post ) {
			if ( $event_post instanceof WP_Post ) {
				$html .= Frontend::render_event_card( $event_post, $map_provider );
				++$count;
			}
		}

		$max_pages = (int) $query->max_num_pages;
		wp_reset_postdata();

		/**
		 * Срабатывает после формирования ответа AJAX-подгрузки событий.
		 *
		 * @param int    $page         Запрошенная страница.
		 * @param int    $count        Количество возвращённых карточек.
		 * @param string $map_provider Провайдер карты.
		 */
		do_action( 'evext_ajax_load_more', $page, $count, $map_provider );

		wp_send_json_success(
			array(
				'html'        => $html,
				'hasMore'     => $page < $max_pages,
				'nextPage'    => $page + 1,
				'loadedCount' => $count,
			)
		);
	}
}
