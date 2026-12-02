<?php
use Careframe\Crm\Signature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SignatureTest extends TestCase {

	private const SECRET = 'cfwh_test_secret';
	private const BODY   = '{"id":"3f1c","event":"submission.created","contact":{"email":"ana@example.org"}}';
	private const NOW    = 1796212800;

	public function test_header_has_the_documented_shape(): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW );
		$this->assertMatchesRegularExpression( '/^t=1796212800,v1=[0-9a-f]{64}$/', $header );
		$this->assertSame(
			't=' . self::NOW . ',v1=' . hash_hmac( 'sha256', self::NOW . '.' . self::BODY, self::SECRET ),
			$header
		);
	}

	public function test_a_signed_body_verifies(): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW );
		$this->assertTrue( Signature::verify( self::SECRET, self::BODY, $header, 300, self::NOW ) );
	}

	public function test_verify_defaults_to_the_current_time(): void {
		$header = Signature::sign( self::SECRET, self::BODY, time() );
		$this->assertTrue( Signature::verify( self::SECRET, self::BODY, $header ) );
	}

	public function test_wrong_secret_fails(): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW );
		$this->assertFalse( Signature::verify( 'cfwh_other_secret', self::BODY, $header, 300, self::NOW ) );
	}

	public function test_empty_secret_never_verifies(): void {
		$header = Signature::sign( '', self::BODY, self::NOW );
		$this->assertFalse( Signature::verify( '', self::BODY, $header, 300, self::NOW ) );
	}

	public function test_altered_body_fails(): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW );
		$this->assertFalse( Signature::verify( self::SECRET, str_replace( 'ana@', 'eve@', self::BODY ), $header, 300, self::NOW ) );
		$this->assertFalse( Signature::verify( self::SECRET, self::BODY . ' ', $header, 300, self::NOW ) );
		$this->assertFalse( Signature::verify( self::SECRET, '', $header, 300, self::NOW ) );
	}

	public function test_altered_timestamp_fails_even_inside_the_window(): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW );
		$moved  = str_replace( 't=' . self::NOW, 't=' . ( self::NOW + 1 ), $header );
		$this->assertFalse( Signature::verify( self::SECRET, self::BODY, $moved, 300, self::NOW ) );
	}

	#[DataProvider( 'clock_offsets' )]
	public function test_timestamp_window( int $offset, bool $expected ): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW + $offset );
		$this->assertSame( $expected, Signature::verify( self::SECRET, self::BODY, $header, 300, self::NOW ) );
	}

	public static function clock_offsets(): array {
		return array(
			'same second'              => array( 0, true ),
			'299 s old'                => array( -299, true ),
			'exactly at the tolerance' => array( -300, true ),
			'stale by one second'      => array( -301, false ),
			'a day old'                => array( -86400, false ),
			'300 s in the future'      => array( 300, true ),
			'301 s in the future'      => array( 301, false ),
		);
	}

	public function test_tolerance_is_adjustable(): void {
		$header = Signature::sign( self::SECRET, self::BODY, self::NOW - 20 );
		$this->assertTrue( Signature::verify( self::SECRET, self::BODY, $header, 30, self::NOW ) );
		$this->assertFalse( Signature::verify( self::SECRET, self::BODY, $header, 10, self::NOW ) );
	}

	#[DataProvider( 'malformed_headers' )]
	public function test_malformed_header_fails( string $header ): void {
		$this->assertFalse( Signature::verify( self::SECRET, self::BODY, $header, 300, self::NOW ) );
	}

	public static function malformed_headers(): array {
		$valid = hash_hmac( 'sha256', self::NOW . '.' . self::BODY, self::SECRET );
		return array(
			'empty'                 => array( '' ),
			'garbage'               => array( 'not a signature' ),
			'timestamp only'        => array( 't=' . self::NOW ),
			'signature only'        => array( 'v1=' . $valid ),
			'non-numeric timestamp' => array( 't=soon,v1=' . $valid ),
			'negative timestamp'    => array( 't=-' . self::NOW . ',v1=' . $valid ),
			'signature not hex'     => array( 't=' . self::NOW . ',v1=' . str_repeat( 'z', 64 ) ),
			'signature too short'   => array( 't=' . self::NOW . ',v1=' . substr( $valid, 0, 32 ) ),
			'uppercase hex'         => array( 't=' . self::NOW . ',v1=' . strtoupper( $valid ) ),
			'wrong scheme name'     => array( 't=' . self::NOW . ',v0=' . $valid ),
			'no separators'         => array( 't' . self::NOW . 'v1' . $valid ),
		);
	}

	public function test_spaces_after_the_comma_are_accepted(): void {
		$header = str_replace( ',', ', ', Signature::sign( self::SECRET, self::BODY, self::NOW ) );
		$this->assertTrue( Signature::verify( self::SECRET, self::BODY, $header, 300, self::NOW ) );
	}

	public function test_any_matching_v1_verifies_so_a_secret_can_be_rotated(): void {
		$old    = hash_hmac( 'sha256', self::NOW . '.' . self::BODY, 'cfwh_old_secret' );
		$new    = hash_hmac( 'sha256', self::NOW . '.' . self::BODY, self::SECRET );
		$header = 't=' . self::NOW . ',v1=' . $old . ',v1=' . $new;
		$this->assertTrue( Signature::verify( self::SECRET, self::BODY, $header, 300, self::NOW ) );
		$this->assertTrue( Signature::verify( 'cfwh_old_secret', self::BODY, $header, 300, self::NOW ) );
		$this->assertFalse( Signature::verify( 'cfwh_third_secret', self::BODY, $header, 300, self::NOW ) );
	}
}
