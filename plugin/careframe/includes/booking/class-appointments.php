<?php
/**
 * Appointments: storage, availability and the double-booking guard.
 *
 * Contact details and the client's note live only inside `client_sealed`. The guard is the primary
 * key of fdk_slot_locks: an appointment takes one row per 5-minute unit it covers, written in a
 * single INSERT, so two people can never hold the same unit for the same provider.
 *
 * @package Careframe
 */

namespace Careframe\Booking;

use Careframe\Audit;
use Careframe\Crypto;
use Careframe\Directory\Post_Types;
use Careframe\Installer;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Appointments {

	const STATUSES      = array( 'pending', 'confirmed', 'cancelled', 'completed', 'no_show' );
	const TOKEN_PURPOSE = 'appointment-token';

	public static function status_label( string $status ): string {
		$labels = array(
			'pending'   => __( 'Awaiting confirmation', 'careframe' ),
			'confirmed' => __( 'Confirmed', 'careframe' ),
			'cancelled' => __( 'Cancelled', 'careframe' ),
			'completed' => __( 'Completed', 'careframe' ),
			'no_show'   => __( 'Did not attend', 'careframe' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/* ---------------------------------------------------------------------
	 * Who and what can be booked
	 * ------------------------------------------------------------------- */

	/**
	 * A provider takes bookings here only when published and set to internal booking.
	 */
	public static function is_bookable_provider( int $provider_id ): bool {
		$post = get_post( $provider_id );
		if ( ! $post || Post_Types::PROVIDER !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}
		return 'internal' === get_post_meta( $provider_id, '_fd_booking_mode', true );
	}

	public static function is_bookable_service( int $service_id ): bool {
		$post = get_post( $service_id );
		if ( ! $post || Post_Types::SERVICE !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}
		$meta = Post_Types::service_meta( $service_id );
		return (bool) $meta['bookable'];
	}

	/**
	 * A provider with no services ticked offers every bookable service.
	 */
	public static function offers( int $provider_id, int $service_id ): bool {
		if ( $service_id <= 0 ) {
			return true;
		}
		$meta = Post_Types::provider_meta( $provider_id );
		return ! $meta['services'] || in_array( $service_id, $meta['services'], true );
	}

	/**
	 * Providers that take bookings here, in directory order.
	 *
	 * @return int[]
	 */
	public static function providers( int $service_id = 0 ): array {
		$ids = get_posts(
			array(
				'post_type'      => Post_Types::PROVIDER,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'  => true,
				'meta_key'       => '_fd_booking_mode', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 'internal', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			if ( self::offers( (int) $id, $service_id ) ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Bookable services, limited to one provider's when given.
	 *
	 * @return int[]
	 */
	public static function services( int $provider_id = 0 ): array {
		$ids = get_posts(
			array(
				'post_type'      => Post_Types::SERVICE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'  => true,
			)
		);
		$providers = $provider_id ? array( $provider_id ) : self::providers();
		$out       = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! self::is_bookable_service( $id ) ) {
				continue;
			}
			foreach ( $providers as $provider ) {
				if ( self::offers( $provider, $id ) ) {
					$out[] = $id;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Length of an appointment. Without a service, one booking step and no buffer.
	 *
	 * @return array{duration:int,buffer:int}
	 */
	public static function shape( int $service_id ): array {
		if ( $service_id > 0 ) {
			$meta = Post_Types::service_meta( $service_id );
			return array(
				'duration' => (int) $meta['duration'],
				'buffer'   => (int) $meta['buffer'],
			);
		}
		return array(
			'duration' => max( 5, (int) Settings::get( 'booking_step', 30 ) ),
			'buffer'   => 0,
		);
	}

	/* ---------------------------------------------------------------------
	 * Availability
	 * ------------------------------------------------------------------- */

	private static function now(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Busy intervals of a provider, read from the lock table.
	 *
	 * @return array<int,array{0:int,1:int}>
	 */
	public static function busy( int $provider_id, string $from_utc, string $to_utc ): array {
		global $wpdb;
		$table = Installer::table( 'slot_locks' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$units = $wpdb->get_col( $wpdb->prepare( "SELECT slot_utc FROM $table WHERE provider_id = %d AND slot_utc >= %s AND slot_utc < %s ORDER BY slot_utc ASC", $provider_id, $from_utc, $to_utc ) );
		return Slots::merge_units( (array) $units );
	}

	/**
	 * Open start times of one provider for one service.
	 *
	 * @return array<int,array{date:string,slots:string[]}>
	 */
	public static function slots( int $provider_id, int $service_id, string $from = '', int $days = 7, ?\DateTimeImmutable $now = null ): array {
		$now   = $now ? $now : self::now();
		$tz    = wp_timezone();
		$meta  = Post_Types::provider_meta( $provider_id );
		$shape = self::shape( $service_id );
		$days  = min( 62, max( 1, $days ) );

		$today = $now->setTimezone( $tz )->format( 'Y-m-d' );
		$from  = Slots::is_date( $from ) && $from > $today ? $from : $today;

		// One day of margin on each side covers any timezone offset.
		$busy = self::busy(
			$provider_id,
			Slots::add_days( $from, -1 ) . ' 00:00:00',
			Slots::add_days( $from, $days + 2 ) . ' 00:00:00'
		);

		return Slots::generate(
			$meta['weekly_hours'],
			$meta['time_off'],
			$busy,
			$tz,
			$now,
			array(
				'duration'         => $shape['duration'],
				'buffer'           => $shape['buffer'],
				'step'             => (int) Settings::get( 'booking_step', 30 ),
				'min_notice_hours' => (float) Settings::get( 'booking_min_notice_hours', 12 ),
				'max_days'         => (int) Settings::get( 'booking_max_days', 60 ),
				'from'             => $from,
				'days'             => $days,
			)
		);
	}

	/**
	 * Open start times across one provider or, with provider 0, every provider offering the service.
	 * When several providers share a start time, the first in directory order is named.
	 *
	 * @return array<int,array{date:string,slots:array<int,array{start:string,provider:int}>}>
	 */
	public static function availability( int $provider_id, int $service_id, string $from = '', int $days = 7 ): array {
		$providers = $provider_id ? array( $provider_id ) : self::providers( $service_id );
		$now       = self::now();
		$merged    = array();
		$order     = array();

		foreach ( $providers as $id ) {
			if ( ! self::is_bookable_provider( $id ) || ! self::offers( $id, $service_id ) ) {
				continue;
			}
			foreach ( self::slots( $id, $service_id, $from, $days, $now ) as $day ) {
				if ( ! isset( $merged[ $day['date'] ] ) ) {
					$merged[ $day['date'] ] = array();
					$order[]                = $day['date'];
				}
				foreach ( $day['slots'] as $start ) {
					if ( ! isset( $merged[ $day['date'] ][ $start ] ) ) {
						$merged[ $day['date'] ][ $start ] = $id;
					}
				}
			}
		}

		$out = array();
		foreach ( $order as $date ) {
			ksort( $merged[ $date ] );
			$slots = array();
			foreach ( $merged[ $date ] as $start => $id ) {
				$slots[] = array(
					'start'    => $start,
					'provider' => $id,
				);
			}
			$out[] = array(
				'date'  => $date,
				'slots' => $slots,
			);
		}
		return $out;
	}

	/**
	 * Whether a start time is open right now for this provider and service.
	 */
	public static function is_offered( int $provider_id, int $service_id, string $start_utc ): bool {
		$ts = Slots::timestamp( $start_utc );
		if ( null === $ts ) {
			return false;
		}
		$date = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		foreach ( self::slots( $provider_id, $service_id, $date, 1 ) as $day ) {
			if ( in_array( $start_utc, $day['slots'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---------------------------------------------------------------------
	 * Booking and cancelling
	 * ------------------------------------------------------------------- */

	/**
	 * Book an appointment.
	 *
	 * @param array $args provider (0 = any available), service, start (UTC), name, email, phone, note, tz.
	 * @return array{id:int,token:string,provider_id:int,status:string}|\WP_Error
	 */
	public static function book( array $args ) {
		global $wpdb;

		$service_id = (int) ( $args['service'] ?? 0 );
		$provider   = (int) ( $args['provider'] ?? 0 );
		$start      = Slots::normalise_start( $args['start'] ?? '' );

		if ( null === $start ) {
			return new \WP_Error( 'fd_invalid_start', __( 'Please choose a time.', 'careframe' ), array( 'status' => 400 ) );
		}
		if ( $service_id && ! self::is_bookable_service( $service_id ) ) {
			return new \WP_Error( 'fd_invalid_service', __( 'This service cannot be booked online.', 'careframe' ), array( 'status' => 400 ) );
		}

		$candidates = array();
		foreach ( $provider ? array( $provider ) : self::providers( $service_id ) as $id ) {
			if ( self::is_bookable_provider( $id ) && self::offers( $id, $service_id ) ) {
				$candidates[] = $id;
			}
		}
		if ( ! $candidates ) {
			return new \WP_Error( 'fd_invalid_provider', __( 'Online booking is not available for this choice.', 'careframe' ), array( 'status' => 400 ) );
		}

		$shape    = self::shape( $service_id );
		$start_ts = (int) Slots::timestamp( $start );
		$end      = gmdate( Slots::FORMAT, $start_ts + $shape['duration'] * 60 );
		$email    = strtolower( trim( (string) ( $args['email'] ?? '' ) ) );
		$status   = Settings::get( 'booking_auto_confirm', 1 ) ? 'confirmed' : 'pending';
		$token    = Crypto::token();
		$now      = careframe_now();
		$table    = Installer::table( 'appointments' );

		$row = array(
			'service_id'    => $service_id,
			'start_utc'     => $start,
			'end_utc'       => $end,
			'status'        => $status,
			// The manage token is kept (encrypted) so reminder e-mails can carry the manage link.
			'client_sealed' => Crypto::seal_json(
				array(
					'name'         => (string) ( $args['name'] ?? '' ),
					'email'        => $email,
					'phone'        => (string) ( $args['phone'] ?? '' ),
					'note'         => (string) ( $args['note'] ?? '' ),
					'manage_token' => $token,
				)
			),
			'email_hash'    => '' === $email ? '' : Crypto::hmac( $email, 'email' ),
			'client_tz'     => (string) ( $args['tz'] ?? '' ),
			'token_hash'    => Crypto::hmac( $token, self::TOKEN_PURPOSE ),
			'created_at'    => $now,
			'updated_at'    => $now,
		);

		// Booked inside the reminder window: the confirmation is the reminder.
		$reminder_hours = (float) Settings::get( 'booking_reminder_hours', 24 );
		if ( $reminder_hours > 0 && $start_ts - time() <= $reminder_hours * HOUR_IN_SECONDS ) {
			$row['reminder_sent_at'] = $now;
		}

		foreach ( $candidates as $provider_id ) {
			if ( ! self::is_offered( $provider_id, $service_id, $start ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$inserted = $wpdb->insert( $table, array_merge( array( 'provider_id' => $provider_id ), $row ) );
			if ( ! $inserted ) {
				return new \WP_Error( 'fd_storage', __( 'The appointment could not be saved. Please try again.', 'careframe' ), array( 'status' => 500 ) );
			}
			$id = (int) $wpdb->insert_id;

			if ( self::lock( $provider_id, $id, $start, $shape['duration'] + $shape['buffer'] ) ) {
				return array(
					'id'          => $id,
					'token'       => $token,
					'provider_id' => $provider_id,
					'status'      => $status,
				);
			}

			// Someone else took one of the units between the check and the write.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		}

		return new \WP_Error( 'fd_slot_taken', __( 'That time was just taken. Please choose another.', 'careframe' ), array( 'status' => 409 ) );
	}

	/**
	 * Take every unit the appointment covers in one INSERT. If any unit is already held, the
	 * statement fails on the primary key and nothing of this appointment stays locked.
	 */
	private static function lock( int $provider_id, int $appointment_id, string $start_utc, int $minutes ): bool {
		global $wpdb;
		$units = Slots::lock_units( $start_utc, $minutes );
		if ( ! $units ) {
			return false;
		}
		$table        = Installer::table( 'slot_locks' );
		$placeholders = implode( ',', array_fill( 0, count( $units ), '(%d,%s,%d)' ) );
		$values       = array();
		foreach ( $units as $unit ) {
			$values[] = $provider_id;
			$values[] = $unit;
			$values[] = $appointment_id;
		}

		$suppressed = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO $table (provider_id, slot_utc, appointment_id) VALUES $placeholders", $values ) );
		$wpdb->suppress_errors( $suppressed );

		// Count what was written instead of trusting the driver's affected-rows figure: a storage
		// engine without statement-level atomicity may have kept the rows before the conflict.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE appointment_id = %d", $appointment_id ) );

		if ( false === $result || count( $units ) !== $held ) {
			self::unlock( $appointment_id );
			return false;
		}
		return true;
	}

	private static function unlock( int $appointment_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Installer::table( 'slot_locks' ), array( 'appointment_id' => $appointment_id ), array( '%d' ) );
	}

	/**
	 * Cancel an appointment and free its time.
	 *
	 * @param string $by "client" or "staff". A client cannot cancel an appointment that already started.
	 * @return true|\WP_Error
	 */
	public static function cancel( int $id, string $by = 'client' ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'fd_not_found', __( 'Appointment not found.', 'careframe' ), array( 'status' => 404 ) );
		}
		if ( 'cancelled' === $row['status'] ) {
			return new \WP_Error( 'fd_already_cancelled', __( 'This appointment is already cancelled.', 'careframe' ), array( 'status' => 409 ) );
		}
		if ( in_array( $row['status'], array( 'completed', 'no_show' ), true ) ) {
			return new \WP_Error( 'fd_closed', __( 'This appointment can no longer be cancelled.', 'careframe' ), array( 'status' => 409 ) );
		}
		if ( 'staff' !== $by && (int) Slots::timestamp( $row['start_utc'] ) <= time() ) {
			return new \WP_Error( 'fd_started', __( 'This appointment has already started and can no longer be cancelled online.', 'careframe' ), array( 'status' => 409 ) );
		}
		self::update( $id, array( 'status' => 'cancelled' ) );
		self::unlock( $id );
		return true;
	}

	/**
	 * Staff status changes other than cancelling.
	 *
	 * @return true|\WP_Error
	 */
	public static function set_status( int $id, string $status ) {
		$row = self::get( $id );
		if ( ! $row ) {
			return new \WP_Error( 'fd_not_found', __( 'Appointment not found.', 'careframe' ), array( 'status' => 404 ) );
		}
		$allowed = array(
			'pending'   => array( 'confirmed', 'completed', 'no_show' ),
			'confirmed' => array( 'completed', 'no_show' ),
			'completed' => array( 'no_show' ),
			'no_show'   => array( 'completed' ),
			'cancelled' => array(),
		);
		if ( ! in_array( $status, $allowed[ $row['status'] ] ?? array(), true ) ) {
			return new \WP_Error( 'fd_invalid_status', __( 'That change is not possible for this appointment.', 'careframe' ), array( 'status' => 409 ) );
		}
		self::update( $id, array( 'status' => $status ) );
		return true;
	}

	private static function update( int $id, array $values ): void {
		global $wpdb;
		$values['updated_at'] = careframe_now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Installer::table( 'appointments' ), $values, array( 'id' => $id ) );
	}

	public static function mark_reminded( int $id ): void {
		self::update( $id, array( 'reminder_sent_at' => careframe_now() ) );
	}

	/* ---------------------------------------------------------------------
	 * Reading
	 * ------------------------------------------------------------------- */

	/**
	 * One appointment. Contact details are decrypted only when asked for: callers must have checked
	 * the capability (or the manage token) first.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id, bool $with_client = false ): ?array {
		global $wpdb;
		$table = Installer::table( 'appointments' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		return self::hydrate( $row, $with_client );
	}

	private static function hydrate( array $row, bool $with_client ): array {
		$row['id']          = (int) $row['id'];
		$row['provider_id'] = (int) $row['provider_id'];
		$row['service_id']  = (int) $row['service_id'];
		if ( $with_client ) {
			$sealed              = (array) Crypto::open_json( $row['client_sealed'], array() );
			$row['manage_token'] = (string) ( $sealed['manage_token'] ?? '' );
			$row['client']       = array(
				'name'  => (string) ( $sealed['name'] ?? '' ),
				'email' => (string) ( $sealed['email'] ?? '' ),
				'phone' => (string) ( $sealed['phone'] ?? '' ),
				'note'  => (string) ( $sealed['note'] ?? '' ),
			);
		}
		unset( $row['client_sealed'], $row['token_hash'] );
		return $row;
	}

	/**
	 * Constant-time check of a manage-link token.
	 */
	public static function verify_token( int $id, string $token ): bool {
		global $wpdb;
		if ( $id <= 0 || '' === $token || strlen( $token ) > 128 ) {
			return false;
		}
		$table = Installer::table( 'appointments' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$hash = $wpdb->get_var( $wpdb->prepare( "SELECT token_hash FROM $table WHERE id = %d", $id ) );
		return is_string( $hash ) && '' !== $hash && hash_equals( $hash, Crypto::hmac( $token, self::TOKEN_PURPOSE ) );
	}

	/**
	 * Appointments for the staff list.
	 *
	 * @param array $args tab (upcoming|past|cancelled), page, per_page, with_client.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table    = Installer::table( 'appointments' );
		$tab      = $args['tab'] ?? 'upcoming';
		$per_page = min( 200, max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page;
		$now      = careframe_now();

		if ( 'cancelled' === $tab ) {
			$where  = 'status = %s';
			$params = array( 'cancelled' );
			$order  = 'start_utc DESC';
		} elseif ( 'past' === $tab ) {
			$where  = 'status <> %s AND start_utc < %s';
			$params = array( 'cancelled', $now );
			$order  = 'start_utc DESC';
		} else {
			$where  = 'status IN (%s, %s) AND start_utc >= %s';
			$params = array( 'pending', 'confirmed', $now );
			$order  = 'start_utc ASC';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE $where", $params ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE $where ORDER BY $order LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A );

		$with_client = ! empty( $args['with_client'] );
		$out         = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::hydrate( $row, $with_client );
		}
		return array(
			'rows'  => $out,
			'total' => $total,
		);
	}

	/**
	 * Counts for the dashboard and the list tabs.
	 *
	 * @return array{upcoming:int,pending:int}
	 */
	public static function counts(): array {
		global $wpdb;
		$table = Installer::table( 'appointments' );
		$now   = careframe_now();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$upcoming = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE status IN (%s, %s) AND start_utc >= %s", 'pending', 'confirmed', $now ) );
		$pending  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE status = %s AND start_utc >= %s", 'pending', $now ) );
		// phpcs:enable
		return array(
			'upcoming' => $upcoming,
			'pending'  => $pending,
		);
	}

	/**
	 * Confirmed appointments starting within the reminder window that were not reminded yet.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function due_reminders( float $hours ): array {
		global $wpdb;
		if ( $hours <= 0 ) {
			return array();
		}
		$table = Installer::table( 'appointments' );
		$now   = careframe_now();
		$until = gmdate( Slots::FORMAT, time() + (int) round( $hours * HOUR_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE status = %s AND reminder_sent_at IS NULL AND start_utc > %s AND start_utc <= %s ORDER BY start_utc ASC LIMIT 50", 'confirmed', $now, $until ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::hydrate( $row, true );
		}
		return $out;
	}

	/**
	 * Every appointment booked with an e-mail address (privacy export and erasure).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function by_email( string $email ): array {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( '' === $email ) {
			return array();
		}
		$table = Installer::table( 'appointments' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE email_hash = %s ORDER BY start_utc ASC", Crypto::hmac( $email, 'email' ) ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = self::hydrate( $row, true );
		}
		return $out;
	}

	/**
	 * Remove an appointment, its locks and its audit trail.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		self::unlock( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Installer::table( 'appointments' ), array( 'id' => $id ), array( '%d' ) );
		Audit::delete_for_object( 'appointment', $id );
	}
}
