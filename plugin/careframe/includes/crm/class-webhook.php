<?php
/**
 * Signed webhook: one JSON POST per event. Works with Zapier, Make, n8n or any endpoint.
 *
 * @package Careframe
 */

namespace Careframe\Crm;

use Careframe\Crypto;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Webhook implements Connector {

	const SECRET_PREFIX = 'cfwh_';

	public function id(): string {
		return 'webhook';
	}

	public function label(): string {
		return __( 'Signed webhook', 'careframe' );
	}

	public function is_enabled(): bool {
		return (bool) Settings::get( 'crm_webhook_enabled', 0 ) && self::is_allowed_url( (string) Settings::get( 'crm_webhook_url', '' ) );
	}

	/**
	 * Only https, except plain http to this machine for local testing.
	 */
	public static function is_allowed_url( string $url ): bool {
		$parts = parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );
		if ( 'https' === $scheme ) {
			return true;
		}
		return 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1' ), true );
	}

	/**
	 * The signing secret, created on first use.
	 */
	public static function secret( bool $create = true ): string {
		$secret = (string) Settings::get( 'crm_webhook_secret', '' );
		if ( '' === $secret && $create ) {
			$secret = self::regenerate_secret();
		}
		return $secret;
	}

	public static function regenerate_secret(): string {
		$secret = self::SECRET_PREFIX . Crypto::token( 32 );
		Settings::update( array( 'crm_webhook_secret' => $secret ) );
		return $secret;
	}

	/**
	 * The secret with everything but the last four characters hidden.
	 */
	public static function masked_secret(): string {
		$secret = self::secret( false );
		if ( '' === $secret ) {
			return '';
		}
		return self::SECRET_PREFIX . str_repeat( '•', 12 ) . substr( $secret, -4 );
	}

	public function deliver( array $envelope ): array {
		$url = trim( (string) Settings::get( 'crm_webhook_url', '' ) );
		if ( ! self::is_allowed_url( $url ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'error' => __( 'No valid webhook URL is set (https is required).', 'careframe' ),
				'retry' => false,
			);
		}

		// Connector-specific maps never travel to a generic endpoint.
		unset( $envelope['hubspot'] );

		// An empty set must reach the receiver as {} and not [].
		foreach ( array( 'fields', 'context' ) as $key ) {
			if ( ! isset( $envelope[ $key ] ) || ! is_array( $envelope[ $key ] ) || ! $envelope[ $key ] ) {
				$envelope[ $key ] = new \stdClass();
			}
		}

		$body      = (string) wp_json_encode( $envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$timestamp = time();
		$agent     = 'Careframe/' . ( defined( 'CAREFRAME_VERSION' ) ? CAREFRAME_VERSION : '0' );

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'blocking'    => true,
				'user-agent'  => $agent,
				'headers'     => array(
					'Content-Type'          => 'application/json; charset=utf-8',
					'X-Careframe-Signature' => Signature::sign( self::secret(), $body, $timestamp ),
					'X-Careframe-Event'     => isset( $envelope['event'] ) ? (string) $envelope['event'] : '',
					'X-Careframe-Delivery'  => isset( $envelope['id'] ) ? (string) $envelope['id'] : '',
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				/* translators: %s: technical connection error. */
				'error' => mb_substr( sprintf( __( 'Could not connect: %s', 'careframe' ), $response->get_error_message() ), 0, 250 ),
				'retry' => true,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return array(
				'ok'    => true,
				'code'  => $code,
				'error' => '',
				'retry' => false,
			);
		}

		// The response body is never stored: an endpoint may echo what it received.
		return array(
			'ok'    => false,
			'code'  => $code,
			/* translators: %d: HTTP status code. */
			'error' => sprintf( __( 'The endpoint answered HTTP %d.', 'careframe' ), $code ),
			'retry' => in_array( $code, array( 408, 429 ), true ) || $code >= 500,
		);
	}
}
