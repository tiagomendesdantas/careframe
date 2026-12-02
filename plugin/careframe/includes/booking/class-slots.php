<?php
/**
 * Slot generation. Pure logic: no WordPress, no database, no clock of its own.
 *
 * Working hours are wall-clock times in the site timezone. Every slot is produced by asking
 * "what instant is 09:00 on this date in this timezone", so a 09:00 slot stays 09:00 on both
 * sides of a daylight-saving change, wall times that do not exist on a spring-forward day are
 * skipped, and a wall time that happens twice on a fall-back day is offered once.
 *
 * @package Careframe
 */

namespace Careframe\Booking;

defined( 'ABSPATH' ) || defined( 'CAREFRAME_TESTS' ) || exit;

class Slots {

	/** Lock granularity in minutes. One row in fdk_slot_locks per unit an appointment covers. */
	const UNIT = 5;

	const FORMAT = 'Y-m-d H:i:s';

	/**
	 * Bookable start times.
	 *
	 * @param array              $weekly_hours `{ mon: [ [ "09:00", "12:00" ], … ], … }` in the site timezone.
	 * @param array              $time_off     `[ { from: "Y-m-d", to: "Y-m-d" } ]`, inclusive, site-local dates.
	 * @param array              $busy         `[ [ start_utc, end_utc ], … ]` as UTC datetime strings or Unix
	 *                                         timestamps. Buffers of existing appointments are part of the interval.
	 * @param \DateTimeZone      $tz           Site timezone.
	 * @param \DateTimeImmutable $now          Current instant.
	 * @param array              $opts         duration, buffer, step (minutes); min_notice_hours; max_days;
	 *                                         from (Y-m-d, site-local, default today); days (default 7).
	 * @return array<int,array{date:string,slots:string[]}> One entry per site-local day in the range, slots as
	 *                                                      UTC `Y-m-d H:i:s`, ascending.
	 */
	public static function generate( array $weekly_hours, array $time_off, array $busy, \DateTimeZone $tz, \DateTimeImmutable $now, array $opts ): array {
		$duration = max( 1, (int) ( $opts['duration'] ?? 30 ) );
		$buffer   = max( 0, (int) ( $opts['buffer'] ?? 0 ) );
		$step     = max( self::UNIT, (int) ( $opts['step'] ?? 30 ) );
		$notice   = max( 0, (float) ( $opts['min_notice_hours'] ?? 0 ) );
		$max_days = max( 0, (int) ( $opts['max_days'] ?? 60 ) );
		$days     = min( 62, max( 1, (int) ( $opts['days'] ?? 7 ) ) );

		$today    = $now->setTimezone( $tz )->format( 'Y-m-d' );
		$from     = isset( $opts['from'] ) && self::is_date( $opts['from'] ) ? $opts['from'] : $today;
		$from     = $from < $today ? $today : $from;
		$last_day = self::add_days( $today, $max_days );
		$earliest = $now->getTimestamp() + (int) round( $notice * 3600 );

		$busy = self::normalise_busy( $busy );
		$out  = array();

		for ( $i = 0; $i < $days; $i++ ) {
			$date  = self::add_days( $from, $i );
			$found = array();

			if ( $date <= $last_day && ! self::is_off( $date, $time_off ) ) {
				$key       = strtolower( ( new \DateTimeImmutable( $date . ' 12:00:00', $tz ) )->format( 'D' ) );
				$intervals = isset( $weekly_hours[ $key ] ) && is_array( $weekly_hours[ $key ] ) ? $weekly_hours[ $key ] : array();

				foreach ( $intervals as $interval ) {
					if ( ! is_array( $interval ) || count( $interval ) < 2 ) {
						continue;
					}
					$open  = self::minutes( $interval[0] );
					$close = self::minutes( $interval[1] );
					if ( null === $open || null === $close || $close <= $open ) {
						continue;
					}
					$close_at = self::instant( $date, $close, $tz, false );
					if ( null === $close_at ) {
						continue;
					}
					$close_ts = $close_at->getTimestamp();

					for ( $minute = $open; $minute < $close; $minute += $step ) {
						$start = self::instant( $date, $minute, $tz, true );
						if ( null === $start ) {
							continue; // This wall time does not exist today (clocks went forward).
						}
						$start_ts = $start->getTimestamp();
						$end_ts   = $start_ts + $duration * 60;
						if ( $end_ts > $close_ts || $start_ts < $earliest ) {
							continue;
						}
						if ( self::overlaps( $start_ts, $end_ts + $buffer * 60, $busy ) ) {
							continue;
						}
						$found[ $start_ts ] = gmdate( self::FORMAT, $start_ts );
					}
				}
				ksort( $found );
			}

			$out[] = array(
				'date'  => $date,
				'slots' => array_values( $found ),
			);
		}

		return $out;
	}

	/**
	 * The 5-minute units an appointment covers: from the unit its start falls in up to, but not
	 * including, the first unit boundary at or after its end.
	 *
	 * @param string $start_utc UTC `Y-m-d H:i:s`.
	 * @param int    $minutes   Length to lock (duration plus buffer).
	 * @return string[] UTC `Y-m-d H:i:s`, ascending.
	 */
	public static function lock_units( string $start_utc, int $minutes ): array {
		$start = self::timestamp( $start_utc );
		if ( null === $start || $minutes <= 0 ) {
			return array();
		}
		$unit  = self::UNIT * 60;
		$first = (int) ( floor( $start / $unit ) * $unit );
		$end   = $start + $minutes * 60;
		$units = array();
		for ( $t = $first; $t < $end; $t += $unit ) {
			$units[] = gmdate( self::FORMAT, $t );
		}
		return $units;
	}

	/**
	 * Collapse lock units (as stored in fdk_slot_locks) into busy intervals for generate().
	 *
	 * @param string[] $units UTC `Y-m-d H:i:s` unit starts, any order.
	 * @return array<int,array{0:int,1:int}> `[ start_ts, end_ts ]` pairs, ascending.
	 */
	public static function merge_units( array $units ): array {
		$stamps = array();
		foreach ( $units as $unit ) {
			$ts = self::timestamp( $unit );
			if ( null !== $ts ) {
				$stamps[ $ts ] = true;
			}
		}
		ksort( $stamps );

		$size      = self::UNIT * 60;
		$intervals = array();
		$open      = null;
		$close     = null;
		foreach ( array_keys( $stamps ) as $ts ) {
			if ( null !== $open && $ts <= $close ) {
				$close = max( $close, $ts + $size );
				continue;
			}
			if ( null !== $open ) {
				$intervals[] = array( $open, $close );
			}
			$open  = $ts;
			$close = $ts + $size;
		}
		if ( null !== $open ) {
			$intervals[] = array( $open, $close );
		}
		return $intervals;
	}

	/**
	 * Normalise a start time sent by a client (ISO 8601 with Z, or UTC `Y-m-d H:i:s`).
	 * Null when it is not a datetime.
	 */
	public static function normalise_start( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::(\d{2}))?(?:\.\d+)?(?:Z|\+00:?00)?$/', trim( $value ), $m ) ) {
			return null;
		}
		$ts = self::timestamp( $m[1] . ' ' . $m[2] . ':' . ( isset( $m[3] ) && '' !== $m[3] ? $m[3] : '00' ) );
		return null === $ts ? null : gmdate( self::FORMAT, $ts );
	}

	public static function is_date( $value ): bool {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Add whole calendar days to a Y-m-d date.
	 */
	public static function add_days( string $date, int $days ): string {
		return gmdate( 'Y-m-d', strtotime( $date . ' 00:00:00 UTC' ) + $days * 86400 );
	}

	/**
	 * UTC datetime string to Unix timestamp. Null when malformed.
	 */
	public static function timestamp( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat( '!' . self::FORMAT, $value, new \DateTimeZone( 'UTC' ) );
		if ( false === $date || $date->format( self::FORMAT ) !== $value ) {
			return null;
		}
		return $date->getTimestamp();
	}

	/**
	 * "09:30" to minutes after midnight. "24:00" is allowed as a closing time.
	 */
	private static function minutes( $text ): ?int {
		if ( ! is_string( $text ) || ! preg_match( '/^(\d{1,2}):(\d{2})$/', trim( $text ), $m ) ) {
			return null;
		}
		$hours   = (int) $m[1];
		$minutes = (int) $m[2];
		if ( $minutes > 59 || $hours > 24 || ( 24 === $hours && 0 !== $minutes ) ) {
			return null;
		}
		return $hours * 60 + $minutes;
	}

	/**
	 * The instant of a wall-clock time on a date in a timezone.
	 *
	 * @param bool $strict When true, return null for a wall time that does not exist on that date.
	 */
	private static function instant( string $date, int $minute, \DateTimeZone $tz, bool $strict ): ?\DateTimeImmutable {
		if ( $minute >= 1440 ) {
			$date    = self::add_days( $date, 1 );
			$minute -= 1440;
		}
		$wall    = sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 );
		$instant = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $wall, $tz );
		if ( false === $instant ) {
			return null;
		}
		if ( $strict && $instant->format( 'H:i' ) !== $wall ) {
			return null;
		}
		return $instant;
	}

	private static function is_off( string $date, array $time_off ): bool {
		foreach ( $time_off as $range ) {
			if ( ! is_array( $range ) || empty( $range['from'] ) ) {
				continue;
			}
			$from = (string) $range['from'];
			$to   = ! empty( $range['to'] ) ? (string) $range['to'] : $from;
			if ( $date >= $from && $date <= $to ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<int,array{0:int,1:int}>
	 */
	private static function normalise_busy( array $busy ): array {
		$out = array();
		foreach ( $busy as $interval ) {
			if ( ! is_array( $interval ) || count( $interval ) < 2 ) {
				continue;
			}
			$interval = array_values( $interval );
			$start    = self::timestamp( $interval[0] );
			$end      = self::timestamp( $interval[1] );
			if ( null !== $start && null !== $end && $end > $start ) {
				$out[] = array( $start, $end );
			}
		}
		return $out;
	}

	private static function overlaps( int $start, int $end, array $busy ): bool {
		foreach ( $busy as $interval ) {
			if ( $start < $interval[1] && $end > $interval[0] ) {
				return true;
			}
		}
		return false;
	}
}
