<?php
/**
 * HubSpot: create or update a contact by e-mail address. Beta: written against the public API
 * reference and exercised with simulated responses, not yet against a live HubSpot account.
 *
 * API facts, read on 2026-12-02:
 * - Endpoint: POST https://api.hubapi.com/crm/objects/2026-09/contacts/batch/upsert with
 *   { "inputs": [ { "id": "<email>", "idProperty": "email", "properties": { … } } ] } and
 *   "Authorization: Bearer <token>".
 *   https://developers.hubspot.com/docs/api-reference/latest/crm/objects/contacts/guide ("Upsert contacts")
 *   https://developers.hubspot.com/docs/api-reference/latest/crm/objects/contacts/batch/upsert-contacts
 * - The older /crm/v3/ path still answers, but numbered versions lose support in September 2027.
 *   https://developers.hubspot.com/changelog/legacy-apis-and-legacy-apps-whats-going-unsupported-and-when
 * - Token: a service key (Development > Keys > Service keys) with the crm.objects.contacts.write
 *   scope, sent as a Bearer token. Legacy private apps can no longer be created since 2026-10-26;
 *   tokens of existing ones keep working.
 *   https://developers.hubspot.com/docs/apps/developer-platform/build-apps/authentication/account-service-keys
 *   https://developers.hubspot.com/changelog/legacy-private-app-creation-sunset
 * - Errors: 429 over the rate limit (100 requests per 10 seconds per app on Free and Starter),
 *   423 record locked (wait at least 2 seconds), 477 account migration, 502/504 time-outs: retry.
 *   401 invalid token, 403 missing scope, 400 invalid property: do not retry.
 *   https://developers.hubspot.com/docs/api-reference/error-handling
 *   https://developers.hubspot.com/docs/developer-tooling/platform/usage-guidelines
 *
 * @package Careframe
 */

namespace Careframe\Crm;

use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Hubspot implements Connector {

	const ENDPOINT = 'https://api.hubapi.com/crm/objects/2026-09/contacts/batch/upsert';

	public function id(): string {
		return 'hubspot';
	}

	public function label(): string {
		return __( 'HubSpot (beta)', 'careframe' );
	}

	public function is_enabled(): bool {
		return (bool) Settings::get( 'crm_hubspot_enabled', 0 ) && '' !== (string) Settings::get( 'crm_hubspot_token', '' );
	}

	/**
	 * The contact properties sent for an envelope: name and phone from the contact block, plus the
	 * properties the form owner mapped explicitly. Form answers are never copied wholesale.
	 *
	 * @return array<string,string>
	 */
	public static function properties( array $envelope ): array {
		$contact    = isset( $envelope['contact'] ) && is_array( $envelope['contact'] ) ? $envelope['contact'] : array();
		$properties = array();

		$name = isset( $contact['name'] ) ? trim( preg_replace( '/\s+/u', ' ', (string) $contact['name'] ) ) : '';
		if ( '' !== $name ) {
			$words = explode( ' ', $name );
			if ( count( $words ) > 1 ) {
				$properties['lastname'] = (string) array_pop( $words );
			}
			$properties['firstname'] = implode( ' ', $words );
		}

		$phone = isset( $contact['phone'] ) ? trim( (string) $contact['phone'] ) : '';
		if ( '' !== $phone ) {
			$properties['phone'] = $phone;
		}

		$mapped = isset( $envelope['hubspot'] ) && is_array( $envelope['hubspot'] ) ? $envelope['hubspot'] : array();
		foreach ( $mapped as $property => $value ) {
			$property = preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $property ) );
			// The e-mail address is the record identifier and is not set through a property.
			if ( '' === $property || 'email' === $property ) {
				continue;
			}
			if ( is_array( $value ) ) {
				// HubSpot separates the values of a multiple-choice property with semicolons.
				$value = implode( ';', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
			} elseif ( is_bool( $value ) ) {
				$value = $value ? 'true' : 'false';
			} elseif ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( '' !== $value ) {
				$properties[ $property ] = $value;
			}
		}

		return $properties;
	}

	public function deliver( array $envelope ): array {
		$token = (string) Settings::get( 'crm_hubspot_token', '' );
		if ( '' === $token ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'error' => __( 'No HubSpot token is saved.', 'careframe' ),
				'retry' => false,
			);
		}

		$email = isset( $envelope['contact']['email'] ) ? sanitize_email( (string) $envelope['contact']['email'] ) : '';
		if ( '' === $email ) {
			return array(
				'ok'      => true,
				'code'    => 0,
				'error'   => __( 'Skipped: no e-mail address to match a contact on.', 'careframe' ),
				'retry'   => false,
				'skipped' => true,
			);
		}

		$body = array(
			'inputs' => array(
				array(
					'id'         => $email,
					'idProperty' => 'email',
					// Cast so an empty set is sent as {} and not [].
					'properties' => (object) self::properties( $envelope ),
				),
			),
		);

		/**
		 * The HubSpot endpoint. Tests point this at a stand-in server.
		 */
		$endpoint = (string) apply_filters( 'careframe_hubspot_endpoint', self::ENDPOINT );

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'blocking'    => true,
				'user-agent'  => 'Careframe/' . ( defined( 'CAREFRAME_VERSION' ) ? CAREFRAME_VERSION : '0' ),
				'headers'     => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'        => (string) wp_json_encode( $body ),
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

		return array(
			'ok'    => false,
			'code'  => $code,
			'error' => self::describe_error( $code, (string) wp_remote_retrieve_body( $response ) ),
			'retry' => in_array( $code, array( 408, 423, 429, 477 ), true ) || $code >= 500,
		);
	}

	/**
	 * A log line for a failed call. HubSpot's own message can quote the e-mail address or a
	 * property value, so only its error category (a fixed keyword) is kept.
	 */
	public static function describe_error( int $code, string $response_body ): string {
		$category = '';
		$decoded  = json_decode( $response_body, true );
		if ( is_array( $decoded ) ) {
			foreach ( array( 'category', 'errorType' ) as $key ) {
				if ( isset( $decoded[ $key ] ) && is_string( $decoded[ $key ] ) && 1 === preg_match( '/^[A-Z][A-Z0-9_]{1,40}$/', $decoded[ $key ] ) ) {
					$category = $decoded[ $key ];
					break;
				}
			}
		}

		$hints = array(
			400 => __( 'HubSpot rejected a property. Check that every mapped property exists in HubSpot.', 'careframe' ),
			401 => __( 'HubSpot rejected the token.', 'careframe' ),
			403 => __( 'The token lacks the crm.objects.contacts.write scope.', 'careframe' ),
			429 => __( 'HubSpot rate limit reached.', 'careframe' ),
		);

		$line = 'HTTP ' . $code . ( '' !== $category ? ' ' . $category : '' );
		if ( isset( $hints[ $code ] ) ) {
			$line .= '. ' . $hints[ $code ];
		}
		return $line;
	}
}
