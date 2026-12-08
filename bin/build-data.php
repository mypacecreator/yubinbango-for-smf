<?php
/**
 * Build the bundled postal code data (JSON) from YubinBango data files.
 *
 * Usage:
 *   php bin/build-data.php /path/to/yubinbango-data/data
 *
 * The source directory contains files such as 100.js, whose content is
 * `$yubin({...});`. Each file is converted to data/100.json.
 *
 * @package yubinbango-for-smf
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

if ( empty( $argv[1] ) || ! is_dir( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php bin/build-data.php /path/to/yubinbango-data/data\n" );
	exit( 1 );
}

$source = rtrim( $argv[1], '/' );
$dest   = dirname( __DIR__ ) . '/data';

if ( ! is_dir( $dest ) && ! mkdir( $dest, 0755, true ) ) {
	fwrite( STDERR, "Cannot create {$dest}\n" );
	exit( 1 );
}

$count = 0;
foreach ( glob( $source . '/[0-9][0-9][0-9].js' ) as $file ) {
	$body = trim( file_get_contents( $file ) );
	if ( ! preg_match( '/^\$yubin\((.*)\);?$/s', $body, $m ) ) {
		fwrite( STDERR, "Skip (unexpected format): {$file}\n" );
		continue;
	}
	$decoded = json_decode( $m[1], true );
	if ( ! is_array( $decoded ) ) {
		fwrite( STDERR, "Skip (invalid JSON): {$file}\n" );
		continue;
	}
	$json = json_encode( $decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	file_put_contents( $dest . '/' . basename( $file, '.js' ) . '.json', $json );
	++$count;
}

echo "Converted {$count} files.\n";
