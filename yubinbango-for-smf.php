<?php
/**
 * Plugin Name:       YubinBango for Snow Monkey Forms
 * Description:       Adds postal code to address auto-completion to Snow Monkey Forms, using YubinBango data.
 * Version:           0.1.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            mypacecreator
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       yubinbango-for-smf
 * Domain Path:       /languages
 *
 * @package yubinbango-for-smf
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'YBSMF_VERSION', '0.1.0' );
define( 'YBSMF_URL', plugin_dir_url( __FILE__ ) );

/**
 * Base URL of the YubinBango data on GitHub (used only when the data source is "github").
 */
define( 'YBSMF_GITHUB_DATA_URL', 'https://yubinbango.github.io/yubinbango-data/data/' );

/**
 * Load the bundled translations.
 *
 * Translations delivered from translate.wordpress.org take precedence over
 * the bundled files.
 */
function ybsmf_load_textdomain() {
	load_plugin_textdomain( 'yubinbango-for-smf', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'ybsmf_load_textdomain' );

/**
 * Enqueue assets when a Snow Monkey Forms form is rendered.
 *
 * Hooking the block render means the assets are loaded only on pages that
 * actually contain a form, wherever the block is placed (content, template,
 * reusable block, widget area).
 *
 * @param string $block_content Rendered block content.
 * @return string Unmodified block content.
 */
function ybsmf_enqueue_on_form_render( $block_content ) {
	ybsmf_enqueue_assets();
	return $block_content;
}
add_filter( 'render_block_snow-monkey-forms/snow-monkey-form', 'ybsmf_enqueue_on_form_render' );

/**
 * Enqueue the script and style (once).
 */
function ybsmf_enqueue_assets() {
	if ( wp_script_is( 'ybsmf', 'enqueued' ) ) {
		return;
	}

	wp_enqueue_style( 'ybsmf', YBSMF_URL . 'assets/css/ybsmf.css', array(), YBSMF_VERSION );
	wp_enqueue_script(
		'ybsmf',
		YBSMF_URL . 'assets/js/ybsmf.js',
		array(),
		YBSMF_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_add_inline_script(
		'ybsmf',
		'var ybsmfConfig = ' . wp_json_encode( ybsmf_get_script_config() ) . ';',
		'before'
	);
}

/**
 * Build the configuration passed to the script.
 *
 * @return array
 */
function ybsmf_get_script_config() {
	/**
	 * Filters the data source: "bundled" (default, no external requests) or "github".
	 *
	 * @param string $source Data source.
	 */
	$source = apply_filters( 'ybsmf_data_source', 'bundled' );

	if ( 'github' === $source ) {
		$data_url = YBSMF_GITHUB_DATA_URL;
		$format   = 'jsonp';
	} else {
		$data_url = YBSMF_URL . 'data/';
		$format   = 'json';
	}

	return array(
		'dataUrl'    => $data_url,
		'format'     => $format,
		/**
		 * Filters whether to overwrite address fields the visitor already filled in.
		 *
		 * @param bool $overwrite Default false.
		 */
		'overwrite'  => (bool) apply_filters( 'ybsmf_overwrite', false ),
		/**
		 * Filters whether to remove parenthesized notes from the town name.
		 *
		 * @param bool $strip Default true.
		 */
		'stripNotes' => (bool) apply_filters( 'ybsmf_strip_notes', true ),
		/**
		 * Filters the messages shown below the postal code field.
		 *
		 * @param array $messages {
		 *     Messages.
		 *
		 *     @type string $notFound Shown when no address matches the postal code.
		 *     @type string $error    Shown when the lookup fails.
		 * }
		 */
		'strings'    => apply_filters(
			'ybsmf_messages',
			array(
				'notFound' => __( 'No matching address was found.', 'yubinbango-for-smf' ),
				'error'    => __( 'Could not look up the address. Please enter it manually.', 'yubinbango-for-smf' ),
			)
		),
	);
}
