<?php

/**
 * Plugin Name: Events Extension
 * Plugin URI:  https://github.com/Mikuznetsov/events-extension
 * Description: Мини-плагин для управления событиями (CPT event), вывода ближайших событий шорткодом [events_list], AJAX-подгрузки и встроенных Яндекс/Google-карт на нативных API WordPress.
 * Version:     1.0.0
 * Author:      Mikuznetsov and AI
 * Author URI:  https://github.com/Mikuznetsov
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: events-extension
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.3
 *
 * @package Events_Extension
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Версия плагина (используется для кэш-бастинга и миграций).
 */
const EVEXT_VERSION = '1.0.0';

/**
 * Абсолютный путь к главному файлу плагина.
 */
const EVEXT_FILE = __FILE__;

/**
 * Абсолютный путь к директории плагина со слешем на конце.
 */
const EVEXT_DIR = __DIR__ . '/';

/**
 * Имя опции отложенного сброса правил ЧПУ (rewrite rules).
 *
 * Храним флаг с autoload = false и сбрасываем правила на wp_loaded,
 * когда CPT уже гарантированно зарегистрирован.
 */
const EVEXT_REWRITE_OPTION = 'evext_rewrite_flush_pending';

/**
 * Защищённая загрузка классов плагина из includes/ (без Composer в проде).
 *
 * Если архив повреждён или файлы не доехали при деплое, плагин не роняет
 * сайт фатальной ошибкой, а показывает notice пользователям с правом activate_plugins.
 */
$evext_required_files = array(
	EVEXT_DIR . 'includes/class-post-type.php',
	EVEXT_DIR . 'includes/class-frontend.php',
	EVEXT_DIR . 'includes/class-ajax.php',
);

foreach ($evext_required_files as $evext_file) {
	if (! is_readable($evext_file)) {
		add_action(
			'admin_notices',
			static function () use ($evext_file): void {
				if (! current_user_can('activate_plugins')) {
					return;
				}

				echo '<div class="notice notice-error"><p>';
				echo esc_html(
					sprintf(
						/* translators: %s: имя отсутствующего файла. */
						__('Events Extension не запущен: отсутствует файл %s. Проверьте целостность установки плагина.', 'events-extension'),
						basename($evext_file)
					)
				);
				echo '</p></div>';
			}
		);

		return;
	}

	require_once $evext_file;
}

/**
 * Обработчик активации плагина.
 *
 * Ставит флаг отложенного обновления rewrite rules, чтобы архив /events/
 * заработал сразу после регистрации CPT на следующем wp_loaded.
 *
 * @return void
 */
function evext_activate(): void
{
	update_option(EVEXT_REWRITE_OPTION, 1, false);
	update_option('evext_version', EVEXT_VERSION, false);
}

/**
 * Обработчик деактивации плагина.
 *
 * Безопасно очищает опцию rewrite_rules (работает корректно и в multisite,
 * где общий объект WP_Rewrite может быть привязан к другому блогу).
 *
 * @return void
 */
function evext_deactivate(): void
{
	delete_option(EVEXT_REWRITE_OPTION);
	delete_option('rewrite_rules');
}

/**
 * Отложенный сброс rewrite rules после регистрации кастомного типа записей.
 *
 * Сначала выполняем flush_rewrite_rules(), и только потом удаляем флаг —
 * если во время пересборки случится сбой, операция повторится на следующем запросе.
 *
 * @return void
 */
function evext_maybe_flush_rewrites(): void
{
	if (! get_option(EVEXT_REWRITE_OPTION, false)) {
		return;
	}

	flush_rewrite_rules();
	delete_option(EVEXT_REWRITE_OPTION);
}

/**
 * Инициализация плагина и регистрация всех подсистем.
 *
 * @return void
 */
function evext_boot(): void
{
	load_plugin_textdomain(
		'events-extension',
		false,
		dirname(plugin_basename(EVEXT_FILE)) . '/languages'
	);

	$post_type = new \Events_Extension\Post_Type();
	$post_type->register();

	$frontend = new \Events_Extension\Frontend();
	$frontend->register();

	$ajax = new \Events_Extension\Ajax();
	$ajax->register();

	/**
	 * Срабатывает после полной инициализации всех модулей Events Extension.
	 */
	do_action('evext_init');
}

register_activation_hook(EVEXT_FILE, 'evext_activate');
register_deactivation_hook(EVEXT_FILE, 'evext_deactivate');

add_action('plugins_loaded', 'evext_boot');
add_action('wp_loaded', 'evext_maybe_flush_rewrites', PHP_INT_MAX);
