<?php
/**
 * Универсальный кроссплатформенный сборщик и валидатор релизного ZIP плагина WordPress.
 *
 * Заменяет bash-скрипты (build-release.sh): работает нативно на Windows, Linux и macOS.
 * 1. Автоматически определяет слаг по имени папки плагина (ноль хардкода).
 * 2. Проводит тройную сверку версий: заголовок `Version:` == константа `*_VERSION` == `Stable tag:` в readme.txt.
 * 3. Фильтрует мусор разработки по `.distignore`.
 * 4. Умный режим PSR-4: если в `composer.json` есть `autoload` или боевые пакеты в `require`,
 *    автоматически собирает во временном стейджинге оптимизированный `vendor/autoload.php` (`--no-dev --classmap-authoritative`)
 *    без dev-пакетов (PHPStan/PHPCS). Если `autoload` нет — собирает чистый архив без `vendor/` напрямую.
 * 5. Верифицирует готовый ZIP (POSIX-слеши `/`, отсутствие симлинков и утечек `.git` / конфигов).
 *
 * Запуск: `composer zip`
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	fwrite( STDERR, "Ошибка: в PHP не включено расширение ZipArchive (ext-zip).\n" );
	exit( 1 );
}

$root_dir    = (string) realpath( dirname( __DIR__ ) );
$plugin_slug = basename( $root_dir );
$main_file   = $root_dir . DIRECTORY_SEPARATOR . $plugin_slug . '.php';
$readme_file = $root_dir . DIRECTORY_SEPARATOR . 'readme.txt';

if ( ! is_file( $main_file ) ) {
	fwrite( STDERR, "Ошибка: не найден главный файл плагина {$plugin_slug}.php\n" );
	exit( 1 );
}

// 1. Тройная сверка версий (Plugin Header == *_VERSION constant == readme.txt Stable tag).
$main_contents = (string) file_get_contents( $main_file );
if ( 1 !== preg_match( '/^[ \t]*\*[ \t]*Version:[ \t]*([0-9A-Za-z.\-+]+)[ \t]*$/mi', $main_contents, $ver_match ) ) {
	fwrite( STDERR, "Ошибка: не удалось прочитать заголовок Version в {$plugin_slug}.php\n" );
	exit( 1 );
}
$version = trim( $ver_match[1] );

if ( 1 === preg_match( '/^[ \t]*const[ \t]+([A-Z0-9_]+_VERSION)[ \t]*=[ \t]*[\'"]([^\'"]+)[\'"][ \t]*;/m', $main_contents, $const_match ) ) {
	if ( $const_match[2] !== $version ) {
		fwrite(
			STDERR,
			"Ошибка рассинхрона версий: Version в шапке = {$version}, а константа {$const_match[1]} = {$const_match[2]}\n"
		);
		exit( 1 );
	}
} elseif ( 1 === preg_match( '/define\(\s*[\'"]([A-Z0-9_]+_VERSION)[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/m', $main_contents, $def_match ) ) {
	if ( $def_match[2] !== $version ) {
		fwrite(
			STDERR,
			"Ошибка рассинхрона версий: Version в шапке = {$version}, а константа {$def_match[1]} = {$def_match[2]}\n"
		);
		exit( 1 );
	}
}

if ( is_file( $readme_file ) ) {
	$readme_contents = (string) file_get_contents( $readme_file );
	if ( 1 === preg_match( '/^[ \t]*Stable tag:[ \t]*([0-9A-Za-z.\-+]+)[ \t]*$/mi', $readme_contents, $stable_match ) ) {
		$stable_tag = trim( $stable_match[1] );
		if ( 'trunk' !== strtolower( $stable_tag ) && $stable_tag !== $version ) {
			fwrite(
				STDERR,
				"Ошибка рассинхрона версий: Version в {$plugin_slug}.php = {$version}, а Stable tag в readme.txt = {$stable_tag}\n"
			);
			exit( 1 );
		}
	}
}

// 2. Определяем, нужен ли боевой Composer autoload / production vendor.
$needs_prod_vendor = false;
$composer_file     = $root_dir . DIRECTORY_SEPARATOR . 'composer.json';
if ( is_file( $composer_file ) ) {
	$composer_data = json_decode( (string) file_get_contents( $composer_file ), true );
	if ( is_array( $composer_data ) ) {
		if ( ! empty( $composer_data['autoload'] ) ) {
			$needs_prod_vendor = true;
		} elseif ( isset( $composer_data['require'] ) && is_array( $composer_data['require'] ) ) {
			foreach ( array_keys( $composer_data['require'] ) as $pkg ) {
				$pkg_str = (string) $pkg;
				if ( 'php' !== $pkg_str && ! str_starts_with( $pkg_str, 'ext-' ) && ! str_starts_with( $pkg_str, 'lib-' ) ) {
					$needs_prod_vendor = true;
					break;
				}
			}
		}
	}
}

// 3. Читаем правила исключения из .distignore.
$ignore_root_paths = array( 'dist', 'build', '.git', '.github', '.phpstan.cache' );
$ignore_basenames  = array();
$distignore_file   = $root_dir . DIRECTORY_SEPARATOR . '.distignore';

if ( is_file( $distignore_file ) ) {
	$lines = file( $distignore_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	if ( is_array( $lines ) ) {
		foreach ( $lines as $line ) {
			$rule = trim( $line );
			if ( '' === $rule || str_starts_with( $rule, '#' ) ) {
				continue;
			}

			$rule = rtrim( str_replace( '\\', '/', $rule ), '/' );
			if ( str_starts_with( $rule, '/' ) ) {
				$ignore_root_paths[] = ltrim( $rule, '/' );
			} else {
				$ignore_basenames[] = $rule;
			}
		}
	}
}
$ignore_root_paths = array_values( array_unique( $ignore_root_paths ) );

/**
 * Проверяет исключение пути по правилам .distignore.
 *
 * @param string $rel_posix Относительный POSIX-путь от корня плагина.
 * @return bool
 */
$should_ignore = static function ( string $rel_posix ) use ( $ignore_root_paths, $ignore_basenames ): bool {
	foreach ( $ignore_root_paths as $prefix ) {
		if ( $rel_posix === $prefix || str_starts_with( $rel_posix, $prefix . '/' ) ) {
			return true;
		}
	}

	foreach ( explode( '/', $rel_posix ) as $segment ) {
		foreach ( $ignore_basenames as $pattern ) {
			if ( fnmatch( $pattern, $segment ) ) {
				return true;
			}
		}
	}

	return false;
};

/**
 * Рекурсивно удаляет временную директорию стейджинга.
 *
 * @param string $dir Путь к директории.
 * @return void
 */
$remove_dir = static function ( string $dir ) use ( &$remove_dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = scandir( $dir );
	if ( ! is_array( $items ) ) {
		return;
	}
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . DIRECTORY_SEPARATOR . $item;
		if ( is_dir( $path ) && ! is_link( $path ) ) {
			$remove_dir( $path );
		} else {
			@unlink( $path );
		}
	}
	@rmdir( $dir );
};

$source_for_zip = $root_dir;
$temp_base_dir  = '';

// 4. Если плагин использует PSR-4 autoload или prod-зависимости — собираем чистый --no-dev vendor во временном стейджинге.
if ( $needs_prod_vendor ) {
	$temp_base_dir = rtrim( sys_get_temp_dir(), '/\\' ) . DIRECTORY_SEPARATOR . 'wp-zip-' . bin2hex( random_bytes( 4 ) );
	$stage_dir     = $temp_base_dir . DIRECTORY_SEPARATOR . $plugin_slug;

	if ( ! mkdir( $stage_dir, 0775, true ) && ! is_dir( $stage_dir ) ) {
		fwrite( STDERR, "Ошибка: не удалось создать временную директорию стейджинга {$stage_dir}\n" );
		exit( 1 );
	}

	$iter = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $root_dir, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);

	foreach ( $iter as $item ) {
		/** @var SplFileInfo $item */
		if ( $item->isLink() ) {
			$remove_dir( $temp_base_dir );
			fwrite( STDERR, "Ошибка безопасности: обнаружен симлинк {$item->getPathname()}\n" );
			exit( 1 );
		}

		$rel_path  = substr( $item->getPathname(), strlen( $root_dir ) + 1 );
		$rel_posix = str_replace( '\\', '/', $rel_path );

		if ( $should_ignore( $rel_posix ) ) {
			continue;
		}

		$target_path = $stage_dir . DIRECTORY_SEPARATOR . $rel_path;
		if ( $item->isDir() ) {
			if ( ! is_dir( $target_path ) ) {
				mkdir( $target_path, 0775, true );
			}
		} elseif ( $item->isFile() ) {
			$parent = dirname( $target_path );
			if ( ! is_dir( $parent ) ) {
				mkdir( $parent, 0775, true );
			}
			copy( $item->getPathname(), $target_path );
		}
	}

	copy( $composer_file, $stage_dir . DIRECTORY_SEPARATOR . 'composer.json' );
	$lock_file = $root_dir . DIRECTORY_SEPARATOR . 'composer.lock';
	if ( is_file( $lock_file ) ) {
		copy( $lock_file, $stage_dir . DIRECTORY_SEPARATOR . 'composer.lock' );
	}

	$cmd = sprintf(
		'composer install --working-dir=%s --no-dev --prefer-dist --classmap-authoritative --no-interaction --no-plugins --no-scripts',
		escapeshellarg( $stage_dir )
	);
	passthru( $cmd, $composer_code );
	if ( 0 !== $composer_code ) {
		$remove_dir( $temp_base_dir );
		fwrite( STDERR, "Ошибка: не удалось собрать production autoload через Composer.\n" );
		exit( 1 );
	}

	@unlink( $stage_dir . DIRECTORY_SEPARATOR . 'composer.json' );
	@unlink( $stage_dir . DIRECTORY_SEPARATOR . 'composer.lock' );

	$source_for_zip = $stage_dir;
}

// 5. Упаковка ZIP-архива с POSIX-слешами `/`.
$dist_dir = $root_dir . DIRECTORY_SEPARATOR . 'dist';
if ( ! is_dir( $dist_dir ) && ! mkdir( $dist_dir, 0775, true ) && ! is_dir( $dist_dir ) ) {
	if ( '' !== $temp_base_dir ) {
		$remove_dir( $temp_base_dir );
	}
	fwrite( STDERR, "Ошибка: не удалось создать директорию {$dist_dir}\n" );
	exit( 1 );
}

$zip_filename = "{$plugin_slug}-{$version}.zip";
$zip_path     = $dist_dir . DIRECTORY_SEPARATOR . $zip_filename;

if ( is_file( $zip_path ) ) {
	unlink( $zip_path );
}

$zip = new ZipArchive();
if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	if ( '' !== $temp_base_dir ) {
		$remove_dir( $temp_base_dir );
	}
	fwrite( STDERR, "Ошибка: не удалось открыть архив для записи ({$zip_path})\n" );
	exit( 1 );
}

$zip_iter = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $source_for_zip, FilesystemIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::SELF_FIRST
);

$packed_files = array();

foreach ( $zip_iter as $item ) {
	/** @var SplFileInfo $item */
	if ( $item->isLink() ) {
		$zip->close();
		@unlink( $zip_path );
		if ( '' !== $temp_base_dir ) {
			$remove_dir( $temp_base_dir );
		}
		fwrite( STDERR, "Ошибка безопасности: обнаружен симлинк {$item->getPathname()}\n" );
		exit( 1 );
	}

	$full_path = $item->getPathname();
	$rel_path  = substr( $full_path, strlen( $source_for_zip ) + 1 );
	$rel_posix = str_replace( '\\', '/', $rel_path );

	// В режиме без стейджинга применяем .distignore напрямую; в стейджинге разрешаем сгенерированный production vendor/.
	if ( ! $needs_prod_vendor && $should_ignore( $rel_posix ) ) {
		continue;
	}

	$entry_name = $plugin_slug . '/' . $rel_posix;

	if ( $item->isDir() ) {
		$zip->addEmptyDir( $entry_name );
	} elseif ( $item->isFile() ) {
		$zip->addFile( $full_path, $entry_name );
		$packed_files[] = $entry_name;
	}
}

$zip->close();

if ( '' !== $temp_base_dir ) {
	$remove_dir( $temp_base_dir );
}

// 6. Пост-проверка готового ZIP-архива (аналог verify-release.php).
$verify = new ZipArchive();
if ( true !== $verify->open( $zip_path ) ) {
	fwrite( STDERR, "Ошибка верификации: созданный архив не открывается.\n" );
	exit( 1 );
}

$expected_main = "{$plugin_slug}/{$plugin_slug}.php";
$found_main    = false;
$forbidden     = array( '/.git/', '/.github/', '/.phpstan.cache/', '/phpstan.neon', '/phpcs.xml', '/composer.json', '/composer.lock' );

for ( $i = 0; $i < $verify->numFiles; ++$i ) {
	$entry = (string) $verify->getNameIndex( $i );
	if ( ! str_starts_with( $entry, $plugin_slug . '/' ) || str_contains( $entry, '\\' ) || str_contains( $entry, '..' ) ) {
		$verify->close();
		fwrite( STDERR, "Ошибка верификации: некорректный путь внутри архива: {$entry}\n" );
		exit( 1 );
	}
	foreach ( $forbidden as $bad ) {
		if ( str_contains( $entry, $bad ) ) {
			$verify->close();
			fwrite( STDERR, "Ошибка верификации: в релиз утёк служебный файл: {$entry}\n" );
			exit( 1 );
		}
	}
	if ( $entry === $expected_main ) {
		$found_main = true;
	}
}
$verify->close();

if ( ! $found_main ) {
	fwrite( STDERR, "Ошибка верификации: в архиве отсутствует точка входа {$expected_main}\n" );
	exit( 1 );
}

sort( $packed_files );
$size_kb = round( (int) filesize( $zip_path ) / 1024, 2 );
$mode    = $needs_prod_vendor ? 'PSR-4 / prod-vendor' : 'чистый WP без vendor';

echo "✅ Релиз собран и проверен ({$mode}): dist/{$zip_filename} ({$size_kb} KB, файлов: " . count( $packed_files ) . ")\n";
foreach ( $packed_files as $packed ) {
	echo "   - {$packed}\n";
}
