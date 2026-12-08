<?php
/**
 * Postal code data: which data to use, and fetching the latest data.
 *
 * @package yubinbango-for-smf
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Archive of the upstream data (the default branch of yubinbango-data).
 *
 * Define this constant in wp-config.php to download from somewhere else, for
 * example a mirror or an archive of a specific commit. The archive must have
 * the same layout: <folder>/data/NNN.js.
 */
if ( ! defined( 'YBSMF_UPSTREAM_ZIP_URL' ) ) {
	define( 'YBSMF_UPSTREAM_ZIP_URL', 'https://github.com/yubinbango/yubinbango-data/archive/refs/heads/gh-pages.zip' );
}

/**
 * Option that holds the information of the downloaded data.
 */
define( 'YBSMF_OPTION_DOWNLOADED', 'ybsmf_downloaded_data' );

/**
 * Folder name inside the uploads directory.
 */
define( 'YBSMF_UPLOADS_DIR', 'yubinbango-for-smf' );

/**
 * Get the information of the bundled data.
 *
 * @return array Empty when the information file is missing.
 */
function ybsmf_get_bundled_meta() {
	static $meta = null;
	if ( null === $meta ) {
		$file = plugin_dir_path( YBSMF_FILE ) . 'data/meta.json';
		$meta = file_exists( $file ) ? wp_json_file_decode( $file, array( 'associative' => true ) ) : array();
		$meta = is_array( $meta ) ? $meta : array();
	}
	return $meta;
}

/**
 * Get the information of the downloaded data.
 *
 * @return array Empty when no data has been downloaded.
 */
function ybsmf_get_downloaded_meta() {
	$meta = get_option( YBSMF_OPTION_DOWNLOADED, array() );
	return is_array( $meta ) ? $meta : array();
}

/**
 * Get the path and URL of the downloaded data.
 *
 * @return array|null { 'base_dir', 'data_dir', 'data_url' } or null when the uploads directory is not usable.
 */
function ybsmf_get_uploads_paths() {
	$upload = wp_upload_dir( null, false );
	if ( ! empty( $upload['error'] ) ) {
		return null;
	}
	$base = trailingslashit( $upload['basedir'] ) . YBSMF_UPLOADS_DIR . '/';
	return array(
		'base_dir' => $base,
		'data_dir' => $base . 'data/',
		'data_url' => trailingslashit( $upload['baseurl'] ) . YBSMF_UPLOADS_DIR . '/data/',
	);
}

/**
 * Decide which data to use: the downloaded data when it is at least as new
 * as the bundled data, otherwise the bundled data.
 *
 * @return array { 'origin' => 'bundled'|'downloaded', 'url' => string, 'version' => string, 'meta' => array }
 */
function ybsmf_get_active_data() {
	$bundled    = ybsmf_get_bundled_meta();
	$downloaded = ybsmf_get_downloaded_meta();
	$paths      = ybsmf_get_uploads_paths();

	$use_downloaded = $paths
		&& ! empty( $downloaded['upstream_date'] )
		&& is_dir( $paths['data_dir'] )
		&& ( empty( $bundled['upstream_date'] ) || strcmp( $downloaded['upstream_date'], $bundled['upstream_date'] ) >= 0 );

	if ( $use_downloaded ) {
		return array(
			'origin'  => 'downloaded',
			'url'     => $paths['data_url'],
			'version' => ! empty( $downloaded['upstream_commit'] ) ? substr( $downloaded['upstream_commit'], 0, 12 ) : $downloaded['upstream_date'],
			'meta'    => $downloaded,
		);
	}

	return array(
		'origin'  => 'bundled',
		'url'     => plugin_dir_url( YBSMF_FILE ) . 'data/',
		'version' => YBSMF_VERSION,
		'meta'    => $bundled,
	);
}

/**
 * Take the lock that keeps updates and resets from running at the same time.
 *
 * The lock expires by itself (longer than the longest download) in case a request dies.
 *
 * @return bool Whether the lock was taken.
 */
function ybsmf_acquire_lock() {
	if ( get_transient( 'ybsmf_updating' ) ) {
		return false;
	}
	set_transient( 'ybsmf_updating', 1, 10 * MINUTE_IN_SECONDS );
	return true;
}

/**
 * Release the lock.
 */
function ybsmf_release_lock() {
	delete_transient( 'ybsmf_updating' );
}

/**
 * Error returned when another update or reset is running.
 *
 * @return WP_Error
 */
function ybsmf_busy_error() {
	return new WP_Error( 'ybsmf_busy', __( 'An update is already in progress. Please try again in a few minutes.', 'yubinbango-for-smf' ) );
}

/**
 * Fetch the latest data from upstream and store it in the uploads directory.
 *
 * @return array|WP_Error { 'status' => 'updated'|'current', 'meta' => array } or an error.
 */
function ybsmf_update_data() {
	if ( ! ybsmf_acquire_lock() ) {
		return ybsmf_busy_error();
	}
	$result = ybsmf_run_update();
	ybsmf_release_lock();
	return $result;
}

/**
 * Do the work of ybsmf_update_data().
 *
 * @return array|WP_Error
 */
function ybsmf_run_update() {
	global $wp_filesystem;

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';

	wp_raise_memory_limit( 'admin' );
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 300 );
	}

	$paths = ybsmf_get_uploads_paths();
	if ( ! $paths || ! WP_Filesystem() ) {
		return new WP_Error( 'ybsmf_filesystem', __( 'Could not prepare the file system. The uploads folder may not be writable, or the server may require FTP credentials.', 'yubinbango-for-smf' ) );
	}

	$work = $paths['base_dir'] . 'work-' . wp_generate_password( 8, false ) . '/';
	$zip  = wp_tempnam( 'ybsmf-data.zip' );
	if ( ! wp_mkdir_p( $work ) || ! $zip ) {
		return new WP_Error( 'ybsmf_filesystem', __( 'Could not prepare the file system. The uploads folder may not be writable, or the server may require FTP credentials.', 'yubinbango-for-smf' ) );
	}

	$result = ybsmf_download_and_store( $zip, $work, $paths );

	$wp_filesystem->delete( $work, true );
	if ( $zip && file_exists( $zip ) ) {
		wp_delete_file( $zip );
	}
	return $result;
}

/**
 * Download the archive, convert and validate it, and replace the stored data.
 *
 * @param string $zip   Path of a temporary file for the archive.
 * @param string $work  Temporary working directory (removed by the caller).
 * @param array  $paths Paths from ybsmf_get_uploads_paths().
 * @return array|WP_Error
 */
function ybsmf_download_and_store( $zip, $work, $paths ) {
	global $wp_filesystem;

	$url = YBSMF_UPSTREAM_ZIP_URL;

	// A generic user agent keeps the site URL out of the request.
	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'    => 300,
			'stream'     => true,
			'filename'   => $zip,
			'user-agent' => 'YubinBango-for-SMF',
		)
	);
	if ( is_wp_error( $response ) ) {
		/* translators: %s: error message. */
		return new WP_Error( 'ybsmf_download', sprintf( __( 'Could not download the data: %s', 'yubinbango-for-smf' ), $response->get_error_message() ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		/* translators: %d: HTTP status code. */
		return new WP_Error( 'ybsmf_download', sprintf( __( 'Could not download the data (HTTP status %d).', 'yubinbango-for-smf' ), $code ) );
	}

	// The archive carries the commit time as the file time and the commit SHA as its comment.
	$archive    = new PclZip( $zip );
	$commit     = '';
	$date       = '';
	$properties = $archive->properties();
	if ( is_array( $properties ) && ! empty( $properties['comment'] ) && preg_match( '/^[0-9a-f]{40}$/', trim( $properties['comment'] ) ) ) {
		$commit = trim( $properties['comment'] );
	}
	$list = $archive->listContent();
	if ( is_array( $list ) ) {
		$mtime = max( wp_list_pluck( $list, 'mtime' ) );
		$date  = $mtime ? gmdate( 'Y-m-d', $mtime ) : '';
	}
	if ( ! $date ) {
		$date = gmdate( 'Y-m-d' );
	}

	$active = ybsmf_get_active_data();
	if ( ( $commit && ! empty( $active['meta']['upstream_commit'] ) && $commit === $active['meta']['upstream_commit'] )
		|| ( ! empty( $active['meta']['upstream_date'] ) && strcmp( $date, $active['meta']['upstream_date'] ) < 0 ) ) {
		return array(
			'status' => 'current',
			'meta'   => $active['meta'],
		);
	}

	$unzipped = unzip_file( $zip, $work . 'src' );
	if ( is_wp_error( $unzipped ) ) {
		/* translators: %s: error message. */
		return new WP_Error( 'ybsmf_unzip', sprintf( __( 'Could not extract the downloaded file: %s', 'yubinbango-for-smf' ), $unzipped->get_error_message() ) );
	}

	$source = '';
	foreach ( (array) $wp_filesystem->dirlist( $work . 'src' ) as $name => $info ) {
		if ( 'd' === $info['type'] && $wp_filesystem->is_dir( $work . 'src/' . $name . '/data' ) ) {
			$source = $work . 'src/' . $name . '/data/';
			break;
		}
	}
	if ( ! $source ) {
		return new WP_Error( 'ybsmf_format', __( 'The downloaded file does not contain postal code data.', 'yubinbango-for-smf' ) );
	}

	$staging = $work . 'staging/';
	if ( ! wp_mkdir_p( $staging ) ) {
		return new WP_Error( 'ybsmf_filesystem', __( 'Could not prepare the file system. The uploads folder may not be writable, or the server may require FTP credentials.', 'yubinbango-for-smf' ) );
	}

	$files   = 0;
	$records = 0;
	foreach ( (array) $wp_filesystem->dirlist( $source ) as $name => $info ) {
		if ( ! preg_match( '/^(\d{3})\.js$/', $name, $matches ) ) {
			continue;
		}
		$parsed = ybsmf_parse_jsonp( (string) $wp_filesystem->get_contents( $source . $name ) );
		if ( ! ybsmf_is_valid_records( $parsed ) ) {
			/* translators: %s: file name. */
			return new WP_Error( 'ybsmf_format', sprintf( __( 'The file %s could not be read. The data was not updated.', 'yubinbango-for-smf' ), $name ) );
		}
		if ( ! $wp_filesystem->put_contents( $staging . $matches[1] . '.json', ybsmf_encode_records( $parsed ) ) ) {
			return new WP_Error( 'ybsmf_save', __( 'Could not save the data. The current data was not changed.', 'yubinbango-for-smf' ) );
		}
		++$files;
		$records += count( $parsed );
	}

	// Refuse data that is much smaller than what the plugin ships with (a broken upstream).
	$bundled = ybsmf_get_bundled_meta();
	if ( ! $files || ( ! empty( $bundled['records'] ) && $records < $bundled['records'] * 0.9 ) ) {
		return new WP_Error( 'ybsmf_shrunk', __( 'The new data has far fewer records than the current data, so it was not applied.', 'yubinbango-for-smf' ) );
	}

	$meta                  = ybsmf_build_meta( $commit, $date, $files, $records );
	$meta['downloaded_at'] = gmdate( 'Y-m-d H:i:s' );
	if ( ! $wp_filesystem->put_contents( $staging . 'meta.json', wp_json_encode( $meta ) ) ) {
		return new WP_Error( 'ybsmf_save', __( 'Could not save the data. The current data was not changed.', 'yubinbango-for-smf' ) );
	}

	// Swap the directories. The current data stays when anything fails.
	$old = $work . 'previous/';
	if ( $wp_filesystem->exists( $paths['data_dir'] ) && ! $wp_filesystem->move( $paths['data_dir'], $old ) ) {
		return new WP_Error( 'ybsmf_save', __( 'Could not save the data. The current data was not changed.', 'yubinbango-for-smf' ) );
	}
	if ( ! $wp_filesystem->move( $staging, $paths['data_dir'] ) ) {
		if ( $wp_filesystem->exists( $old ) ) {
			$wp_filesystem->move( $old, $paths['data_dir'] );
		}
		return new WP_Error( 'ybsmf_save', __( 'Could not save the data. The current data was not changed.', 'yubinbango-for-smf' ) );
	}

	update_option( YBSMF_OPTION_DOWNLOADED, $meta, false );

	return array(
		'status' => 'updated',
		'meta'   => $meta,
	);
}

/**
 * Delete the downloaded data and go back to the bundled data.
 *
 * Refused while an update is running, so that the update cannot bring the
 * downloaded data back after the reset.
 *
 * @return true|WP_Error
 */
function ybsmf_reset_data() {
	global $wp_filesystem;

	if ( ! ybsmf_acquire_lock() ) {
		return ybsmf_busy_error();
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';

	delete_option( YBSMF_OPTION_DOWNLOADED );
	$paths = ybsmf_get_uploads_paths();
	if ( $paths && WP_Filesystem() ) {
		$wp_filesystem->delete( $paths['base_dir'], true );
	}

	ybsmf_release_lock();
	return true;
}
