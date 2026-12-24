<?php
/**
 * Очистка служебных опций при удалении плагина.
 * Записи CPT `event` намеренно сохраняются во избежание потери пользовательского контента.
 *
 * @package Events_Extension
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'evext_rewrite_flush_pending' );
delete_option( 'evext_version' );
delete_option( 'rewrite_rules' );
