<?php
/**
 * Conversion helpers for YubinBango postal code data.
 *
 * Shared by the update tool and bin/build-data.php. This file must not depend
 * on WordPress functions.
 *
 * @package yubinbango-for-smf
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parse the content of a YubinBango JSONP file (`$yubin({...});`) as data.
 *
 * The content is never executed.
 *
 * @param string $text File content.
 * @return array|null Records keyed by 7-digit postal code, or null when the content is not valid.
 */
function ybsmf_parse_jsonp( $text ) {
	if ( ! preg_match( '/^\$yubin\((.*)\);?$/s', trim( $text ), $matches ) ) {
		return null;
	}
	$records = json_decode( $matches[1], true );
	return is_array( $records ) ? $records : null;
}

/**
 * Check the structure of parsed records.
 *
 * @param array $records Records keyed by postal code.
 * @return bool Whether every record looks like [ prefecture code, city, town, ... ].
 */
function ybsmf_is_valid_records( $records ) {
	if ( ! is_array( $records ) || ! $records ) {
		return false;
	}
	foreach ( $records as $code => $row ) {
		// PHP turns numeric string keys such as "1000001" into integers.
		if ( ! preg_match( '/^\d{7}$/', (string) $code ) ) {
			return false;
		}
		if ( ! is_array( $row ) || count( $row ) < 3 ) {
			return false;
		}
	}
	return true;
}

/**
 * Encode records as JSON.
 *
 * @param array $records Records keyed by postal code.
 * @return string|false JSON.
 */
function ybsmf_encode_records( $records ) {
	return wp_json_encode( $records, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}

/**
 * Build the information file stored next to the data.
 *
 * @param string $commit   Upstream commit SHA (empty when unknown).
 * @param string $date     Upstream update date, YYYY-MM-DD.
 * @param int    $files    Number of data files.
 * @param int    $records  Number of postal code records.
 * @return array
 */
function ybsmf_build_meta( $commit, $date, $files, $records ) {
	return array(
		'source'          => 'https://github.com/yubinbango/yubinbango-data',
		'upstream_commit' => $commit,
		'upstream_date'   => $date,
		'files'           => (int) $files,
		'records'         => (int) $records,
	);
}
