<?php
/**
 * Encryption at rest and keyed hashing.
 *
 * Everything sensitive that Careframe stores (form answers flagged sensitive, uploads, booking
 * contact details, staff notes, queued CRM payloads, API secrets) goes through this class.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || defined( 'CAREFRAME_TESTS' ) || exit;

class Crypto {

	const PREFIX = 'fd1:';
	const CHUNK  = 8192;

	/** @var string|null Raw 32-byte master key. */
	private static $master = null;

	/** @var string Where the key came from: constant, file, database or test. */
	private static $source = '';

	/** @var string[] Raw previous keys, tried on decrypt only. */
	private static $previous = array();

	/**
	 * Inject a key (unit tests, or hosts that fetch the key from a secrets manager).
	 *
	 * @param string   $raw      32 raw bytes.
	 * @param string[] $previous Raw previous keys.
	 */
	public static function use_key( string $raw, array $previous = array() ): void {
		if ( 32 !== strlen( $raw ) ) {
			throw new \InvalidArgumentException( 'Careframe key must be 32 bytes.' );
		}
		self::$master   = $raw;
		self::$source   = 'injected';
		self::$previous = $previous;
	}

	public static function reset(): void {
		self::$master   = null;
		self::$source   = '';
		self::$previous = array();
	}

	/**
	 * Where the master key is kept. Shown in the security checklist.
	 */
	public static function source(): string {
		self::master();
		return self::$source;
	}

	public static function key_file(): string {
		return WP_CONTENT_DIR . '/careframe-key.php';
	}

	private static function decode_key( $encoded ): ?string {
		if ( ! is_string( $encoded ) || '' === $encoded ) {
			return null;
		}
		$raw = base64_decode( $encoded, true );
		return ( false !== $raw && 32 === strlen( $raw ) ) ? $raw : null;
	}

	/**
	 * Resolve the master key: wp-config constant, then key file, then (weakest) the database.
	 */
	private static function master(): string {
		if ( null !== self::$master ) {
			return self::$master;
		}

		if ( defined( 'CAREFRAME_KEY_PREVIOUS' ) && CAREFRAME_KEY_PREVIOUS ) {
			foreach ( explode( ',', CAREFRAME_KEY_PREVIOUS ) as $encoded ) {
				$raw = self::decode_key( trim( $encoded ) );
				if ( null !== $raw ) {
					self::$previous[] = $raw;
				}
			}
		}

		if ( defined( 'CAREFRAME_KEY' ) ) {
			$raw = self::decode_key( CAREFRAME_KEY );
			if ( null !== $raw ) {
				self::$source = 'constant';
				self::$master = $raw;
				return $raw;
			}
		}

		$file = self::key_file();
		if ( is_readable( $file ) ) {
			$raw = self::decode_key( include $file );
			if ( null !== $raw ) {
				self::$source = 'file';
				self::$master = $raw;
				return $raw;
			}
		}

		// A key already in the database must keep working, or existing data becomes unreadable.
		$stored = self::decode_key( get_option( 'fdk_key' ) );
		if ( null !== $stored ) {
			self::$source = 'database';
			self::$master = $stored;
			return $stored;
		}

		$raw     = random_bytes( 32 );
		$encoded = base64_encode( $raw );
		$php     = "<?php\n// Careframe encryption key. Encrypted submissions cannot be read without it.\n// Back it up separately from the database. Do not commit it to version control.\nreturn '" . $encoded . "';\n";

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( ! file_exists( $file ) && is_writable( dirname( $file ) ) && false !== @file_put_contents( $file, $php, LOCK_EX ) ) {
			@chmod( $file, 0600 );
			self::$source = 'file';
		} else {
			add_option( 'fdk_key', $encoded, '', false );
			self::$source = 'database';
		}

		self::$master = $raw;
		return $raw;
	}

	private static function subkey( string $purpose, ?string $master = null ): string {
		return sodium_crypto_generichash( 'fdk:' . $purpose, $master ?? self::master(), SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Encrypt a string. Returns an ASCII blob safe for TEXT columns and options.
	 */
	public static function seal( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::subkey( 'data' ) ) );
	}

	/**
	 * Decrypt a blob produced by seal(). Null when the blob is malformed, tampered with or sealed
	 * under a key this site no longer has.
	 */
	public static function open( $blob ): ?string {
		if ( ! is_string( $blob ) || 0 !== strpos( $blob, self::PREFIX ) ) {
			return null;
		}
		$raw = base64_decode( substr( $blob, strlen( self::PREFIX ) ), true );
		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

		$masters = array_merge( array( self::master() ), self::$previous );
		foreach ( $masters as $master ) {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, self::subkey( 'data', $master ) );
			if ( false !== $plain ) {
				return $plain;
			}
		}
		return null;
	}

	public static function seal_json( $value ): string {
		return self::seal( (string) wp_json_encode( $value ) );
	}

	public static function open_json( $blob, $default = array() ) {
		$plain = self::open( $blob );
		if ( null === $plain ) {
			return $default;
		}
		$value = json_decode( $plain, true );
		return null === $value ? $default : $value;
	}

	public static function is_sealed( $value ): bool {
		return is_string( $value ) && 0 === strpos( $value, self::PREFIX );
	}

	/**
	 * Keyed hash for lookups (e-mail, IP, tokens) without storing the value itself.
	 */
	public static function hmac( string $value, string $purpose = 'index' ): string {
		return hash_hmac( 'sha256', $value, self::subkey( 'hmac:' . $purpose ) );
	}

	/**
	 * Encrypt a file in chunks with secretstream. The source is left in place.
	 */
	public static function encrypt_file( string $source, string $dest ): bool {
		$in  = @fopen( $source, 'rb' );
		$out = @fopen( $dest, 'wb' );
		if ( ! $in || ! $out ) {
			return false;
		}
		list( $state, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( self::subkey( 'files' ) );
		fwrite( $out, $header );
		$size = (int) filesize( $source );
		$read = 0;
		do {
			$chunk = (string) fread( $in, self::CHUNK );
			$read += strlen( $chunk );
			$last  = $read >= $size || feof( $in );
			$tag   = $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
			fwrite( $out, sodium_crypto_secretstream_xchacha20poly1305_push( $state, $chunk, '', $tag ) );
		} while ( ! $last );
		fclose( $in );
		fclose( $out );
		return true;
	}

	/**
	 * Decrypt a file produced by encrypt_file(), handing each plaintext chunk to $emit.
	 * Returns false if the file is truncated or was modified.
	 */
	public static function decrypt_file( string $path, callable $emit ): bool {
		$in = @fopen( $path, 'rb' );
		if ( ! $in ) {
			return false;
		}
		$header = fread( $in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES );
		if ( false === $header || SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES !== strlen( $header ) ) {
			fclose( $in );
			return false;
		}

		$masters = array_merge( array( self::master() ), self::$previous );
		$start   = ftell( $in );
		foreach ( $masters as $master ) {
			fseek( $in, $start );
			$state    = sodium_crypto_secretstream_xchacha20poly1305_init_pull( $header, self::subkey( 'files', $master ) );
			$chunks   = array();
			$finished = false;
			$failed   = false;
			while ( ! feof( $in ) ) {
				$chunk = fread( $in, self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES );
				if ( false === $chunk || '' === $chunk ) {
					break;
				}
				$result = sodium_crypto_secretstream_xchacha20poly1305_pull( $state, $chunk );
				if ( false === $result ) {
					$failed = true;
					break;
				}
				$chunks[] = $result[0];
				if ( SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $result[1] ) {
					$finished = true;
					break;
				}
			}
			if ( ! $failed && $finished ) {
				fclose( $in );
				// Emit only after the whole stream authenticated, so a tampered file yields nothing.
				foreach ( $chunks as $plain ) {
					$emit( $plain );
				}
				return true;
			}
		}
		fclose( $in );
		return false;
	}

	/**
	 * URL-safe random token.
	 */
	public static function token( int $bytes = 32 ): string {
		return rtrim( strtr( base64_encode( random_bytes( $bytes ) ), '+/', '-_' ), '=' );
	}
}
