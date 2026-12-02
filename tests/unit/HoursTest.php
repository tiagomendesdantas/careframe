<?php
use Careframe\Hours;
use PHPUnit\Framework\TestCase;

final class HoursTest extends TestCase {

	public function test_ranges_are_parsed_sorted_and_merged(): void {
		$this->assertSame( array( array( '09:00', '12:00' ), array( '13:00', '17:30' ) ), Hours::parse_ranges( '13:00–17:30, 9-12' ) );
		$this->assertSame( array( array( '09:00', '14:00' ) ), Hours::parse_ranges( '09:00-12:00, 11:30-14:00' ) );
		$this->assertSame( array( array( '08:00', '24:00' ) ), Hours::parse_ranges( '8 to 24' ) );
	}

	public function test_malformed_empty_and_reversed_ranges_are_dropped(): void {
		$this->assertSame( array(), Hours::parse_ranges( '' ) );
		$this->assertSame( array(), Hours::parse_ranges( 'closed' ) );
		$this->assertSame( array(), Hours::parse_ranges( '17:00-09:00' ) );
		$this->assertSame( array(), Hours::parse_ranges( '25:00-26:00, 10:75-11:00' ) );
		$this->assertSame( array( array( '10:00', '11:00' ) ), Hours::parse_ranges( 'lunch, 10:00-11:00' ) );
	}

	public function test_week_round_trip(): void {
		$week = Hours::parse_week( array( 'mon' => '9-17', 'sat' => '10:00-13:00', 'xyz' => '1-2' ) );
		$this->assertSame( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ), array_keys( $week ) );
		$this->assertSame( '09:00-17:00', Hours::format_ranges( $week['mon'] ) );
		$this->assertSame( '', Hours::format_ranges( $week['tue'] ) );
	}

	public function test_time_off(): void {
		$periods = Hours::parse_time_off( "2026-12-24 to 2026-12-26\n2027-01-01\nnot a date\n2026-02-30\n2026-07-10 to 2026-07-01" );
		$this->assertSame(
			array(
				array( 'from' => '2026-12-24', 'to' => '2026-12-26' ),
				array( 'from' => '2027-01-01', 'to' => '2027-01-01' ),
				array( 'from' => '2026-07-01', 'to' => '2026-07-10' ),
			),
			$periods
		);
		$this->assertSame( "2026-12-24 to 2026-12-26\n2027-01-01\n2026-07-01 to 2026-07-10", Hours::format_time_off( $periods ) );
	}
}
