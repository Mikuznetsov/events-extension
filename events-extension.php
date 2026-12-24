<?php

/**
 * Plugin Name: Events Manager
 * Plugin URI:  https://github.com/Mikuznetsov/events-extension
 * Description: Мини-плагин для управления событиями (CPT event), вывода ближайших событий шорткодом [events_list], AJAX-подгрузки и встроенных Яндекс/Google-карт на нативных API WordPress.
 * Version:     1.0.0
 * Author:      Mikuznetsov and AI
 * Author URI:  https://github.com/Mikuznetsov
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: events-extension
 * Requires at least: 7.2
 * Requires PHP: 8.3
 *
 * @package Events_Extension
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const EVEXT_VERSION        = '1.0.0';
const EVEXT_FILE           = __FILE__;
const EVEXT_DIR            = __DIR__ . '/';
const EVEXT_REWRITE_OPTION = 'evext_rewrite_flush_pending';

require_once EVEXT_DIR . 'includes/class-post-type.php';
require_once EVEXT_DIR . 'includes/class-frontend.php';
require_once EVEXT_DIR . 'includes/class-ajax.php';

function evext_activate(): void {
	update_option( EVEXT_REWRITE_OPTION, 1, false );
	update_option( 'evext_version', EVEXT_VERSION, false );
}

/**
 * Удаляем опцию rewrite_rules напрямую вместо flush_rewrite_rules(),
 * так как в момент деактивации CPT ещё зарегистрирован в памяти и обычный flush
 * записал бы его правила обратно (плюс безопаснее в multisite).
 */
function evext_deactivate(): void {
	delete_option( EVEXT_REWRITE_OPTION );
	delete_option( 'rewrite_rules' );
}

/**
 * Отложенный сброс ЧПУ на wp_loaded, когда CPT уже зарегистрирован.
 * Флаг удаляется только после успешного flush_rewrite_rules().
 */
function evext_maybe_flush_rewrites(): void {
	if ( ! get_option( EVEXT_REWRITE_OPTION, false ) ) {
		return;
	}

	flush_rewrite_rules();
	delete_option( EVEXT_REWRITE_OPTION );
}

function evext_boot(): void {
	$post_type = new \Events_Extension\Post_Type();
	$post_type->register();

	$frontend = new \Events_Extension\Frontend();
	$frontend->register();

	$ajax = new \Events_Extension\Ajax();
	$ajax->register();

	do_action( 'evext_init' );
}

register_activation_hook( EVEXT_FILE, 'evext_activate' );
register_deactivation_hook( EVEXT_FILE, 'evext_deactivate' );

add_action( 'plugins_loaded', 'evext_boot' );
add_action( 'wp_loaded', 'evext_maybe_flush_rewrites', PHP_INT_MAX );
