<?php
/**
 * Кроссплатформенная проверка синтаксиса всех PHP-файлов плагина (`php -l`).
 *
 * Вынесена из однострочника composer.json, чтобы исключить интерполяцию `$переменных`
 * в bash на Linux-раннерах CI при сохранении работы в Windows cmd/PowerShell.
 *
 * @package Events_Extension
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$root_dir = (string) realpath( dirname( __DIR__ ) );
$excluded = array( '/vendor/', '/node_modules/', '/.phpstan.cache/', '/dist/' );

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $root_dir, FilesystemIterator::SKIP_DOTS )
);

foreach ( $iterator as $file ) {
	/** @var SplFileInfo $file */
	if ( ! $file->isFile() || 'php' !== $file->getExtension() ) {
		continue;
	}

	$normalized = str_replace( '\\', '/', $file->getPathname() );
	foreach ( $excluded as $dir ) {
		if ( str_contains( $normalized, $dir ) ) {
			continue 2;
		}
	}

	passthru( escapeshellarg( PHP_BINARY ) . ' -l ' . escapeshellarg( $file->getPathname() ), $exit_code );
	if ( 0 !== $exit_code ) {
		exit( $exit_code );
	}
}
