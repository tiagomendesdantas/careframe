<?php
/**
 * CRM delivery queue.
 *
 * A module hands over a payload with enqueue(); one row per enabled connector is stored with the
 * envelope encrypted, and delivery happens in the background so the visitor never waits on a
 * third party. Failed deliveries are retried on a fixed schedule.
 *
 * Row statuses: pending (waiting or between retries), sending (claimed by a run), sent, skipped
 * (the connector had nothing to send), failed (rejected, will not be retried), dead (gave up after
 * the last retry).
 *
 * @package Careframe
 */

namespace Careframe\Crm;

use Careframe\Audit;
use Careframe\Crypto;
use Careframe\Installer;

defined( 'ABSPATH' ) || exit;

class Dispatcher {

	/** Seconds to wait after the 1st, 2nd, … failed attempt. One more failure after the last entry ends the delivery. */
	const BACKOFF = array( 60, 300, 1800, 7200, 43200 );

	/** Seconds a claimed row stays reserved before another run may pick it up again. */
	const LEASE = 600;

	/** Seconds one run may spend delivering before it leaves the rest to the next run. */
	const TIME_BUDGET = 20;

	/** @var bool */
	private static $kicked = false;

	public static function init(): void {
		add_action( 'fdk_crm_tick', array( __CLASS__, 'run' ) );
		add_action( 'fdk_crm_kick', array( __CLASS__, 'run' ) );
		add_action( 'fdk_hourly', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Cron entry point.
	 */
	public static function run(): void {
		self::process();
	}

	/**
	 * Available connectors keyed by id.
	 *
	 * @return array<string,Connector>
	 */
	public static function connectors(): array {
		$connectors = array(
			'webhook' => new Webhook(),
			'hubspot' => new Hubspot(),
		);
		/**
		 * Add or replace connectors. Each value must implement Careframe\Crm\Connector.
		 */
		$connectors = (array) apply_filters( 'careframe_crm_connectors', $connectors );
		return array_filter(
			$connectors,
			static function ( $connector ) {
				return $connector instanceof Connector;
			}
		);
	}

	public static function connector( string $id ): ?Connector {
		$connectors = self::connectors();
		return $connectors[ $id ] ?? null;
	}

	/**
	 * Queue an event for every enabled connector.
	 *
	 * @param string $event       submission.created, appointment.booked or appointment.cancelled.
	 * @param string $object_type submission or appointment.
	 * @param int    $object_id   Row id of the object.
	 * @param array  $payload     contact, fields, context and optional hubspot map (see SPEC.md).
	 */
	public static function enqueue( string $event, string $object_type, int $object_id, array $payload ): void {
		$queued = 0;
		foreach ( self::connectors() as $id => $connector ) {
			if ( ! $connector->is_enabled() ) {
				continue;
			}
			$envelope = self::envelope( (string) $id, $event, $object_type, $object_id, $payload );
			if ( self::insert( (string) $id, $event, $object_type, $object_id, Crypto::seal_json( $envelope ), 'pending' ) ) {
				++$queued;
			}
		}
		if ( $queued ) {
			self::kick();
		}
	}

	/**
	 * Wrap a payload. Each connector's copy holds only what that connector can send.
	 */
	public static function envelope( string $connector, string $event, string $object_type, int $object_id, array $payload ): array {
		$contact  = isset( $payload['contact'] ) && is_array( $payload['contact'] ) ? $payload['contact'] : array();
		$envelope = array(
			'id'          => wp_generate_uuid4(),
			'event'       => $event,
			'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'site'        => home_url( '/' ),
			'object'      => array(
				'type' => $object_type,
				'id'   => $object_id,
			),
			'contact'     => array(
				'email' => isset( $contact['email'] ) ? (string) $contact['email'] : '',
				'name'  => isset( $contact['name'] ) ? (string) $contact['name'] : '',
				'phone' => isset( $contact['phone'] ) ? (string) $contact['phone'] : '',
			),
			'fields'      => isset( $payload['fields'] ) && is_array( $payload['fields'] ) ? $payload['fields'] : array(),
			'context'     => isset( $payload['context'] ) && is_array( $payload['context'] ) ? $payload['context'] : array(),
		);

		if ( 'hubspot' === $connector ) {
			// HubSpot receives the contact and the explicit property map only.
			$envelope['fields']  = array();
			$envelope['hubspot'] = isset( $payload['hubspot'] ) && is_array( $payload['hubspot'] ) ? $payload['hubspot'] : array();
		}

		return $envelope;
	}

	private static function insert( string $connector, string $event, string $object_type, int $object_id, string $payload_sealed, string $status, array $extra = array() ): int {
		global $wpdb;
		$now = self::now();
		$row = array_merge(
			array(
				'connector'       => $connector,
				'event'           => $event,
				'object_type'     => $object_type,
				'object_id'       => $object_id,
				'payload_sealed'  => $payload_sealed,
				'attempts'        => 0,
				'next_attempt_at' => $now,
				'status'          => $status,
				'last_code'       => 0,
				'last_error'      => '',
				'created_at'      => $now,
			),
			$extra
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert( Installer::table( 'crm_queue' ), $row );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Get the queue moving soon after this request, without making the visitor wait.
	 */
	private static function kick(): void {
		// A separate hook: WordPress refuses a single event that duplicates the recurring tick.
		if ( ! wp_next_scheduled( 'fdk_crm_kick' ) ) {
			wp_schedule_single_event( time(), 'fdk_crm_kick' );
		}
		if ( self::$kicked ) {
			return;
		}
		self::$kicked = true;
		add_action( 'shutdown', array( __CLASS__, 'after_response' ) );
	}

	public static function after_response(): void {
		/**
		 * Return true to deliver at the end of the request that queued the event, instead of
		 * waiting for WP-Cron. Useful on hosts where WP-Cron cannot call the site itself.
		 */
		if ( apply_filters( 'careframe_crm_deliver_inline', false ) ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			}
			self::process();
			return;
		}
		if ( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * Deliver rows that are due.
	 *
	 * @param int $limit Most rows to attempt in this run.
	 * @return int Rows attempted.
	 */
	public static function process( int $limit = 20 ): int {
		global $wpdb;
		$table   = Installer::table( 'crm_queue' );
		$now     = self::now();
		$started = time();

		// A run that died mid-delivery leaves rows in "sending"; hand them back once the lease is over.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'pending' WHERE status = 'sending' AND next_attempt_at <= %s", $now ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE status = 'pending' AND next_attempt_at <= %s ORDER BY next_attempt_at ASC, id ASC LIMIT %d", $now, max( 1, $limit ) ) );

		$attempted = 0;
		foreach ( $ids as $id ) {
			if ( time() - $started >= self::TIME_BUDGET ) {
				break;
			}
			if ( null !== self::attempt( (int) $id ) ) {
				++$attempted;
			}
		}
		return $attempted;
	}

	/**
	 * Claim one pending row and try to deliver it.
	 *
	 * @return array|null The connector result, or null when another run already holds the row.
	 */
	public static function attempt( int $id ): ?array {
		global $wpdb;
		$table = Installer::table( 'crm_queue' );
		$lease = gmdate( 'Y-m-d H:i:s', time() + self::LEASE );

		// The claim: only one run can move a row out of "pending", so overlapping runs cannot send twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'sending', attempts = attempts + 1, next_attempt_at = %s WHERE id = %d AND status = 'pending'", $lease, $id ) );
		if ( 1 !== (int) $claimed ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}

		$connector = self::connector( (string) $row['connector'] );
		$envelope  = Crypto::open_json( $row['payload_sealed'], null );

		if ( ! $connector ) {
			$result = self::failure( __( 'This connector is no longer installed.', 'careframe' ) );
		} elseif ( ! $connector->is_enabled() ) {
			$result = self::failure( __( 'The connector was switched off before this could be sent.', 'careframe' ) );
		} elseif ( ! is_array( $envelope ) || ! $envelope ) {
			$result = self::failure( __( 'The stored event could not be decrypted. Was the encryption key changed?', 'careframe' ) );
		} else {
			try {
				$result = self::normalise( $connector->deliver( $envelope ) );
			} catch ( \Throwable $e ) {
				// The exception message is not stored: it may quote what was being sent.
				$result = self::failure( sprintf( 'Connector error (%s).', get_class( $e ) ) );
			}
		}

		self::finish( $row, $result );
		return $result;
	}

	private static function failure( string $error, bool $retry = false, int $code = 0 ): array {
		return array(
			'ok'    => false,
			'code'  => $code,
			'error' => $error,
			'retry' => $retry,
		);
	}

	private static function normalise( $result ): array {
		$result = is_array( $result ) ? $result : array();
		return array(
			'ok'      => ! empty( $result['ok'] ),
			'code'    => isset( $result['code'] ) ? max( 0, min( 999, (int) $result['code'] ) ) : 0,
			'error'   => isset( $result['error'] ) ? mb_substr( (string) $result['error'], 0, 250 ) : '',
			'retry'   => ! empty( $result['retry'] ),
			'skipped' => ! empty( $result['skipped'] ),
		);
	}

	/**
	 * Record the outcome of an attempt on a claimed row.
	 */
	private static function finish( array $row, array $result ): void {
		global $wpdb;
		$attempts = (int) $row['attempts'];
		$now      = self::now();
		$update   = array(
			'last_code'  => (int) $result['code'],
			'last_error' => (string) $result['error'],
		);
		$final    = '';

		if ( $result['ok'] && ! empty( $result['skipped'] ) ) {
			$update['status']          = 'skipped';
			$update['payload_sealed']  = '';
			$update['next_attempt_at'] = $now;
		} elseif ( $result['ok'] ) {
			$update['status']          = 'sent';
			$update['sent_at']         = $now;
			$update['last_error']      = '';
			$update['next_attempt_at'] = $now;
			// Delivered: the copy held for retries is no longer needed.
			$update['payload_sealed'] = '';
			$final                    = 'crm_sent';
		} elseif ( $result['retry'] && $attempts <= count( self::BACKOFF ) ) {
			$update['status']          = 'pending';
			$update['next_attempt_at'] = gmdate( 'Y-m-d H:i:s', time() + self::BACKOFF[ max( 1, $attempts ) - 1 ] );
		} else {
			$update['status']          = $result['retry'] ? 'dead' : 'failed';
			$update['next_attempt_at'] = $now;
			$final                     = 'crm_failed';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Installer::table( 'crm_queue' ), $update, array( 'id' => (int) $row['id'] ) );

		if ( $final && 'test' !== $row['object_type'] ) {
			Audit::log( (string) $row['object_type'], (int) $row['object_id'], $final, trim( $row['connector'] . ' ' . ( $result['code'] ? $result['code'] : '' ) ) );
		}
	}

	/**
	 * Put a failed or dead delivery back in the queue.
	 */
	public static function resend( int $id ): bool {
		global $wpdb;
		$table = Installer::table( 'crm_queue' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, payload_sealed FROM $table WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row || ! in_array( $row['status'], array( 'failed', 'dead' ), true ) || '' === (string) $row['payload_sealed'] ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$moved = $wpdb->query( $wpdb->prepare( "UPDATE $table SET status = 'pending', attempts = 0, next_attempt_at = %s, last_code = 0, last_error = '' WHERE id = %d AND status = %s", self::now(), $id, $row['status'] ) );
		if ( 1 !== (int) $moved ) {
			return false;
		}
		self::kick();
		return true;
	}

	/**
	 * Whether a row can be resent: it ended in failure and its payload is still held.
	 */
	public static function can_resend( array $row ): bool {
		return in_array( $row['status'], array( 'failed', 'dead' ), true ) && ! empty( $row['has_payload'] );
	}

	/**
	 * Latest deliveries for the log, newest first. Payloads are not returned.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( int $limit = 50 ): array {
		global $wpdb;
		$table = Installer::table( 'crm_queue' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, connector, event, object_type, object_id, attempts, next_attempt_at, status, last_code, last_error, created_at, sent_at, CASE WHEN payload_sealed = '' THEN 0 ELSE 1 END AS has_payload FROM $table ORDER BY id DESC LIMIT %d", max( 1, $limit ) ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rows waiting to be sent, for the dashboard.
	 */
	public static function pending_count(): int {
		global $wpdb;
		$table = Installer::table( 'crm_queue' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE status IN ('pending','sending')" );
	}

	/**
	 * Send a test event to one connector now and record it in the log.
	 *
	 * The test contact is the signed-in user, named "Careframe Test", so nothing invented reaches
	 * the CRM and the owner can recognise and delete it.
	 *
	 * @return array{ok:bool,code:int,error:string,retry:bool,skipped:bool}
	 */
	public static function send_test( string $connector ): array {
		$target = self::connector( $connector );
		if ( ! $target ) {
			return self::normalise( self::failure( __( 'Unknown connector.', 'careframe' ) ) );
		}

		$user    = wp_get_current_user();
		$payload = array(
			'contact' => array(
				'email' => $user && $user->exists() ? (string) $user->user_email : (string) get_option( 'admin_email' ),
				'name'  => 'Careframe Test',
				'phone' => '',
			),
			'fields'  => array( 'message' => 'This is a test event from Careframe.' ),
			'context' => array( 'test' => true ),
		);

		try {
			$result = self::normalise( $target->deliver( self::envelope( $connector, 'test.ping', 'test', 0, $payload ) ) );
		} catch ( \Throwable $e ) {
			$result = self::normalise( self::failure( sprintf( 'Connector error (%s).', get_class( $e ) ) ) );
		}

		$status = $result['ok'] ? ( $result['skipped'] ? 'skipped' : 'sent' ) : 'failed';
		self::insert(
			$connector,
			'test.ping',
			'test',
			0,
			'',
			$status,
			array(
				'attempts'   => 1,
				'last_code'  => $result['code'],
				'last_error' => $result['ok'] && ! $result['skipped'] ? '' : $result['error'],
				'sent_at'    => 'sent' === $status ? self::now() : null,
			)
		);
		return $result;
	}

	/**
	 * Drop everything queued or logged for one object (used when a submission or appointment is erased).
	 */
	public static function forget( string $object_type, int $object_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			Installer::table( 'crm_queue' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Hourly housekeeping: stop holding payloads of deliveries nobody resent, and trim the log.
	 */
	public static function cleanup(): void {
		global $wpdb;
		$table        = Installer::table( 'crm_queue' );
		$payload_days = max( 1, (int) apply_filters( 'careframe_crm_failed_payload_days', 30 ) );
		$log_days     = max( $payload_days, (int) apply_filters( 'careframe_crm_log_days', 90 ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET payload_sealed = '' WHERE status IN ('failed','dead') AND payload_sealed <> '' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $payload_days * DAY_IN_SECONDS ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE status IN ('sent','skipped','failed','dead') AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $log_days * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Staff-facing name of a status.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'pending' => __( 'Waiting', 'careframe' ),
			'sending' => __( 'Sending', 'careframe' ),
			'sent'    => __( 'Sent', 'careframe' ),
			'skipped' => __( 'Skipped', 'careframe' ),
			'failed'  => __( 'Rejected', 'careframe' ),
			'dead'    => __( 'Gave up', 'careframe' ),
		);
		return $labels[ $status ] ?? $status;
	}

	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
