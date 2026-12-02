<?php
/**
 * Audit trail: who opened, changed or exported what. Staff notes live here too.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Audit {

	/**
	 * Record an event. The detail is encrypted, because notes can quote sensitive answers.
	 */
	public static function log( string $object_type, int $object_id, string $action, string $detail = '' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Installer::table( 'events' ),
			array(
				'object_type'   => $object_type,
				'object_id'     => $object_id,
				'user_id'       => get_current_user_id(),
				'action'        => $action,
				'detail_sealed' => '' === $detail ? '' : Crypto::seal( $detail ),
				'created_at'    => careframe_now(),
			),
			array( '%s', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Events for one object, newest first, with details decrypted.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_object( string $object_type, int $object_id, int $limit = 100 ): array {
		global $wpdb;
		$table = Installer::table( 'events' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE object_type = %s AND object_id = %d ORDER BY id DESC LIMIT %d", $object_type, $object_id, $limit ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['detail'] = '' === $row['detail_sealed'] ? '' : (string) Crypto::open( $row['detail_sealed'] );
			unset( $row['detail_sealed'] );
		}
		return $rows;
	}

	/**
	 * Latest events across the site, for the activity page.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function recent( int $limit = 200 ): array {
		global $wpdb;
		$table = Installer::table( 'events' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, object_type, object_id, user_id, action, created_at FROM $table ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
	}

	public static function delete_for_object( string $object_type, int $object_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			Installer::table( 'events' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Human label for an action code.
	 */
	public static function label( string $action ): string {
		$labels = array(
			'created'         => __( 'Received', 'careframe' ),
			'viewed'          => __( 'Opened', 'careframe' ),
			'status'          => __( 'Status changed', 'careframe' ),
			'assigned'        => __( 'Assigned', 'careframe' ),
			'note'            => __( 'Note', 'careframe' ),
			'file_downloaded' => __( 'File downloaded', 'careframe' ),
			'exported'        => __( 'Exported', 'careframe' ),
			'deleted'         => __( 'Deleted', 'careframe' ),
			'purged'          => __( 'Removed by retention policy', 'careframe' ),
			'booked'          => __( 'Booked', 'careframe' ),
			'cancelled'       => __( 'Cancelled', 'careframe' ),
			'reminder'        => __( 'Reminder sent', 'careframe' ),
			'crm_sent'        => __( 'Sent to CRM', 'careframe' ),
			'crm_failed'      => __( 'CRM delivery failed', 'careframe' ),
			'settings'        => __( 'Settings changed', 'careframe' ),
			'preset'          => __( 'Preset applied', 'careframe' ),
		);
		return $labels[ $action ] ?? $action;
	}
}
