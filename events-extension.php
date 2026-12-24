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

const EVEXT_VERSION = '1.0.0';
const EVEXT_FILE    = __FILE__;
const EVEXT_DIR     = __DIR__ . '/';

require_once EVEXT_DIR . 'includes/class-post-type.php';
require_once EVEXT_DIR . 'includes/class-frontend.php';
require_once EVEXT_DIR . 'includes/class-ajax.php';

function evext_activate(): void {
	update_option( 'evext_version', EVEXT_VERSION, false );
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

add_action( 'plugins_loaded', 'evext_boot' );
