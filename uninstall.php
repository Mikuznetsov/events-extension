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

delete_option( 'evext_version' );
