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

// Parse and validate every file first, so that nothing is written when one is broken.
$sources = glob( $source . '/[0-9][0-9][0-9].js' );
$parsed  = array();
$records = 0;
foreach ( $sources as $file ) {
	$data = ybsmf_parse_jsonp( file_get_contents( $file ) );
	if ( ! ybsmf_is_valid_records( $data ) ) {
		fwrite( STDERR, 'Invalid file: ' . $file . "\n" );
		exit( 1 );
	}
	$parsed[ basename( $file, '.js' ) ] = $data;
	$records                           += count( $data );
}
$files = count( $parsed );

// Refuse a source that is much smaller than the current data (an upstream failure).
$previous = is_readable( $dest . '/meta.json' ) ? json_decode( (string) file_get_contents( $dest . '/meta.json' ), true ) : null;
if ( is_array( $previous ) && ! empty( $previous['records'] ) && $records < $previous['records'] * 0.9 ) {
	fwrite( STDERR, "The source has far fewer records ({$records}) than the current data ({$previous['records']}). Nothing was written.\n" );
	exit( 1 );
}
if ( 0 === $files ) {
	fwrite( STDERR, "No data files were found in {$source}.\n" );
	exit( 1 );
}

foreach ( $parsed as $prefix => $data ) {
	file_put_contents( $dest . '/' . $prefix . '.json', ybsmf_encode_records( $data ) );
}
// Remove files for prefixes that no longer exist upstream.
foreach ( glob( $dest . '/[0-9][0-9][0-9].json' ) as $file ) {
	if ( ! isset( $parsed[ basename( $file, '.json' ) ] ) ) {
		unlink( $file );
		echo 'Removed ' . basename( $file ) . "\n";
	}
}

$meta = ybsmf_build_meta( (string) $options['commit'], $options['date'], $files, $records );
file_put_contents( $dest . '/meta.json', json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

echo "Converted {$files} files, {$records} records (upstream {$options['date']}, {$meta['upstream_commit']}).\n";
