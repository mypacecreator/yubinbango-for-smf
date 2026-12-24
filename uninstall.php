<?php
/**
 * Remove the downloaded data when the plugin is deleted.
 *
 * @package yubinbango-for-smf
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wp_filesystem;

delete_option( 'ybsmf_downloaded_data' );
delete_transient( 'ybsmf_updating' );

require_once ABSPATH . 'wp-admin/includes/file.php';
$ybsmf_upload = wp_upload_dir( null, false );
if ( empty( $ybsmf_upload['error'] ) && WP_Filesystem() ) {
	$wp_filesystem->delete( trailingslashit( $ybsmf_upload['basedir'] ) . 'yubinbango-for-smf', true );
}
