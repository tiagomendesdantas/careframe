<?php
/**
 * Fixed-window rate limiting keyed by a hash of the visitor address. No IP is stored.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Rate_Limiter {

	public static function client_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Sites behind a trusted proxy can return the real client address here.
		 */
		$ip = (string) apply_filters( 'careframe_client_ip', $ip );
		return Crypto::hmac( $ip, 'ip' );
	}

	/**
	 * Count one hit and report whether the caller is still within the limit.
	 *
	 * @param string $bucket What is being limited, for example "form:12".
	 * @param int    $limit  Hits allowed per window. 0 disables the limit.
	 * @param int    $window Window length in seconds.
	 */
	public static function allow( string $bucket, int $limit, int $window = HOUR_IN_SECONDS ): bool {
		if ( $limit <= 0 ) {
			return true;
		}
		$key   = 'fdk_rl_' . substr( md5( $bucket . '|' . self::client_hash() ), 0, 24 );
		$state = get_transient( $key );
		if ( ! is_array( $state ) || $state['until'] < time() ) {
			$state = array(
				'count' => 0,
				'until' => time() + $window,
			);
		}
		++$state['count'];
		set_transient( $key, $state, max( 1, $state['until'] - time() ) );
		return $state['count'] <= $limit;
	}
}
