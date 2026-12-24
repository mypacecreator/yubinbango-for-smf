<?php
/**
 * Admin screen (Tools > YubinBango Data) to fetch the latest postal code data.
 *
 * @package yubinbango-for-smf
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'YBSMF_ADMIN_SLUG', 'ybsmf-data' );

/**
 * Add the page under the Tools menu.
 */
function ybsmf_admin_menu() {
	add_management_page(
		__( 'YubinBango Data', 'yubinbango-for-smf' ),
		__( 'YubinBango Data', 'yubinbango-for-smf' ),
		'manage_options',
		YBSMF_ADMIN_SLUG,
		'ybsmf_render_admin_page'
	);
}
add_action( 'admin_menu', 'ybsmf_admin_menu' );

/**
 * URL of the admin page.
 *
 * @return string
 */
function ybsmf_admin_page_url() {
	return admin_url( 'tools.php?page=' . YBSMF_ADMIN_SLUG );
}

/**
 * Remember a notice for the next page view.
 *
 * @param string $type    "success" or "error".
 * @param string $message Message.
 */
function ybsmf_set_notice( $type, $message ) {
	set_transient(
		'ybsmf_notice_' . get_current_user_id(),
		array(
			'type'    => $type,
			'message' => $message,
		),
		MINUTE_IN_SECONDS
	);
}

/**
 * Handle the "fetch the latest data" button.
 */
function ybsmf_handle_update() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'yubinbango-for-smf' ), 403 );
	}
	check_admin_referer( 'ybsmf_update_data' );

	$result = ybsmf_update_data();
	if ( is_wp_error( $result ) ) {
		ybsmf_set_notice( 'error', $result->get_error_message() );
	} elseif ( 'current' === $result['status'] ) {
		/* translators: %s: date (YYYY-MM-DD). */
		ybsmf_set_notice( 'success', sprintf( __( 'The data is already up to date (upstream: %s).', 'yubinbango-for-smf' ), $result['meta']['upstream_date'] ) );
	} else {
		ybsmf_set_notice(
			'success',
			sprintf(
				/* translators: 1: date (YYYY-MM-DD), 2: number of records. */
				__( 'Updated the postal code data (upstream: %1$s, %2$s records).', 'yubinbango-for-smf' ),
				$result['meta']['upstream_date'],
				number_format_i18n( $result['meta']['records'] )
			)
		);
	}
	wp_safe_redirect( ybsmf_admin_page_url() );
	exit;
}
add_action( 'admin_post_ybsmf_update_data', 'ybsmf_handle_update' );

/**
 * Handle the "switch back to the bundled data" button.
 */
function ybsmf_handle_reset() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do this.', 'yubinbango-for-smf' ), 403 );
	}
	check_admin_referer( 'ybsmf_reset_data' );

	$result = ybsmf_reset_data();
	if ( is_wp_error( $result ) ) {
		ybsmf_set_notice( 'error', $result->get_error_message() );
	} else {
		ybsmf_set_notice( 'success', __( 'Switched back to the bundled data.', 'yubinbango-for-smf' ) );
	}
	wp_safe_redirect( ybsmf_admin_page_url() );
	exit;
}
add_action( 'admin_post_ybsmf_reset_data', 'ybsmf_handle_reset' );

/**
 * Print one row describing a data set.
 *
 * @param string $label Row label.
 * @param array  $meta  Data information (empty when there is none).
 */
function ybsmf_render_data_row( $label, $meta ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
	if ( empty( $meta['upstream_date'] ) ) {
		esc_html_e( 'Not downloaded', 'yubinbango-for-smf' );
	} else {
		printf(
			/* translators: 1: date (YYYY-MM-DD), 2: number of records. */
			esc_html__( 'Upstream date: %1$s, %2$s records', 'yubinbango-for-smf' ),
			esc_html( $meta['upstream_date'] ),
			esc_html( number_format_i18n( $meta['records'] ) )
		);
		if ( ! empty( $meta['downloaded_at'] ) ) {
			echo '<br />';
			printf(
				/* translators: %s: date and time (UTC). */
				esc_html__( 'Downloaded on: %s (UTC)', 'yubinbango-for-smf' ),
				esc_html( $meta['downloaded_at'] )
			);
		}
	}
	echo '</td></tr>';
}

/**
 * Render the page.
 */
function ybsmf_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$notice_key = 'ybsmf_notice_' . get_current_user_id();
	$notice     = get_transient( $notice_key );
	delete_transient( $notice_key );

	$bundled    = ybsmf_get_bundled_meta();
	$downloaded = ybsmf_get_downloaded_meta();
	$active     = ybsmf_get_active_data();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'YubinBango Data', 'yubinbango-for-smf' ); ?></h1>

		<?php if ( is_array( $notice ) ) : ?>
			<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?>"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
		<?php endif; ?>

		<p>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: link to the YubinBango project */
					__( 'The plugin ships with a snapshot of the postal code data. Changes such as municipal mergers are not reflected until the data is updated. You can fetch the latest data from the %s here.', 'yubinbango-for-smf' ),
					'<a href="https://github.com/yubinbango/yubinbango-data" target="_blank" rel="noopener noreferrer">' . esc_html__( 'YubinBango project', 'yubinbango-for-smf' ) . '</a>'
				),
				array(
					'a' => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
				)
			);
			?>
		</p>
		<p><?php esc_html_e( 'This plugin relies on the postal code data of the YubinBango project, an open source project. We are grateful to its contributors.', 'yubinbango-for-smf' ); ?></p>
		<p>
			<?php esc_html_e( 'When you press the button, this server downloads the data once from GitHub (github.com). No postal codes, visitor information or site URL are sent. Nothing is downloaded at any other time.', 'yubinbango-for-smf' ); ?>
		</p>

		<table class="widefat striped" style="max-width: 720px;">
			<tbody>
				<?php
				ybsmf_render_data_row( __( 'Bundled data', 'yubinbango-for-smf' ), $bundled );
				ybsmf_render_data_row( __( 'Downloaded data', 'yubinbango-for-smf' ), $downloaded );
				?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Data in use', 'yubinbango-for-smf' ); ?></th>
					<td><?php echo 'downloaded' === $active['origin'] ? esc_html__( 'Downloaded data', 'yubinbango-for-smf' ) : esc_html__( 'Bundled data', 'yubinbango-for-smf' ); ?></td>
				</tr>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display: inline-block; margin-top: 1em;">
			<input type="hidden" name="action" value="ybsmf_update_data" />
			<?php wp_nonce_field( 'ybsmf_update_data' ); ?>
			<?php submit_button( __( 'Fetch the latest data', 'yubinbango-for-smf' ), 'primary', 'submit', false ); ?>
		</form>

		<?php if ( $downloaded ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display: inline-block; margin-top: 1em;">
				<input type="hidden" name="action" value="ybsmf_reset_data" />
				<?php wp_nonce_field( 'ybsmf_reset_data' ); ?>
				<?php submit_button( __( 'Switch back to the bundled data', 'yubinbango-for-smf' ), 'secondary', 'submit', false ); ?>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
