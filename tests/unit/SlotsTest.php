<?php
use Careframe\Booking\Slots;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlotsTest extends TestCase {

	const WEEKDAYS_9_TO_5 = array(
		'mon' => array( array( '09:00', '17:00' ) ),
		'tue' => array( array( '09:00', '17:00' ) ),
		'wed' => array( array( '09:00', '17:00' ) ),
		'thu' => array( array( '09:00', '17:00' ) ),
		'fri' => array( array( '09:00', '17:00' ) ),
		'sat' => array(),
		'sun' => array(),
	);

	private static function at( string $local, string $tz ): DateTimeImmutable {
		return new DateTimeImmutable( $local, new DateTimeZone( $tz ) );
	}

	/** UTC datetime string for a local wall time. */
	private static function utc( string $local, string $tz ): string {
		return self::at( $local, $tz )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/** Local wall-clock labels ("H:i") of the slots of one day. */
	private static function walls( array $day, string $tz ): array {
		$zone = new DateTimeZone( $tz );
		return array_map(
			static function ( $utc ) use ( $zone ) {
				return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'H:i' );
			},
			$day['slots']
		);
	}

	private static function by_date( array $days ): array {
		$out = array();
		foreach ( $days as $day ) {
			$out[ $day['date'] ] = $day;
		}
		return $out;
	}

	public function test_normal_week_offers_every_hour_on_working_days_only(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			self::WEEKDAYS_9_TO_5,
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 60,
				'step'     => 60,
				'from'     => '2026-12-07',
				'days'     => 7,
			)
		);

		$this->assertCount( 7, $days );
		$this->assertSame( '2026-12-07', $days[0]['date'] );
		$this->assertSame( '2026-12-13', $days[6]['date'] );
		foreach ( array( 0, 1, 2, 3, 4 ) as $i ) {
			$this->assertSame( array( '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00' ), self::walls( $days[ $i ], $tz ) );
		}
		$this->assertSame( array(), $days[5]['slots'], 'Saturday is closed' );
		$this->assertSame( array(), $days[6]['slots'], 'Sunday is closed' );
		$this->assertSame( '2026-12-07 14:00:00', $days[0]['slots'][0], '09:00 EST is 14:00 UTC' );
	}

	public function test_split_day_keeps_the_break_free_and_appointments_inside_each_block(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			array( 'mon' => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ) ),
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 50,
				'step'     => 30,
				'from'     => '2026-12-07',
				'days'     => 1,
			)
		);
		$this->assertSame(
			array( '09:00', '09:30', '10:00', '10:30', '11:00', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00' ),
			self::walls( $days[0], $tz )
		);
	}

	public function test_an_appointment_must_end_by_closing_time(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			array( 'mon' => array( array( '09:00', '10:00' ) ) ),
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 45,
				'step'     => 15,
				'from'     => '2026-12-07',
				'days'     => 1,
			)
		);
		$this->assertSame( array( '09:00', '09:15' ), self::walls( $days[0], $tz ) );
	}

	public function test_busy_interval_removes_exactly_the_overlapping_starts(): void {
		$tz   = 'America/New_York';
		$busy = array( array( self::utc( '2026-12-07 11:00', $tz ), self::utc( '2026-12-07 12:00', $tz ) ) );
		$days = Slots::generate(
			self::WEEKDAYS_9_TO_5,
			array(),
			$busy,
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 30,
				'step'     => 30,
				'from'     => '2026-12-07',
				'days'     => 2,
			)
		);
		$monday = self::walls( $days[0], $tz );
		$this->assertNotContains( '11:00', $monday );
		$this->assertNotContains( '11:30', $monday );
		$this->assertContains( '10:30', $monday, 'ends exactly when the busy interval starts' );
		$this->assertContains( '12:00', $monday, 'starts exactly when the busy interval ends' );
		$this->assertCount( 14, $monday );
		$this->assertCount( 16, $days[1]['slots'], 'the next day is untouched' );
	}

	public function test_busy_intervals_may_be_timestamps(): void {
		$tz   = 'America/New_York';
		$busy = array( array( self::at( '2026-12-07 09:00', $tz )->getTimestamp(), self::at( '2026-12-07 16:30', $tz )->getTimestamp() ) );
		$days = Slots::generate(
			self::WEEKDAYS_9_TO_5,
			array(),
			$busy,
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 30,
				'step'     => 30,
				'from'     => '2026-12-07',
				'days'     => 1,
			)
		);
		$this->assertSame( array( '16:30' ), self::walls( $days[0], $tz ) );
	}

	public function test_buffer_of_the_new_appointment_may_not_run_into_the_next_one(): void {
		$tz = 'America/New_York';
		// An existing 10:00 appointment of 50 minutes plus its own 10-minute buffer.
		$busy = array( array( self::utc( '2026-12-07 10:00', $tz ), self::utc( '2026-12-07 11:00', $tz ) ) );
		$opts = array(
			'duration' => 50,
			'step'     => 30,
			'from'     => '2026-12-07',
			'days'     => 1,
		);
		$now  = self::at( '2026-12-06 10:00', $tz );
		$zone = new DateTimeZone( $tz );

		$with_10 = self::walls( Slots::generate( self::WEEKDAYS_9_TO_5, array(), $busy, $zone, $now, $opts + array( 'buffer' => 10 ) )[0], $tz );
		$this->assertContains( '09:00', $with_10, '09:00 to 09:50 plus 10 minutes ends exactly at 10:00' );
		$this->assertNotContains( '09:30', $with_10 );
		$this->assertNotContains( '10:00', $with_10 );
		$this->assertNotContains( '10:30', $with_10 );
		$this->assertContains( '11:00', $with_10 );

		$with_15 = self::walls( Slots::generate( self::WEEKDAYS_9_TO_5, array(), $busy, $zone, $now, $opts + array( 'buffer' => 15 ) )[0], $tz );
		$this->assertNotContains( '09:00', $with_15, 'a 15-minute buffer would overlap the 10:00 appointment' );

		// The buffer after the last appointment does not have to fit inside working hours.
		$this->assertContains( '16:00', $with_15 );
	}

	public function test_notice_window_hides_slots_that_start_too_soon(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			self::WEEKDAYS_9_TO_5,
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-07 08:00', $tz ),
			array(
				'duration'         => 30,
				'step'             => 30,
				'min_notice_hours' => 2,
				'days'             => 1,
			)
		);
		$monday = self::walls( $days[0], $tz );
		$this->assertSame( '2026-12-07', $days[0]['date'], 'defaults to today in the site timezone' );
		$this->assertNotContains( '09:00', $monday );
		$this->assertNotContains( '09:30', $monday );
		$this->assertSame( '10:00', $monday[0], 'exactly two hours ahead is allowed' );
	}

	public function test_no_slot_is_ever_in_the_past(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			self::WEEKDAYS_9_TO_5,
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-07 13:10', $tz ),
			array(
				'duration' => 30,
				'step'     => 30,
				'from'     => '2026-12-01',
				'days'     => 1,
			)
		);
		$this->assertSame( '2026-12-07', $days[0]['date'], 'a start date in the past is moved to today' );
		$this->assertSame( '13:30', self::walls( $days[0], $tz )[0] );
	}

	public function test_time_off_closes_whole_days_inclusive(): void {
		$tz   = 'America/New_York';
		$days = self::by_date(
			Slots::generate(
				self::WEEKDAYS_9_TO_5,
				array(
					array(
						'from' => '2026-12-08',
						'to'   => '2026-12-09',
					),
					array( 'from' => '2026-12-11' ),
				),
				array(),
				new DateTimeZone( $tz ),
				self::at( '2026-12-06 10:00', $tz ),
				array(
					'duration' => 60,
					'step'     => 60,
					'from'     => '2026-12-07',
					'days'     => 5,
				)
			)
		);
		$this->assertCount( 8, $days['2026-12-07']['slots'] );
		$this->assertSame( array(), $days['2026-12-08']['slots'] );
		$this->assertSame( array(), $days['2026-12-09']['slots'] );
		$this->assertCount( 8, $days['2026-12-10']['slots'] );
		$this->assertSame( array(), $days['2026-12-11']['slots'], 'a range without "to" is one day' );
	}

	public function test_max_days_limits_how_far_ahead_a_slot_is_offered(): void {
		$tz    = 'America/New_York';
		$every = array_fill_keys( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ), array( array( '09:00', '10:00' ) ) );
		$days  = Slots::generate(
			$every,
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-07 06:00', $tz ),
			array(
				'duration' => 60,
				'step'     => 60,
				'max_days' => 3,
				'days'     => 10,
			)
		);
		$this->assertCount( 10, $days, 'every day in the requested range is listed' );
		$open = array_filter(
			$days,
			static function ( $day ) {
				return (bool) $day['slots'];
			}
		);
		$this->assertSame( array( '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10' ), array_column( $open, 'date' ) );
	}

	public function test_spring_forward_skips_the_missing_hour_and_keeps_wall_clock_times(): void {
		$tz    = 'America/New_York'; // Clocks go from 02:00 to 03:00 on 2026-03-08.
		$hours = array(
			'sat' => array( array( '09:00', '10:00' ) ),
			'sun' => array( array( '01:00', '05:00' ) ),
			'mon' => array( array( '09:00', '10:00' ) ),
		);
		$days  = self::by_date(
			Slots::generate(
				$hours,
				array(),
				array(),
				new DateTimeZone( $tz ),
				self::at( '2026-03-01 10:00', $tz ),
				array(
					'duration' => 30,
					'step'     => 30,
					'from'     => '2026-03-07',
					'days'     => 3,
				)
			)
		);

		$this->assertSame( array( '01:00', '01:30', '03:00', '03:30', '04:00', '04:30' ), self::walls( $days['2026-03-08'], $tz ) );
		$this->assertSame(
			array( '2026-03-08 06:00:00', '2026-03-08 06:30:00', '2026-03-08 07:00:00', '2026-03-08 07:30:00', '2026-03-08 08:00:00', '2026-03-08 08:30:00' ),
			$days['2026-03-08']['slots']
		);
		$this->assertSame( '2026-03-07 14:00:00', $days['2026-03-07']['slots'][0], '09:00 EST the day before' );
		$this->assertSame( '2026-03-09 13:00:00', $days['2026-03-09']['slots'][0], '09:00 EDT the day after: same wall time, one hour earlier in UTC' );
	}

	public function test_fall_back_offers_each_wall_time_once(): void {
		$tz    = 'America/New_York'; // Clocks go from 02:00 back to 01:00 on 2026-11-01.
		$hours = array(
			'sat' => array( array( '09:00', '10:00' ) ),
			'sun' => array( array( '00:00', '04:00' ) ),
			'mon' => array( array( '09:00', '10:00' ) ),
		);
		$days  = self::by_date(
			Slots::generate(
				$hours,
				array(),
				array(),
				new DateTimeZone( $tz ),
				self::at( '2026-10-25 10:00', $tz ),
				array(
					'duration' => 30,
					'step'     => 30,
					'from'     => '2026-10-31',
					'days'     => 3,
				)
			)
		);

		$sunday = $days['2026-11-01']['slots'];
		$this->assertSame( array( '00:00', '00:30', '01:00', '01:30', '02:00', '02:30', '03:00', '03:30' ), self::walls( $days['2026-11-01'], $tz ) );
		$this->assertSame( $sunday, array_values( array_unique( $sunday ) ), 'no instant is offered twice' );
		$sorted = $sunday;
		sort( $sorted );
		$this->assertSame( $sorted, $sunday, 'slots are ascending' );
		$this->assertSame( '2026-11-01 04:00:00', $sunday[0], 'midnight EDT' );
		$this->assertSame( '2026-11-01 07:00:00', $sunday[4], '02:00 EST' );
		$this->assertSame( '2026-10-31 13:00:00', $days['2026-10-31']['slots'][0], '09:00 EDT the day before' );
		$this->assertSame( '2026-11-02 14:00:00', $days['2026-11-02']['slots'][0], '09:00 EST the day after' );
	}

	public function test_evening_hours_west_of_utc_stay_on_the_local_date(): void {
		$tz   = 'America/Sao_Paulo'; // UTC-3.
		$days = Slots::generate(
			array( 'mon' => array( array( '20:00', '23:00' ) ) ),
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 60,
				'step'     => 60,
				'from'     => '2026-12-07',
				'days'     => 2,
			)
		);
		$this->assertSame( '2026-12-07', $days[0]['date'] );
		$this->assertSame( array( '2026-12-07 23:00:00', '2026-12-08 00:00:00', '2026-12-08 01:00:00' ), $days[0]['slots'] );
		$this->assertSame( array(), $days[1]['slots'], 'Tuesday has no hours, even though Monday slots fall on Tuesday in UTC' );
	}

	public function test_morning_hours_east_of_utc_stay_on_the_local_date(): void {
		$tz   = 'Australia/Sydney'; // UTC+11 in December.
		$days = Slots::generate(
			array( 'mon' => array( array( '09:00', '11:00' ) ) ),
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 60,
				'step'     => 60,
				'from'     => '2026-12-07',
				'days'     => 1,
			)
		);
		$this->assertSame( '2026-12-07', $days[0]['date'] );
		$this->assertSame( array( '2026-12-06 22:00:00', '2026-12-06 23:00:00' ), $days[0]['slots'] );
	}

	public function test_today_is_the_site_date_not_the_utc_date(): void {
		$tz = 'America/Sao_Paulo';
		// 01:00 UTC on the 8th is still 22:00 on the 7th in São Paulo.
		$now  = new DateTimeImmutable( '2026-12-08 01:00:00', new DateTimeZone( 'UTC' ) );
		$days = Slots::generate(
			array( 'mon' => array( array( '22:00', '23:30' ) ) ),
			array(),
			array(),
			new DateTimeZone( $tz ),
			$now,
			array(
				'duration' => 30,
				'step'     => 30,
				'days'     => 1,
			)
		);
		$this->assertSame( '2026-12-07', $days[0]['date'] );
		$this->assertSame( array( '22:00', '22:30', '23:00' ), self::walls( $days[0], $tz ) );
	}

	public function test_closing_at_midnight_is_written_as_24_00(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			array( 'mon' => array( array( '22:00', '24:00' ) ) ),
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 60,
				'step'     => 60,
				'from'     => '2026-12-07',
				'days'     => 1,
			)
		);
		$this->assertSame( array( '22:00', '23:00' ), self::walls( $days[0], $tz ) );
	}

	public function test_malformed_hours_are_ignored_and_overlapping_blocks_do_not_duplicate(): void {
		$tz   = 'America/New_York';
		$days = Slots::generate(
			array(
				'mon' => array(
					array( '9am', '5pm' ),
					array( '17:00', '09:00' ),
					array( '25:00', '26:00' ),
					array( '09:00' ),
					'09:00-10:00',
					array( '09:00', '11:00' ),
					array( '10:00', '12:00' ),
				),
			),
			array(),
			array(),
			new DateTimeZone( $tz ),
			self::at( '2026-12-06 10:00', $tz ),
			array(
				'duration' => 60,
				'step'     => 1, // Below the lock unit: raised to 5 minutes.
				'from'     => '2026-12-07',
				'days'     => 1,
			)
		);
		$walls = self::walls( $days[0], $tz );
		$this->assertSame( '09:00', $walls[0] );
		$this->assertSame( '09:05', $walls[1] );
		$this->assertSame( '11:00', end( $walls ) );
		$this->assertSame( $walls, array_values( array_unique( $walls ) ) );
	}

	public function test_lock_units_cover_duration_and_buffer_in_five_minute_units(): void {
		$units = Slots::lock_units( '2026-12-07 14:00:00', 60 );
		$this->assertCount( 12, $units );
		$this->assertSame( '2026-12-07 14:00:00', $units[0] );
		$this->assertSame( '2026-12-07 14:55:00', $units[11] );

		$this->assertSame(
			array( '2026-12-07 14:05:00', '2026-12-07 14:10:00', '2026-12-07 14:15:00', '2026-12-07 14:20:00', '2026-12-07 14:25:00' ),
			Slots::lock_units( '2026-12-07 14:07:00', 20 ),
			'an unaligned start locks the unit it falls in'
		);
		$this->assertSame( array( '2026-12-07 23:55:00', '2026-12-08 00:00:00' ), Slots::lock_units( '2026-12-07 23:55:00', 10 ) );
		$this->assertSame( array(), Slots::lock_units( 'not a date', 30 ) );
		$this->assertSame( array(), Slots::lock_units( '2026-12-07 14:00:00', 0 ) );
	}

	public function test_merge_units_joins_adjacent_units_and_keeps_gaps(): void {
		$units = array_merge(
			Slots::lock_units( '2026-12-07 15:00:00', 30 ),
			Slots::lock_units( '2026-12-07 14:00:00', 60 ),
			Slots::lock_units( '2026-12-07 17:00:00', 30 )
		);
		$utc   = static function ( $text ) {
			return ( new DateTimeImmutable( $text, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
		};
		$this->assertSame(
			array(
				array( $utc( '2026-12-07 14:00:00' ), $utc( '2026-12-07 15:30:00' ) ),
				array( $utc( '2026-12-07 17:00:00' ), $utc( '2026-12-07 17:30:00' ) ),
			),
			Slots::merge_units( $units )
		);
		$this->assertSame( array(), Slots::merge_units( array() ) );
	}

	/**
	 * The guarantee the database guard relies on: a start is offered exactly when none of the
	 * lock units it would take is already taken.
	 */
	#[DataProvider( 'service_shapes' )]
	public function test_offered_slots_are_exactly_those_whose_lock_units_are_free( int $duration, int $buffer, int $step ): void {
		$tz    = 'America/New_York';
		$zone  = new DateTimeZone( $tz );
		$now   = self::at( '2026-12-06 10:00', $tz );
		$taken = array_merge(
			Slots::lock_units( self::utc( '2026-12-07 10:00', $tz ), 60 ),
			Slots::lock_units( self::utc( '2026-12-07 13:30', $tz ), 45 ),
			Slots::lock_units( self::utc( '2026-12-07 15:20', $tz ), 25 )
		);
		$opts  = array(
			'duration' => $duration,
			'buffer'   => $buffer,
			'step'     => $step,
			'from'     => '2026-12-07',
			'days'     => 1,
		);

		$offered = Slots::generate( self::WEEKDAYS_9_TO_5, array(), Slots::merge_units( $taken ), $zone, $now, $opts )[0]['slots'];
		$all     = Slots::generate( self::WEEKDAYS_9_TO_5, array(), array(), $zone, $now, $opts )[0]['slots'];

		$this->assertNotEmpty( $offered );
		$this->assertLessThan( count( $all ), count( $offered ) );
		foreach ( $all as $start ) {
			$free = ! array_intersect( Slots::lock_units( $start, $duration + $buffer ), $taken );
			$this->assertSame( $free, in_array( $start, $offered, true ), 'slot ' . $start );
		}
	}

	public static function service_shapes(): array {
		return array(
			'30 min, no buffer, every 30'   => array( 30, 0, 30 ),
			'50 min, 10 buffer, every 30'   => array( 50, 10, 30 ),
			'45 min, 15 buffer, every 15'   => array( 45, 15, 15 ),
			'20 min, 5 buffer, every 20'    => array( 20, 5, 20 ),
			'90 min, 30 buffer, every 60'   => array( 90, 30, 60 ),
		);
	}

	public function test_normalise_start_accepts_iso_and_mysql_utc_and_rejects_the_rest(): void {
		$this->assertSame( '2026-12-07 14:00:00', Slots::normalise_start( '2026-12-07T14:00:00Z' ) );
		$this->assertSame( '2026-12-07 14:00:00', Slots::normalise_start( '2026-12-07T14:00:00.000Z' ) );
		$this->assertSame( '2026-12-07 14:00:00', Slots::normalise_start( '2026-12-07 14:00:00' ) );
		$this->assertSame( '2026-12-07 14:00:00', Slots::normalise_start( '2026-12-07T14:00' ) );
		$this->assertNull( Slots::normalise_start( '2026-12-07T14:00:00-05:00' ), 'only UTC is accepted' );
		$this->assertNull( Slots::normalise_start( '2026-13-40 14:00:00' ) );
		$this->assertNull( Slots::normalise_start( 'tomorrow' ) );
		$this->assertNull( Slots::normalise_start( 1765116000 ) );
		$this->assertNull( Slots::normalise_start( "2026-12-07 14:00:00'; DROP TABLE x" ) );
	}

	public function test_date_helpers(): void {
		$this->assertTrue( Slots::is_date( '2028-02-29' ) );
		$this->assertFalse( Slots::is_date( '2027-02-29' ) );
		$this->assertFalse( Slots::is_date( '07/12/2026' ) );
		$this->assertSame( '2027-01-01', Slots::add_days( '2026-12-31', 1 ) );
		$this->assertSame( '2026-03-09', Slots::add_days( '2026-03-07', 2 ), 'calendar days, unaffected by daylight saving' );
	}
}
