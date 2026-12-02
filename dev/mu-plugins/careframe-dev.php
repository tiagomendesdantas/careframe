<?php
/**
 * Development harness for the local demo only. Never shipped.
 *
 * - Captures every e-mail into the option `cf_dev_mails` instead of sending it.
 * - `/?cf_dev=state` (administrators only) returns the raw stored rows as JSON, so tests can check
 *   what is really in the database rather than what the screen shows.
 * - `/?cf_dev=webhook&url=…&secret=…` (administrators only) points the webhook connector at a local receiver.
 * - `/?cf_dev=crm` (administrators only) runs the CRM queue now.
 *
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'pre_wp_mail',
	static function ( $return, $atts ) {
		$mails   = get_option( 'cf_dev_mails', array() );
		$mails[] = array(
			'to'          => (array) $atts['to'],
			'subject'     => (string) $atts['subject'],
			'message'     => (string) $atts['message'],
			'attachments' => array_map( 'basename', (array) $atts['attachments'] ),
		);
		update_option( 'cf_dev_mails', $mails, false );
		return true;
	},
	10,
	2
);

// Deliver CRM events at the end of the request: Playground cannot loop back for WP-Cron.
add_filter( 'careframe_crm_deliver_inline', '__return_true' );

// Plain-HTTP receivers on the loopback interface are allowed for local tests.
add_filter(
	'http_request_host_is_external',
	static function ( $external, $host ) {
		return in_array( $host, array( '127.0.0.1', 'localhost' ), true ) ? true : $external;
	},
	10,
	2
);

add_action(
	'template_redirect',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['cf_dev'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json( array( 'error' => 'admin only' ), 403 );
		}
		global $wpdb;
		$action = sanitize_key( $_GET['cf_dev'] );

		if ( 'webhook' === $action ) {
			Careframe\Settings::update(
				array(
					'crm_webhook_enabled' => 1,
					'crm_webhook_url'     => esc_url_raw( wp_unslash( $_GET['url'] ?? '' ) ),
					'crm_webhook_secret'  => sanitize_text_field( wp_unslash( $_GET['secret'] ?? '' ) ),
				)
			);
			wp_send_json( array( 'ok' => true ) );
		}
		if ( 'crm' === $action ) {
			wp_send_json( array( 'processed' => Careframe\Crm\Dispatcher::process( 50 ) ) );
		}
		if ( 'crm_test' === $action ) {
			$secret = (string) Careframe\Settings::get( 'crm_webhook_secret', '' );
			wp_send_json(
				array(
					'secret_sha' => hash( 'sha256', $secret ),
					'secret_len' => strlen( $secret ),
					'url'        => Careframe\Settings::get( 'crm_webhook_url' ),
					'result'     => Careframe\Crm\Dispatcher::send_test( 'webhook' ),
				)
			);
		}
		if ( 'reset_mail' === $action ) {
			update_option( 'cf_dev_mails', array(), false );
			wp_send_json( array( 'ok' => true ) );
		}

		$rows = array();
		foreach ( array( 'submissions', 'files', 'appointments', 'slot_locks', 'crm_queue', 'events' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows[ $table ] = $wpdb->get_results( 'SELECT * FROM ' . Careframe\Installer::table( $table ) . ' ORDER BY 1 DESC LIMIT 50', ARRAY_A );
		}
		$dir   = Careframe\Forms\Uploads::dir();
		$files = array();
		foreach ( (array) glob( $dir . '/*.enc' ) as $path ) {
			$files[ basename( $path ) ] = base64_encode( (string) file_get_contents( $path, false, null, 0, 64 ) );
		}
		wp_send_json(
			array(
				'tables'      => $rows,
				'mails'       => get_option( 'cf_dev_mails', array() ),
				'upload_head' => $files,
				'key_source'  => Careframe\Crypto::source(),
			)
		);
		// phpcs:enable
	}
);
