<?php
/**
 * Очистка служебных данных при удалении плагина Events Extension.
 *
 * Запускается ядром WordPress только при полном удалении плагина из админки.
 * Пользовательские записи CPT `event` по умолчанию НЕ удаляются, чтобы
 * исключить случайную потерю контента (стандарт безопасности WordPress.org).
 *
 * @package Events_Extension
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Удаляем только служебные опции плагина.
delete_option( 'evext_rewrite_flush_pending' );
delete_option( 'evext_version' );
delete_option( 'rewrite_rules' );
