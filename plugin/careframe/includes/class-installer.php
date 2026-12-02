<?php
/**
 * Database tables, roles and scheduled events.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Installer {

	const CAPS = array(
		'fd_view_submissions',
		'fd_manage_submissions',
		'fd_view_appointments',
		'fd_manage_appointments',
		'fd_export',
		'fd_manage_settings',
	);

	const STAFF_CAPS = array(
		'fd_view_submissions',
		'fd_manage_submissions',
		'fd_view_appointments',
		'fd_manage_appointments',
	);

	public static function activate(): void {
		self::tables();
		self::roles();
		self::schedule();
		update_option( 'fdk_db_version', CAREFRAME_DB_VERSION, false );

		// Post types must exist before rewrite rules are flushed.
		Directory\Post_Types::register();
		flush_rewrite_rules();

		if ( false === get_option( 'fdk_setup_done' ) ) {
			set_transient( 'fdk_redirect_to_setup', 1, 60 );
		}
	}

	public static function deactivate(): void {
		foreach ( array( 'fdk_hourly', 'fdk_crm_tick' ) as $hook ) {
			$next = wp_next_scheduled( $hook );
			while ( $next ) {
				wp_unschedule_event( $next, $hook );
				$next = wp_next_scheduled( $hook );
			}
		}
		flush_rewrite_rules();
	}

	/**
	 * Run on every load: creates tables after an update that did not go through activation.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'fdk_db_version' ) !== CAREFRAME_DB_VERSION ) {
			self::tables();
			self::roles();
			update_option( 'fdk_db_version', CAREFRAME_DB_VERSION, false );
		}
		self::schedule();
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'fdk_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'fdk_hourly' );
		}
		if ( ! wp_next_scheduled( 'fdk_crm_tick' ) ) {
			wp_schedule_event( time() + 60, 'fdk_five_minutes', 'fdk_crm_tick' );
		}
	}

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'fdk_' . $name;
	}

	public static function tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = array(
			'submissions'  => self::table( 'submissions' ),
			'files'        => self::table( 'files' ),
			'appointments' => self::table( 'appointments' ),
			'slot_locks'   => self::table( 'slot_locks' ),
			'crm_queue'    => self::table( 'crm_queue' ),
			'events'       => self::table( 'events' ),
		);

		dbDelta(
			"CREATE TABLE {$t['submissions']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id bigint(20) unsigned NOT NULL DEFAULT 0,
			form_key varchar(64) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'new',
			assigned_to bigint(20) unsigned NOT NULL DEFAULT 0,
			data_public longtext NOT NULL,
			data_sealed longtext NOT NULL,
			email_hash char(64) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			consent_at datetime DEFAULT NULL,
			consent_hash char(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			purge_after datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY form_status (form_id,status),
			KEY created_at (created_at),
			KEY email_hash (email_hash),
			KEY purge_after (purge_after)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['files']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			submission_id bigint(20) unsigned NOT NULL,
			field_key varchar(64) NOT NULL DEFAULT '',
			stored_name varchar(80) NOT NULL,
			name_sealed text NOT NULL,
			mime varchar(100) NOT NULL DEFAULT '',
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY submission_id (submission_id)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['appointments']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider_id bigint(20) unsigned NOT NULL,
			service_id bigint(20) unsigned NOT NULL DEFAULT 0,
			start_utc datetime NOT NULL,
			end_utc datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'confirmed',
			client_sealed longtext NOT NULL,
			email_hash char(64) NOT NULL DEFAULT '',
			client_tz varchar(64) NOT NULL DEFAULT '',
			token_hash char(64) NOT NULL DEFAULT '',
			reminder_sent_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY provider_start (provider_id,start_utc),
			KEY status_start (status,start_utc),
			KEY email_hash (email_hash)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['slot_locks']} (
			provider_id bigint(20) unsigned NOT NULL,
			slot_utc datetime NOT NULL,
			appointment_id bigint(20) unsigned NOT NULL,
			PRIMARY KEY  (provider_id,slot_utc),
			KEY appointment_id (appointment_id)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['crm_queue']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			connector varchar(32) NOT NULL,
			event varchar(48) NOT NULL,
			object_type varchar(32) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			payload_sealed longtext NOT NULL,
			attempts smallint(5) unsigned NOT NULL DEFAULT 0,
			next_attempt_at datetime NOT NULL,
			status varchar(16) NOT NULL DEFAULT 'pending',
			last_code smallint(5) unsigned NOT NULL DEFAULT 0,
			last_error varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			sent_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status_next (status,next_attempt_at),
			KEY object (object_type,object_id)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['events']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_type varchar(32) NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(48) NOT NULL,
			detail_sealed text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY object (object_type,object_id),
			KEY created_at (created_at)
			) $charset;"
		);
	}

	public static function roles(): void {
		$caps = array( 'read' => true );
		foreach ( self::STAFF_CAPS as $cap ) {
			$caps[ $cap ] = true;
		}
		remove_role( 'fd_staff' );
		add_role( 'fd_staff', __( 'Careframe Staff', 'careframe' ), $caps );

		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::CAPS as $cap ) {
				$admin->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove everything this plugin stored. Called from uninstall.php when the owner opted in.
	 */
	public static function destroy(): void {
		global $wpdb;
		foreach ( array( 'submissions', 'files', 'appointments', 'slot_locks', 'crm_queue', 'events' ) as $name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $name ) );
		}
		foreach ( array( 'fdk_settings', 'fdk_terminology', 'fdk_routes', 'fdk_db_version', 'fdk_setup_done', 'fdk_key', 'fdk_preset', 'fdk_design' ) as $option ) {
			delete_option( $option );
		}
		remove_role( 'fd_staff' );
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( self::CAPS as $cap ) {
				$admin->remove_cap( $cap );
			}
		}
		Forms\Uploads::destroy_all();
	}
}
