<?php
use Careframe\Crypto;
use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase {

	protected function setUp(): void {
		Crypto::use_key( str_repeat( "\x07", 32 ) );
	}

	public function test_seal_round_trip_and_blob_never_contains_the_plaintext(): void {
		$blob = Crypto::seal( 'Diagnosis: generalised anxiety' );
		$this->assertStringStartsWith( 'fd1:', $blob );
		$this->assertStringNotContainsString( 'anxiety', $blob );
		$this->assertStringNotContainsString( base64_encode( 'Diagnosis' ), $blob );
		$this->assertSame( 'Diagnosis: generalised anxiety', Crypto::open( $blob ) );
	}

	public function test_same_plaintext_seals_to_different_blobs(): void {
		$this->assertNotSame( Crypto::seal( 'same' ), Crypto::seal( 'same' ) );
	}

	public function test_tampered_blob_does_not_open(): void {
		$blob = Crypto::seal( 'referral notes' );
		$raw  = base64_decode( substr( $blob, 4 ) );
		$raw[ strlen( $raw ) - 1 ] = chr( ord( $raw[ strlen( $raw ) - 1 ] ) ^ 1 );
		$this->assertNull( Crypto::open( 'fd1:' . base64_encode( $raw ) ) );
	}

	public function test_malformed_input_does_not_open(): void {
		$this->assertNull( Crypto::open( '' ) );
		$this->assertNull( Crypto::open( 'plain text' ) );
		$this->assertNull( Crypto::open( 'fd1:not-base64!!' ) );
		$this->assertNull( Crypto::open( 'fd1:' . base64_encode( 'short' ) ) );
		$this->assertNull( Crypto::open( null ) );
	}

	public function test_blob_sealed_under_another_key_does_not_open(): void {
		$blob = Crypto::seal( 'secret' );
		Crypto::use_key( str_repeat( "\x09", 32 ) );
		$this->assertNull( Crypto::open( $blob ) );
	}

	public function test_previous_key_still_opens_old_blobs_after_rotation(): void {
		$old  = str_repeat( "\x07", 32 );
		$blob = Crypto::seal( 'sealed before rotation' );
		Crypto::use_key( str_repeat( "\x09", 32 ), array( $old ) );
		$this->assertSame( 'sealed before rotation', Crypto::open( $blob ) );
		$this->assertNotNull( Crypto::open( Crypto::seal( 'new' ) ) );
	}

	public function test_json_helpers_keep_structure(): void {
		$value = array( 'name' => 'Ana Souza', 'needs' => array( 'respite', 'transport' ), 'age' => 34 );
		$this->assertSame( $value, Crypto::open_json( Crypto::seal_json( $value ) ) );
		$this->assertSame( array( 'fallback' ), Crypto::open_json( 'garbage', array( 'fallback' ) ) );
	}

	public function test_hmac_is_stable_keyed_and_separated_by_purpose(): void {
		$a = Crypto::hmac( 'ana@example.org', 'email' );
		$this->assertSame( 64, strlen( $a ) );
		$this->assertSame( $a, Crypto::hmac( 'ana@example.org', 'email' ) );
		$this->assertNotSame( $a, Crypto::hmac( 'ana@example.org', 'ip' ) );
		$this->assertNotSame( $a, hash( 'sha256', 'ana@example.org' ) );
		Crypto::use_key( str_repeat( "\x09", 32 ) );
		$this->assertNotSame( $a, Crypto::hmac( 'ana@example.org', 'email' ) );
	}

	#[\PHPUnit\Framework\Attributes\DataProvider( 'file_sizes' )]
	public function test_file_round_trip( int $size ): void {
		$dir    = sys_get_temp_dir() . '/careframe-tests';
		$source = $dir . '/plain-' . $size . '.bin';
		$sealed = $dir . '/sealed-' . $size . '.enc';
		$data   = $size ? random_bytes( $size ) : '';
		file_put_contents( $source, $data );

		$this->assertTrue( Crypto::encrypt_file( $source, $sealed ) );
		if ( $size >= 32 ) {
			$this->assertStringNotContainsString( substr( $data, 0, 32 ), file_get_contents( $sealed ) );
		}

		$out = '';
		$this->assertTrue(
			Crypto::decrypt_file(
				$sealed,
				static function ( $chunk ) use ( &$out ) {
					$out .= $chunk;
				}
			)
		);
		$this->assertSame( $data, $out );
	}

	public static function file_sizes(): array {
		return array(
			'empty'               => array( 0 ),
			'one byte'            => array( 1 ),
			'exactly one chunk'   => array( 8192 ),
			'one chunk plus one'  => array( 8193 ),
			'several chunks'      => array( 50000 ),
		);
	}

	public function test_tampered_or_truncated_file_emits_nothing(): void {
		$dir    = sys_get_temp_dir() . '/careframe-tests';
		$source = $dir . '/plain-t.bin';
		$sealed = $dir . '/sealed-t.enc';
		file_put_contents( $source, random_bytes( 20000 ) );
		Crypto::encrypt_file( $source, $sealed );
		$bytes = file_get_contents( $sealed );

		$flipped         = $bytes;
		$flipped[ 9000 ] = chr( ord( $flipped[ 9000 ] ) ^ 1 );
		file_put_contents( $sealed, $flipped );
		$out = '';
		$emit = static function ( $chunk ) use ( &$out ) {
			$out .= $chunk;
		};
		$this->assertFalse( Crypto::decrypt_file( $sealed, $emit ) );
		$this->assertSame( '', $out );

		file_put_contents( $sealed, substr( $bytes, 0, 12000 ) );
		$this->assertFalse( Crypto::decrypt_file( $sealed, $emit ) );
		$this->assertSame( '', $out );
	}

	public function test_token_is_url_safe_and_unique(): void {
		$a = Crypto::token();
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{43}$/', $a );
		$this->assertNotSame( $a, Crypto::token() );
	}
}
