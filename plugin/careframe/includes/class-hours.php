<?php
/**
 * Parsing and formatting of opening hours typed by staff. Pure: no WordPress calls.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Hours {

	/**
	 * "9-12, 13:00–17:30" => [ [ "09:00", "12:00" ], [ "13:00", "17:30" ] ].
	 * Ranges that are malformed, empty or reversed are dropped; overlapping ranges are merged.
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function parse_ranges( string $text ): array {
		$ranges = array();
		foreach ( preg_split( '/[,;\n]+/', $text ) as $part ) {
			if ( ! preg_match( '/^\s*(\d{1,2})(?::(\d{2}))?\s*(?:-|–|—|to)\s*(\d{1,2})(?::(\d{2}))?\s*$/iu', $part, $m ) ) {
				continue;
			}
			$start = (int) $m[1] * 60 + (int) ( $m[2] ?? 0 );
			$end   = (int) $m[3] * 60 + (int) ( isset( $m[4] ) && '' !== $m[4] ? $m[4] : 0 );
			if ( (int) $m[1] > 24 || (int) $m[3] > 24 || (int) ( $m[2] ?? 0 ) > 59 || ( isset( $m[4] ) && (int) $m[4] > 59 ) ) {
				continue;
			}
			$end = min( $end, 24 * 60 );
			if ( $end <= $start ) {
				continue;
			}
			$ranges[] = array( $start, $end );
		}
		usort(
			$ranges,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		$merged = array();
		foreach ( $ranges as $range ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $range[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $range[1] );
			} else {
				$merged[] = $range;
			}
		}
		return array_map(
			static function ( $range ) {
				return array( self::hhmm( $range[0] ), self::hhmm( $range[1] ) );
			},
			$merged
		);
	}

	private static function hhmm( int $minutes ): string {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * [ [ "09:00", "12:00" ] ] => "09:00-12:00".
	 */
	public static function format_ranges( $ranges ): string {
		$parts = array();
		foreach ( (array) $ranges as $range ) {
			if ( is_array( $range ) && 2 === count( $range ) ) {
				$parts[] = $range[0] . '-' . $range[1];
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Normalise a week keyed by mon…sun from raw text inputs.
	 *
	 * @param array<string,string> $raw Weekday => text.
	 * @return array<string,array>
	 */
	public static function parse_week( array $raw ): array {
		$week = array();
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $day ) {
			$week[ $day ] = self::parse_ranges( isset( $raw[ $day ] ) ? (string) $raw[ $day ] : '' );
		}
		return $week;
	}

	/**
	 * One period per line: "2026-12-24 to 2026-12-26" or a single date.
	 *
	 * @return array<int,array{from:string,to:string}>
	 */
	public static function parse_time_off( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			if ( ! preg_match_all( '/\d{4}-\d{2}-\d{2}/', $line, $m ) || ! $m[0] ) {
				continue;
			}
			$from = $m[0][0];
			$to   = $m[0][1] ?? $from;
			if ( ! self::valid_date( $from ) || ! self::valid_date( $to ) ) {
				continue;
			}
			if ( $to < $from ) {
				list( $from, $to ) = array( $to, $from );
			}
			$out[] = array(
				'from' => $from,
				'to'   => $to,
			);
		}
		return $out;
	}

	public static function format_time_off( $periods ): string {
		$lines = array();
		foreach ( (array) $periods as $period ) {
			if ( isset( $period['from'], $period['to'] ) ) {
				$lines[] = $period['from'] === $period['to'] ? $period['from'] : $period['from'] . ' to ' . $period['to'];
			}
		}
		return implode( "\n", $lines );
	}

	private static function valid_date( string $date ): bool {
		$parts = explode( '-', $date );
		return 3 === count( $parts ) && checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] );
	}
}
