<?php
/**
 * Stored submissions. Sensitive answers are sealed before they reach the database and are only
 * opened here, for a caller that already passed a capability check.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

use Careframe\Audit;
use Careframe\Crypto;
use Careframe\Installer;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Submissions {

	/**
	 * Store a submission.
	 *
	 * @param int    $form_id Form post ID.
	 * @param string $form_key Form key at the time of submission.
	 * @param array  $entries  From Schema::entries(): [ 'public' => [], 'sealed' => [] ].
	 * @param array  $meta     email, consent_text, retention_days, status.
	 * @return int Submission ID, 0 on failure.
	 */
	public static function create( int $form_id, string $form_key, array $entries, array $meta = array() ): int {
		global $wpdb;
		$now       = careframe_now();
		$retention = isset( $meta['retention_days'] ) && (int) $meta['retention_days'] > 0 ? (int) $meta['retention_days'] : (int) Settings::get( 'retention_days', 0 );
		$email     = isset( $meta['email'] ) ? strtolower( trim( (string) $meta['email'] ) ) : '';
		$consent   = isset( $meta['consent_text'] ) ? trim( (string) $meta['consent_text'] ) : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			Installer::table( 'submissions' ),
			array(
				'form_id'      => $form_id,
				'form_key'     => $form_key,
				'status'       => isset( $meta['status'] ) ? (string) $meta['status'] : 'new',
				'assigned_to'  => 0,
				'data_public'  => (string) wp_json_encode( $entries['public'] ),
				'data_sealed'  => $entries['sealed'] ? Crypto::seal_json( $entries['sealed'] ) : '',
				'email_hash'   => '' !== $email ? Crypto::hmac( $email, 'email' ) : '',
				'ip_hash'      => \Careframe\Rate_Limiter::client_hash(),
				'consent_at'   => '' !== $consent ? $now : null,
				'consent_hash' => '' !== $consent ? hash( 'sha256', $consent ) : '',
				'created_at'   => $now,
				'updated_at'   => $now,
				'purge_after'  => $retention > 0 ? gmdate( 'Y-m-d H:i:s', time() + $retention * DAY_IN_SECONDS ) : null,
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One submission with every answer readable. Callers must have checked `fd_view_submissions`.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = Installer::table( 'submissions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$public = json_decode( (string) $row['data_public'], true );
		$public = is_array( $public ) ? $public : array();
		$sealed = '' !== $row['data_sealed'] ? Crypto::open_json( $row['data_sealed'], null ) : array();

		$row['unreadable'] = null === $sealed;
		$row['entries']    = array();
		foreach ( $public as $key => $entry ) {
			$row['entries'][ $key ] = array_merge( $entry, array( 'sensitive' => false ) );
		}
		foreach ( (array) $sealed as $key => $entry ) {
			$row['entries'][ $key ] = array_merge( $entry, array( 'sensitive' => true ) );
		}
		$row['public'] = $public;
		unset( $row['data_public'], $row['data_sealed'] );
		return $row;
	}

	/**
	 * List rows for the inbox. Sealed data is not touched.
	 *
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table  = Installer::table( 'submissions' );
		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $args['form_id'] ) ) {
			$where[]  = 'form_id = %d';
			$values[] = (int) $args['form_id'];
		}
		if ( isset( $args['status'] ) && '' !== $args['status'] ) {
			$where[]  = 'status = %s';
			$values[] = (string) $args['status'];
		}
		if ( ! empty( $args['assigned_to'] ) ) {
			$where[]  = 'assigned_to = %d';
			$values[] = (int) $args['assigned_to'];
		}
		if ( ! empty( $args['email'] ) ) {
			$where[]  = 'email_hash = %s';
			$values[] = Crypto::hmac( strtolower( trim( (string) $args['email'] ) ), 'email' );
		}

		$per_page = max( 1, min( 500, (int) ( $args['per_page'] ?? 25 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$clause   = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$count_sql = "SELECT COUNT(*) FROM $table WHERE $clause";
		$total     = (int) ( $values ? $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) ) : $wpdb->get_var( $count_sql ) );

		$list_sql = "SELECT id, form_id, form_key, status, assigned_to, data_public, created_at, updated_at, purge_after FROM $table WHERE $clause ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $values, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable

		foreach ( $rows as &$row ) {
			$public        = json_decode( (string) $row['data_public'], true );
			$row['public'] = is_array( $public ) ? $public : array();
			unset( $row['data_public'] );
		}
		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/**
	 * status => count, optionally for one form.
	 */
	public static function counts( int $form_id = 0 ): array {
		global $wpdb;
		$table = Installer::table( 'submissions' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $form_id
			? $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM $table WHERE form_id = %d GROUP BY status", $form_id ), ARRAY_A )
			: $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM $table GROUP BY status", ARRAY_A );
		// phpcs:enable
		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['status'] ] = (int) $row['n'];
		}
		return $out;
	}

	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row || $row['status'] === $status ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Installer::table( 'submissions' ),
			array(
				'status'     => $status,
				'updated_at' => careframe_now(),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		Audit::log( 'submission', $id, 'status', $row['status'] . ' → ' . $status );
		do_action( 'careframe_submission_status_changed', $id, $row['status'], $status );
		return true;
	}

	public static function assign( int $id, int $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Installer::table( 'submissions' ),
			array(
				'assigned_to' => $user_id,
				'updated_at'  => careframe_now(),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		$user = $user_id ? get_userdata( $user_id ) : null;
		Audit::log( 'submission', $id, 'assigned', $user ? $user->display_name : '—' );
	}

	public static function add_note( int $id, string $note ): void {
		$note = trim( $note );
		if ( '' !== $note ) {
			Audit::log( 'submission', $id, 'note', $note );
		}
	}

	/**
	 * Delete a submission, its files and its notes. The deletion itself stays in the audit trail.
	 */
	public static function delete( int $id, string $reason = 'deleted' ): void {
		global $wpdb;
		Uploads::delete_for_submission( $id );
		Audit::delete_for_object( 'submission', $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Installer::table( 'submissions' ), array( 'id' => $id ), array( '%d' ) );
		Audit::log( 'submission', $id, $reason );
	}

	/**
	 * Remove submissions whose retention period ended. Runs hourly.
	 */
	public static function purge_expired( int $limit = 200 ): int {
		global $wpdb;
		$table = Installer::table( 'submissions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE purge_after IS NOT NULL AND purge_after < %s ORDER BY id ASC LIMIT %d", careframe_now(), $limit ) );
		foreach ( $ids as $id ) {
			self::delete( (int) $id, 'purged' );
		}
		return count( $ids );
	}

	/**
	 * A short line for list views, built from non-sensitive answers only.
	 */
	public static function summary( array $public, int $max = 3 ): string {
		$parts = array();
		foreach ( $public as $entry ) {
			$value = is_array( $entry['value'] ) ? implode( ', ', $entry['value'] ) : (string) $entry['value'];
			if ( '' !== $value ) {
				$parts[] = $value;
			}
			if ( count( $parts ) >= $max ) {
				break;
			}
		}
		return implode( ' · ', $parts );
	}
}
