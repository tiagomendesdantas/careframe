<?php
/**
 * Receives form submissions.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

use Careframe\Audit;
use Careframe\Crm\Dispatcher;
use Careframe\Mailer;
use Careframe\Rate_Limiter;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Handler {

	const TOKEN_MAX_AGE = DAY_IN_SECONDS;

	public static function routes(): void {
		register_rest_route(
			'careframe/v1',
			'/forms/(?P<id>\d+)/token',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'token' ),
			)
		);
		register_rest_route(
			'careframe/v1',
			'/forms/(?P<id>\d+)/submit',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'submit' ),
			)
		);
	}

	public static function token( \WP_REST_Request $request ) {
		$form = Forms::find( (int) $request['id'] );
		if ( ! $form ) {
			return new \WP_Error( 'fd_not_found', __( 'Form not found.', 'careframe' ), array( 'status' => 404 ) );
		}
		$response = rest_ensure_response( array( 'token' => Forms::token( $form->ID ) ) );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}

	private static function fail( string $code, string $message, int $status, array $errors = array() ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array(
				'status' => $status,
				'errors' => $errors,
			)
		);
	}

	public static function submit( \WP_REST_Request $request ) {
		$form = Forms::find( (int) $request['id'] );
		if ( ! $form ) {
			return self::fail( 'fd_not_found', __( 'Form not found.', 'careframe' ), 404 );
		}
		$schema   = Forms::schema( $form->ID );
		$settings = $schema['settings'];
		$success  = array(
			'ok'      => true,
			'title'   => $settings['success_title'],
			'message' => $settings['success_message'],
		);

		// A filled honeypot gets a normal-looking answer and nothing is stored.
		if ( '' !== trim( (string) $request->get_param( 'fd_website' ) ) ) {
			return rest_ensure_response( $success );
		}

		$age = Forms::token_age( $form->ID, (string) $request->get_param( 'fd_token' ) );
		if ( $age < 0 || $age > self::TOKEN_MAX_AGE ) {
			return self::fail( 'fd_token', __( 'This form expired. Reload the page and try again.', 'careframe' ), 400 );
		}
		if ( $age < (int) Settings::get( 'min_fill_seconds', 3 ) ) {
			return self::fail( 'fd_too_fast', __( 'That was quick. Please wait a moment and send again.', 'careframe' ), 429 );
		}
		if ( ! Rate_Limiter::allow( 'form:' . $form->ID, (int) Settings::get( 'rate_limit_per_hour', 6 ) ) ) {
			return self::fail( 'fd_rate', __( 'Too many submissions from this connection. Please try again later, or call us.', 'careframe' ), 429 );
		}
		if ( ! self::turnstile_ok( (string) $request->get_param( 'cf-turnstile-response' ) ) ) {
			return self::fail( 'fd_challenge', __( 'The security check did not pass. Please try again.', 'careframe' ), 400 );
		}

		$input = $request->get_param( 'f' );
		$input = is_array( $input ) ? wp_unslash( $input ) : array();
		$files = self::files( $request->get_file_params() );

		$result = Schema::validate( $schema, $input, $files, Uploads::limits() );
		$errors = $result['errors'];
		if ( '' !== $settings['consent_text'] && empty( $request->get_param( 'fd_consent' ) ) ) {
			$errors['fd_consent'] = __( 'Please confirm to continue.', 'careframe' );
		}
		if ( $errors ) {
			return self::fail( 'fd_invalid', __( 'Some answers need attention.', 'careframe' ), 422, $errors );
		}

		$values  = $result['values'];
		$entries = Schema::entries( $schema, $values );
		$email   = Schema::role_value( $schema, $values, 'email' );

		$id = Submissions::create(
			$form->ID,
			$form->post_name,
			$entries,
			array(
				'email'          => $email,
				'consent_text'   => $settings['consent_text'],
				'retention_days' => $settings['retention_days'],
				'status'         => (string) array_key_first( Schema::statuses( $schema ) ),
			)
		);
		if ( ! $id ) {
			return self::fail( 'fd_store', __( 'We could not save your answers. Please try again, or call us.', 'careframe' ), 500 );
		}

		foreach ( $schema['fields'] as $field ) {
			if ( 'file' !== $field['type'] || empty( $values[ $field['key'] ] ) ) {
				continue;
			}
			foreach ( $values[ $field['key'] ] as $index ) {
				if ( isset( $files[ $field['key'] ][ $index ] ) ) {
					Uploads::store( $files[ $field['key'] ][ $index ], $id, $field['key'] );
				}
			}
		}

		Audit::log( 'submission', $id, 'created' );
		self::notify_staff( $form, $settings, $id );
		if ( $settings['confirmation'] && '' !== $email ) {
			self::acknowledge( $form, $settings, $email );
		}

		if ( $settings['crm'] ) {
			$payload            = Schema::crm_payload( $schema, $values );
			$payload['context'] = array(
				'form'     => get_the_title( $form ),
				'form_key' => $form->post_name,
			);
			Dispatcher::enqueue( 'submission.created', 'submission', $id, $payload );
		}

		/**
		 * A submission was stored.
		 *
		 * @param int   $id      Submission ID.
		 * @param int   $form_id Form post ID.
		 * @param array $public  Non-sensitive entries (key => [ label, value ]).
		 */
		do_action( 'careframe_submission_created', $id, $form->ID, $entries['public'] );

		return rest_ensure_response( $success );
	}

	/**
	 * PHP's nested upload array (f[name][key][i]) as key => list of files.
	 */
	private static function files( array $params ): array {
		$out = array();
		if ( empty( $params['f']['name'] ) || ! is_array( $params['f']['name'] ) ) {
			return $out;
		}
		foreach ( $params['f']['name'] as $key => $names ) {
			$key = Schema::key( (string) $key );
			foreach ( (array) $names as $index => $name ) {
				$out[ $key ][] = array(
					'name'     => (string) $name,
					'type'     => (string) ( ( (array) $params['f']['type'][ $key ] )[ $index ] ?? '' ),
					'tmp_name' => (string) ( ( (array) $params['f']['tmp_name'][ $key ] )[ $index ] ?? '' ),
					'error'    => (int) ( ( (array) $params['f']['error'][ $key ] )[ $index ] ?? 4 ),
					'size'     => (int) ( ( (array) $params['f']['size'][ $key ] )[ $index ] ?? 0 ),
				);
			}
		}
		return $out;
	}

	private static function turnstile_ok( string $response ): bool {
		$secret = (string) Settings::get( 'turnstile_secret', '' );
		if ( '' === $secret || '' === (string) Settings::get( 'turnstile_site_key', '' ) ) {
			return true;
		}
		if ( '' === $response ) {
			return false;
		}
		$result = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			array(
				'timeout' => 8,
				'body'    => array(
					'secret'   => $secret,
					'response' => $response,
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			// Cloudflare unreachable: the other checks still stand, so do not lock real people out.
			return true;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $result ), true );
		return ! empty( $body['success'] );
	}

	/**
	 * Staff get a pointer to the dashboard. No answer ever travels by e-mail.
	 */
	private static function notify_staff( \WP_Post $form, array $settings, int $id ): void {
		$to = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) $settings['notify_emails'] ) ) );
		$to = $to ? $to : Settings::notify_emails();

		$title = get_the_title( $form );
		$url   = admin_url( 'admin.php?page=careframe-inbox&submission=' . $id );
		$body  = '<p style="margin:0 0 12px">' . esc_html(
			sprintf(
				/* translators: 1: form name, 2: date and time. */
				__( 'A new "%1$s" submission arrived on %2$s.', 'careframe' ),
				$title,
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
			)
		) . '</p>';
		$body .= '<p style="margin:0 0 12px;color:#6b7280">' . esc_html__( 'For privacy, the answers are not included in this email. Sign in to read them.', 'careframe' ) . '</p>';
		$body .= Mailer::button( $url, __( 'Open in the inbox', 'careframe' ) );

		/* translators: %s: form name. */
		Mailer::send( $to, sprintf( __( 'New submission: %s', 'careframe' ), $title ), $body );
	}

	/**
	 * The person who submitted gets an acknowledgement that discloses nothing they typed.
	 */
	private static function acknowledge( \WP_Post $form, array $settings, string $email ): void {
		$name  = (string) Settings::get( 'business_name', get_bloginfo( 'name' ) );
		$body  = '<p style="margin:0 0 12px;font-size:18px;font-weight:600">' . esc_html( $settings['success_title'] ) . '</p>';
		$body .= '<p style="margin:0 0 12px">' . nl2br( esc_html( $settings['success_message'] ) ) . '</p>';
		$phone = (string) Settings::get( 'phone', '' );
		if ( '' !== $phone ) {
			/* translators: %s: phone number. */
			$body .= '<p style="margin:0;color:#6b7280">' . esc_html( sprintf( __( 'Questions? Call us on %s.', 'careframe' ), $phone ) ) . '</p>';
		}
		/* translators: %s: organisation name. */
		Mailer::send( $email, sprintf( __( 'We received your submission — %s', 'careframe' ), $name ), $body );
	}
}
