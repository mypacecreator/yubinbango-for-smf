<?php
/**
 * Build the bundled postal code data (JSON) from YubinBango data files.
 *
 * Usage:
 *   php bin/build-data.php /path/to/yubinbango-data/data [--commit=SHA] [--date=YYYY-MM-DD]
 *
 * The source directory contains files such as 100.js, whose content is
 * `$yubin({...});`. Each file is converted to data/100.json, and data/meta.json
 * records where the data came from. When the source directory is inside a Git
 * checkout, the commit and date are read from it. Otherwise pass them with
 * --commit and --date.
 *
 * @package yubinbango-for-smf
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
require_once ABSPATH . 'includes/converter.php';

/**
 * Minimal replacement for wp_json_encode() outside WordPress.
 *
 * @param mixed $data  Data.
 * @param int   $flags Flags.
 * @return string|false
 */
function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}

$options = array();
$args    = array();
foreach ( array_slice( $argv, 1 ) as $arg ) {
	if ( preg_match( '/^--(commit|date)=(.*)$/', $arg, $m ) ) {
		$options[ $m[1] ] = $m[2];
	} else {
		$args[] = $arg;
	}
}

if ( empty( $args[0] ) || ! is_dir( $args[0] ) ) {
	fwrite( STDERR, "Usage: php bin/build-data.php /path/to/yubinbango-data/data [--commit=SHA] [--date=YYYY-MM-DD]\n" );
	exit( 1 );
}

$source = rtrim( $args[0], '/' );
$dest   = ABSPATH . 'data';

if ( ! is_dir( $dest ) && ! mkdir( $dest, 0755, true ) ) {
	fwrite( STDERR, "Cannot create {$dest}\n" );
	exit( 1 );
}

if ( empty( $options['commit'] ) || empty( $options['date'] ) ) {
	$repo = escapeshellarg( dirname( $source ) );
	if ( empty( $options['commit'] ) ) {
		$options['commit'] = trim( (string) shell_exec( "git -C {$repo} rev-parse HEAD 2>/dev/null" ) );
	}
	if ( empty( $options['date'] ) ) {
		$options['date'] = trim( (string) shell_exec( "git -C {$repo} log -1 --format=%cs 2>/dev/null" ) );
	}
}
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $options['date'] ?? '' ) ) ) {
	fwrite( STDERR, "The upstream date is unknown. Pass --date=YYYY-MM-DD.\n" );
	exit( 1 );
}

$files   = 0;
$records = 0;
foreach ( glob( $source . '/[0-9][0-9][0-9].js' ) as $file ) {
	$parsed = ybsmf_parse_jsonp( file_get_contents( $file ) );
	if ( ! ybsmf_is_valid_records( $parsed ) ) {
		fwrite( STDERR, 'Invalid file: ' . $file . "\n" );
		exit( 1 );
	}
	file_put_contents( $dest . '/' . basename( $file, '.js' ) . '.json', ybsmf_encode_records( $parsed ) );
	++$files;
	$records += count( $parsed );
}

$meta = ybsmf_build_meta( (string) $options['commit'], $options['date'], $files, $records );
file_put_contents( $dest . '/meta.json', json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

echo "Converted {$files} files, {$records} records (upstream {$options['date']}, {$meta['upstream_commit']}).\n";
