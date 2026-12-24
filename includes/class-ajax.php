<?php
/**
 * AJAX-эндпоинт подгрузки следующих карточек событий.
 *
 * @package Events_Extension
 */

declare(strict_types=1);

namespace Events_Extension;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ajax {

	public const ACTION       = 'evext_load_more';
	public const NONCE_ACTION = 'evext_load_more';

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle_load_more' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle_load_more' ) );
	}

	/**
	 * Возвращает следующую порцию карточек событий в JSON с валидацией границ пагинации.
	 */
	public function handle_load_more(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Ошибка проверки безопасности. Обновите страницу и повторите попытку.', 'events-extension' ) ),
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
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
