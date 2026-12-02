<?php
/**
 * Webhook signatures. Pure PHP, no WordPress calls, so the receiving side can copy it as is.
 *
 * Header format: t=<unix timestamp>,v1=<hex HMAC-SHA256 of "<timestamp>.<raw body>">
 *
 * @package Careframe
 */

namespace Careframe\Crm;

defined( 'ABSPATH' ) || exit;

class Signature {

	/**
	 * Build the signature header value for a request body.
	 */
	public static function sign( string $secret, string $body, int $timestamp ): string {
		return 't=' . $timestamp . ',v1=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
	}

	/**
	 * Check a signature header against the raw request body.
	 *
	 * False when the header is malformed, the secret is empty, the body or secret differ, or the
	 * timestamp is more than $tolerance seconds away from $now in either direction.
	 *
	 * @param string   $secret    Shared signing secret.
	 * @param string   $body      Raw request body, exactly as received.
	 * @param string   $header    Value of the X-Careframe-Signature header.
	 * @param int      $tolerance Allowed clock difference in seconds.
	 * @param int|null $now       Current unix time; defaults to time().
	 */
	public static function verify( string $secret, string $body, string $header, int $tolerance = 300, ?int $now = null ): bool {
		if ( '' === $secret ) {
			return false;
		}

		$timestamp  = null;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] && null === $timestamp && 1 === preg_match( '/^[0-9]{1,12}$/', $pair[1] ) ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] && 1 === preg_match( '/^[0-9a-f]{64}$/', $pair[1] ) ) {
				$signatures[] = $pair[1];
			}
		}
		if ( null === $timestamp || ! $signatures ) {
			return false;
		}

		$now = null === $now ? time() : $now;
		if ( abs( $now - $timestamp ) > $tolerance ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
		$valid    = false;
		foreach ( $signatures as $signature ) {
			// No early exit: every candidate is compared in constant time.
			$valid = hash_equals( $expected, $signature ) || $valid;
		}
		return $valid;
	}
}
