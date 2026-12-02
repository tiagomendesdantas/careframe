<?php
/**
 * Booking: REST routes, e-mails, reminders and the public manage page.
 *
 * @package Careframe
 */

namespace Careframe\Booking;

use Careframe\Assets;
use Careframe\Audit;
use Careframe\Crypto;
use Careframe\Directory\Post_Types;
use Careframe\Mailer;
use Careframe\Rate_Limiter;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Module {

	const REST_NAMESPACE = 'careframe/v1';
	const QUERY_VAR      = 'fd_appointment';
	const TOKEN_MAX_AGE  = DAY_IN_SECONDS;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'fdk_hourly', array( __CLASS__, 'send_reminders' ) );
		add_action( 'template_redirect', array( __CLASS__, 'manage_page' ), 1 );
		if ( is_admin() ) {
			\Careframe\Admin\Appointments_Page::init();
		}
	}

	/* ---------------------------------------------------------------------
	 * REST
	 * ------------------------------------------------------------------- */

	public static function routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/booking/options',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_options' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'provider' => array( 'sanitize_callback' => 'absint' ),
					'service'  => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/booking/slots',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_slots' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'provider' => array( 'sanitize_callback' => 'absint' ),
					'service'  => array( 'sanitize_callback' => 'absint' ),
					'from'     => array( 'sanitize_callback' => 'sanitize_text_field' ),
					'days'     => array( 'sanitize_callback' => 'absint' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/booking/book',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_book' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/booking/cancel',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_cancel' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Availability changes by the minute and answers are per visitor: never cache them.
	 */
	private static function respond( array $data, int $status = 200 ): \WP_REST_Response {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	private static function title( int $post_id ): string {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES, 'UTF-8' );
	}

	public static function rest_options( \WP_REST_Request $request ) {
		$provider = (int) $request->get_param( 'provider' );
		$service  = (int) $request->get_param( 'service' );

		$provider_ids = array();
		if ( $provider ) {
			if ( Appointments::is_bookable_provider( $provider ) ) {
				$provider_ids = array( $provider );
			}
		} else {
			$provider_ids = Appointments::providers();
		}

		$service_ids = $provider_ids ? Appointments::services( $provider ) : array();
		if ( $service ) {
			$service_ids = in_array( $service, $service_ids, true ) ? array( $service ) : array();
		}

		$services = array();
		foreach ( $service_ids as $id ) {
			$meta   = Post_Types::service_meta( $id );
			$offers = array();
			foreach ( $provider_ids as $pid ) {
				if ( Appointments::offers( $pid, $id ) ) {
					$offers[] = $pid;
				}
			}
			$services[] = array(
				'id'         => $id,
				'name'       => self::title( $id ),
				'duration'   => (int) $meta['duration'],
				'price_note' => $meta['price_note'],
				'summary'    => wp_trim_words( wp_strip_all_tags( get_post_field( 'post_excerpt', $id ) ), 26, '…' ),
				'providers'  => $offers,
			);
		}

		$providers = array();
		foreach ( $provider_ids as $id ) {
			if ( $service && ! Appointments::offers( $id, $service ) ) {
				continue;
			}
			$meta        = Post_Types::provider_meta( $id );
			$name        = self::title( $id );
			$providers[] = array(
				'id'          => $id,
				'name'        => $name,
				'role'        => $meta['role'],
				'credentials' => $meta['credentials'],
				'avatar'      => has_post_thumbnail( $id )
					? get_the_post_thumbnail( $id, 'thumbnail', array( 'alt' => '' ) )
					: careframe_monogram( $name, 48 ),
			);
		}

		return self::respond(
			array(
				'services'  => $services,
				'providers' => $providers,
				'timezone'  => wp_timezone_string(),
				'max_days'  => (int) Settings::get( 'booking_max_days', 60 ),
				'token'     => self::issue_token(),
			)
		);
	}

	public static function rest_slots( \WP_REST_Request $request ) {
		$provider = (int) $request->get_param( 'provider' );
		$service  = (int) $request->get_param( 'service' );
		$from     = (string) $request->get_param( 'from' );
		$days     = min( 14, max( 1, (int) ( $request->get_param( 'days' ) ?: 7 ) ) );
		$from     = Slots::is_date( $from ) ? $from : '';

		if ( $provider && ! Appointments::is_bookable_provider( $provider ) ) {
			return new \WP_Error( 'fd_invalid_provider', __( 'Online booking is not available for this choice.', 'careframe' ), array( 'status' => 400 ) );
		}
		if ( $service && ! Appointments::is_bookable_service( $service ) ) {
			return new \WP_Error( 'fd_invalid_service', __( 'This service cannot be booked online.', 'careframe' ), array( 'status' => 400 ) );
		}

		$range = Appointments::availability( $provider, $service, $from, $days );
		$open  = false;
		$out   = array();
		foreach ( $range as $day ) {
			$slots = array();
			foreach ( $day['slots'] as $slot ) {
				$slots[] = array(
					'start'    => self::iso( $slot['start'] ),
					'provider' => (int) $slot['provider'],
				);
			}
			$open  = $open || (bool) $slots;
			$out[] = array(
				'date'  => $day['date'],
				'slots' => $slots,
			);
		}

		// Nothing in this range: tell the visitor where the next opening is, if there is one.
		$next = null;
		if ( $range && ! $open ) {
			$last     = $range[ count( $range ) - 1 ]['date'];
			$max_days = (int) Settings::get( 'booking_max_days', 60 );
			$horizon  = Slots::add_days( wp_date( 'Y-m-d' ), $max_days );
			$cursor   = Slots::add_days( $last, 1 );
			while ( null === $next && $cursor <= $horizon ) {
				foreach ( Appointments::availability( $provider, $service, $cursor, 62 ) as $day ) {
					if ( $day['slots'] ) {
						$next = $day['date'];
						break;
					}
				}
				$cursor = Slots::add_days( $cursor, 62 );
			}
		}

		return self::respond(
			array(
				'timezone'       => wp_timezone_string(),
				'from'           => $range ? $range[0]['date'] : '',
				'days'           => $out,
				'next_available' => $next,
			)
		);
	}

	public static function rest_book( \WP_REST_Request $request ) {
		if ( ! Rate_Limiter::allow( 'booking', 10 ) ) {
			return new \WP_Error( 'fd_rate_limited', __( 'Too many attempts. Please try again later or contact us directly.', 'careframe' ), array( 'status' => 429 ) );
		}

		$params = $request->get_json_params();
		$params = is_array( $params ) && $params ? $params : (array) $request->get_body_params();
		$text   = static function ( string $key ) use ( $params ): string {
			return isset( $params[ $key ] ) && is_scalar( $params[ $key ] ) ? (string) $params[ $key ] : '';
		};

		// Honeypot: the field is invisible to people, so a value means a script filled it.
		if ( '' !== trim( $text( 'website' ) ) ) {
			return new \WP_Error( 'fd_rejected', __( 'Your request could not be processed.', 'careframe' ), array( 'status' => 400 ) );
		}
		$age = self::token_age( $text( 'token' ) );
		if ( $age >= 0 && $age < (int) Settings::get( 'min_fill_seconds', 3 ) ) {
			return new \WP_Error( 'fd_too_fast', __( 'That was quick. Please wait a moment and confirm again.', 'careframe' ), array( 'status' => 429 ) );
		}
		if ( ! self::check_token( $text( 'token' ) ) ) {
			return new \WP_Error( 'fd_token', __( 'This page has been open for a while. Please confirm again.', 'careframe' ), array( 'status' => 400 ) );
		}

		$name   = mb_substr( sanitize_text_field( $text( 'name' ) ), 0, 120 );
		$email  = sanitize_email( $text( 'email' ) );
		$phone  = mb_substr( sanitize_text_field( $text( 'phone' ) ), 0, 40 );
		$note   = mb_substr( sanitize_textarea_field( $text( 'note' ) ), 0, 1000 );
		$tz     = $text( 'tz' );
		$tz     = in_array( $tz, timezone_identifiers_list(), true ) ? $tz : '';
		$start  = Slots::normalise_start( $text( 'start' ) );
		$errors = array();

		if ( '' === $name ) {
			$errors['name'] = __( 'Please enter your name.', 'careframe' );
		}
		if ( '' === $email || ! is_email( $email ) ) {
			$errors['email'] = __( 'Please enter a valid e-mail address.', 'careframe' );
		}
		if ( '' !== $phone && ! preg_match( '/^[0-9+()\-.\s#xX]{5,40}$/', $phone ) ) {
			$errors['phone'] = __( 'Please enter a valid phone number, or leave it empty.', 'careframe' );
		}
		if ( null === $start ) {
			$errors['start'] = __( 'Please choose a time.', 'careframe' );
		}
		if ( $errors ) {
			return new \WP_Error(
				'fd_invalid',
				__( 'Please check the highlighted fields.', 'careframe' ),
				array(
					'status' => 422,
					'errors' => $errors,
				)
			);
		}

		$result = Appointments::book(
			array(
				'provider' => absint( $text( 'provider' ) ),
				'service'  => absint( $text( 'service' ) ),
				'start'    => $start,
				'name'     => $name,
				'email'    => $email,
				'phone'    => $phone,
				'note'     => $note,
				'tz'       => $tz,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		self::after_booked( $result['id'], $result['token'] );

		$appointment = Appointments::get( $result['id'] );
		$confirmed   = 'confirmed' === $result['status'];
		return self::respond(
			array(
				'ok'         => true,
				'id'         => $result['id'],
				'status'     => $result['status'],
				'message'    => $confirmed
					? __( 'Your appointment is confirmed.', 'careframe' )
					: __( 'We received your request and will confirm it by e-mail.', 'careframe' ),
				'start'      => self::iso( $appointment['start_utc'] ),
				'provider'   => self::title( $result['provider_id'] ),
				'service'    => $appointment['service_id'] ? self::title( $appointment['service_id'] ) : '',
				'manage_url' => self::manage_url( $result['id'], $result['token'] ),
			),
			201
		);
	}

	public static function rest_cancel( \WP_REST_Request $request ) {
		if ( ! Rate_Limiter::allow( 'booking-cancel', 30 ) ) {
			return new \WP_Error( 'fd_rate_limited', __( 'Too many attempts. Please try again later or contact us directly.', 'careframe' ), array( 'status' => 429 ) );
		}
		$params = $request->get_json_params();
		$params = is_array( $params ) && $params ? $params : (array) $request->get_body_params();
		$id     = isset( $params['id'] ) ? absint( $params['id'] ) : 0;
		$token  = isset( $params['token'] ) && is_string( $params['token'] ) ? $params['token'] : '';

		if ( ! Appointments::verify_token( $id, $token ) ) {
			return new \WP_Error( 'fd_not_found', __( 'Appointment not found.', 'careframe' ), array( 'status' => 404 ) );
		}
		$result = self::cancel_appointment( $id, 'client' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::respond(
			array(
				'ok'      => true,
				'message' => __( 'Your appointment was cancelled.', 'careframe' ),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Anti-spam token: a signed timestamp handed out with the booking options
	 * ------------------------------------------------------------------- */

	public static function issue_token(): string {
		$time = (string) time();
		return $time . '.' . Crypto::hmac( 'booking|' . $time, 'booking-token' );
	}

	/**
	 * Valid when signed by this site, older than the minimum fill time and younger than a day.
	 */
	public static function check_token( string $token ): bool {
		$age = self::token_age( $token );
		return $age >= (int) Settings::get( 'min_fill_seconds', 3 ) && $age <= self::TOKEN_MAX_AGE;
	}

	/**
	 * Seconds since the token was issued, or -1 when it is forged or malformed.
	 */
	public static function token_age( string $token ): int {
		if ( ! preg_match( '/^(\d{9,12})\.([a-f0-9]{64})$/', $token, $m ) ) {
			return -1;
		}
		if ( ! hash_equals( Crypto::hmac( 'booking|' . $m[1], 'booking-token' ), $m[2] ) ) {
			return -1;
		}
		$age = time() - (int) $m[1];
		return $age < 0 ? -1 : $age;
	}

	/* ---------------------------------------------------------------------
	 * After a booking or a cancellation
	 * ------------------------------------------------------------------- */

	public static function manage_url( int $id, string $token ): string {
		return add_query_arg( self::QUERY_VAR, $id . '.' . $token, home_url( '/' ) );
	}

	public static function iso( string $utc ): string {
		return str_replace( ' ', 'T', $utc ) . 'Z';
	}

	/**
	 * "Monday, December 7, 2026 at 2:00 pm (EST)" in the given timezone (site timezone by default).
	 */
	public static function format_when( string $start_utc, string $tz_name = '' ): string {
		$tz = wp_timezone();
		if ( '' !== $tz_name ) {
			try {
				$tz = new \DateTimeZone( $tz_name );
			} catch ( \Exception $e ) {
				$tz = wp_timezone();
			}
		}
		$ts   = (int) Slots::timestamp( $start_utc );
		$abbr = wp_date( 'T', $ts, $tz );
		if ( preg_match( '/^[+-]\d/', $abbr ) ) {
			$abbr = 'UTC' . $abbr;
		}
		return sprintf(
			/* translators: 1: date, 2: time, 3: timezone abbreviation. */
			__( '%1$s at %2$s (%3$s)', 'careframe' ),
			wp_date( 'l, ' . get_option( 'date_format', 'F j, Y' ), $ts, $tz ),
			wp_date( get_option( 'time_format', 'g:i a' ), $ts, $tz ),
			$abbr
		);
	}

	/**
	 * Names and times for one appointment, used by e-mails, the manage page and the staff screen.
	 *
	 * @param array $appointment From Appointments::get( $id, true ).
	 * @return array<string,string>
	 */
	public static function describe( array $appointment ): array {
		$provider = self::title( $appointment['provider_id'] );
		$service  = $appointment['service_id'] ? self::title( $appointment['service_id'] ) : '';
		$meta     = Post_Types::provider_meta( $appointment['provider_id'] );
		$site     = self::format_when( $appointment['start_utc'] );
		$client   = '' !== $appointment['client_tz'] ? self::format_when( $appointment['start_utc'], $appointment['client_tz'] ) : $site;
		return array(
			'provider'    => $provider,
			'service'     => $service,
			'location'    => $meta['location'],
			'when_site'   => $site,
			'when_client' => $client,
		);
	}

	/**
	 * Rows of a small details table for e-mails.
	 */
	private static function details_html( array $rows ): string {
		$html = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:16px 0;border-collapse:collapse">';
		foreach ( $rows as $label => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$html .= sprintf(
				'<tr><td style="padding:6px 16px 6px 0;color:#56616f;vertical-align:top">%s</td><td style="padding:6px 0;font-weight:600">%s</td></tr>',
				esc_html( $label ),
				esc_html( $value )
			);
		}
		return $html . '</table>';
	}

	private static function client_rows( array $info ): array {
		$rows = array();
		/**
		 * A service name can itself be sensitive ("Addiction intake"). Return false to leave it out
		 * of the e-mails sent to clients.
		 */
		if ( apply_filters( 'careframe_booking_email_include_service', true ) ) {
			$rows[ careframe_term( 'service_singular' ) ] = $info['service'];
		}
		$rows[ __( 'With', 'careframe' ) ]  = $info['provider'];
		$rows[ __( 'When', 'careframe' ) ]  = $info['when_client'];
		$rows[ __( 'Where', 'careframe' ) ] = $info['location'];
		return $rows;
	}

	private static function admin_url_for( int $id ): string {
		return admin_url( 'admin.php?page=' . \Careframe\Admin\Appointments_Page::SLUG . '&appointment=' . $id );
	}

	/**
	 * E-mails, audit trail, hooks and CRM for a new appointment.
	 */
	public static function after_booked( int $id, string $token ): void {
		$appointment = Appointments::get( $id, true );
		if ( ! $appointment ) {
			return;
		}
		$info      = self::describe( $appointment );
		$client    = $appointment['client'];
		$confirmed = 'confirmed' === $appointment['status'];
		$business  = (string) Settings::get( 'business_name', get_bloginfo( 'name' ) );

		Audit::log( 'appointment', $id, 'booked' );

		// To the client: what they booked and how to cancel it.
		$body  = '<p>' . sprintf(
			/* translators: %s: client name. */
			esc_html__( 'Hello %s,', 'careframe' ),
			esc_html( $client['name'] )
		) . '</p>';
		$body .= '<p>' . ( $confirmed
			? esc_html__( 'Your appointment is confirmed.', 'careframe' )
			: esc_html__( 'We received your appointment request. We will e-mail you as soon as it is confirmed.', 'careframe' ) ) . '</p>';
		$body .= self::details_html( self::client_rows( $info ) );
		$body .= Mailer::button( self::manage_url( $id, $token ), __( 'Manage or cancel', 'careframe' ) );
		$body .= '<p style="color:#56616f">' . esc_html__( 'To change the time, cancel this appointment and book a new one.', 'careframe' ) . '</p>';

		$ics = Mailer::ics(
			array(
				'uid'         => 'appointment-' . $id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
				'start_utc'   => $appointment['start_utc'],
				'end_utc'     => $appointment['end_utc'],
				/* translators: 1: business name, 2: provider name. */
				'summary'     => sprintf( __( '%1$s: appointment with %2$s', 'careframe' ), $business, $info['provider'] ),
				'description' => sprintf(
					/* translators: %s: link to manage the appointment. */
					__( 'Manage or cancel: %s', 'careframe' ),
					self::manage_url( $id, $token )
				),
			)
		);
		Mailer::send(
			$client['email'],
			$confirmed
				/* translators: %s: date and time. */
				? sprintf( __( 'Appointment confirmed: %s', 'careframe' ), $info['when_client'] )
				: __( 'We received your appointment request', 'careframe' ),
			$body,
			array( $ics )
		);
		if ( file_exists( $ics ) ) {
			wp_delete_file( $ics );
		}

		// To staff: that something was booked, never who booked it or why.
		$staff  = '<p>' . esc_html__( 'A new appointment was booked on the website.', 'careframe' ) . '</p>';
		$staff .= self::details_html(
			array(
				careframe_term( 'provider_singular' ) => $info['provider'],
				careframe_term( 'service_singular' )  => $info['service'],
				__( 'When', 'careframe' )             => $info['when_site'],
				__( 'Status', 'careframe' )           => Appointments::status_label( $appointment['status'] ),
			)
		);
		$staff .= '<p>' . esc_html__( 'Contact details and the client\'s note are not sent by e-mail. Open the appointment to see them.', 'careframe' ) . '</p>';
		$staff .= Mailer::button( self::admin_url_for( $id ), __( 'Open appointment', 'careframe' ) );
		Mailer::send(
			Settings::notify_emails(),
			/* translators: 1: provider name, 2: date and time. */
			sprintf( __( 'New appointment: %1$s, %2$s', 'careframe' ), $info['provider'], $info['when_site'] ),
			$staff
		);

		/**
		 * Fires after an appointment was booked and its e-mails were sent.
		 *
		 * @param int $id Appointment ID.
		 */
		do_action( 'careframe_appointment_booked', $id );

		self::crm( 'appointment.booked', $appointment, $info );
	}

	/**
	 * Tell the client that staff confirmed a request that was awaiting confirmation.
	 */
	public static function notify_confirmed( int $id ): void {
		$appointment = Appointments::get( $id, true );
		if ( ! $appointment || '' === $appointment['client']['email'] ) {
			return;
		}
		$info  = self::describe( $appointment );
		$body  = '<p>' . sprintf(
			/* translators: %s: client name. */
			esc_html__( 'Hello %s,', 'careframe' ),
			esc_html( $appointment['client']['name'] )
		) . '</p>';
		$body .= '<p>' . esc_html__( 'Your appointment is confirmed.', 'careframe' ) . '</p>';
		$body .= self::details_html( self::client_rows( $info ) );
		if ( '' !== $appointment['manage_token'] ) {
			$body .= Mailer::button( self::manage_url( $id, $appointment['manage_token'] ), __( 'Manage or cancel', 'careframe' ) );
		}
		Mailer::send(
			$appointment['client']['email'],
			/* translators: %s: date and time. */
			sprintf( __( 'Appointment confirmed: %s', 'careframe' ), $info['when_client'] ),
			$body
		);
	}

	/**
	 * Cancel an appointment and do everything that follows from it.
	 *
	 * @param string $by "client" or "staff".
	 * @return true|\WP_Error
	 */
	public static function cancel_appointment( int $id, string $by = 'client' ) {
		$result = Appointments::cancel( $id, $by );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$appointment = Appointments::get( $id, true );
		$info        = self::describe( $appointment );
		$client      = $appointment['client'];

		Audit::log( 'appointment', $id, 'cancelled', 'staff' === $by ? 'staff' : 'client' );

		if ( '' !== $client['email'] ) {
			$body  = '<p>' . sprintf(
				/* translators: %s: client name. */
				esc_html__( 'Hello %s,', 'careframe' ),
				esc_html( $client['name'] )
			) . '</p>';
			$body .= '<p>' . esc_html__( 'This appointment was cancelled:', 'careframe' ) . '</p>';
			$body .= self::details_html( self::client_rows( $info ) );
			$body .= '<p>' . esc_html__( 'You can book a new time on our website whenever you are ready.', 'careframe' ) . '</p>';
			Mailer::send(
				$client['email'],
				/* translators: %s: date and time. */
				sprintf( __( 'Appointment cancelled: %s', 'careframe' ), $info['when_client'] ),
				$body
			);
		}

		if ( 'staff' !== $by ) {
			$staff  = '<p>' . esc_html__( 'An appointment was cancelled by the client. The time is open again.', 'careframe' ) . '</p>';
			$staff .= self::details_html(
				array(
					careframe_term( 'provider_singular' ) => $info['provider'],
					careframe_term( 'service_singular' )  => $info['service'],
					__( 'When', 'careframe' )             => $info['when_site'],
				)
			);
			$staff .= Mailer::button( self::admin_url_for( $id ), __( 'Open appointment', 'careframe' ) );
			Mailer::send(
				Settings::notify_emails(),
				/* translators: 1: provider name, 2: date and time. */
				sprintf( __( 'Appointment cancelled: %1$s, %2$s', 'careframe' ), $info['provider'], $info['when_site'] ),
				$staff
			);
		}

		/**
		 * Fires after an appointment was cancelled.
		 *
		 * @param int    $id Appointment ID.
		 * @param string $by "client" or "staff".
		 */
		do_action( 'careframe_appointment_cancelled', $id, $by );

		self::crm( 'appointment.cancelled', $appointment, $info );
		return true;
	}

	/**
	 * Hand the appointment to the CRM queue. The client's note never leaves the site.
	 */
	private static function crm( string $event, array $appointment, array $info ): void {
		if ( ! class_exists( '\\Careframe\\Crm\\Dispatcher' ) ) {
			return;
		}
		\Careframe\Crm\Dispatcher::enqueue(
			$event,
			'appointment',
			(int) $appointment['id'],
			array(
				'contact' => array(
					'email' => $appointment['client']['email'],
					'name'  => $appointment['client']['name'],
					'phone' => $appointment['client']['phone'],
				),
				'fields'  => array(),
				'context' => array(
					'provider' => $info['provider'],
					'service'  => $info['service'],
					'start'    => self::iso( $appointment['start_utc'] ),
					'status'   => $appointment['status'],
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Reminders
	 * ------------------------------------------------------------------- */

	public static function send_reminders(): void {
		$hours = (float) Settings::get( 'booking_reminder_hours', 24 );
		foreach ( Appointments::due_reminders( $hours ) as $appointment ) {
			// Mark first: a mail failure must not turn into a reminder every hour.
			Appointments::mark_reminded( $appointment['id'] );
			if ( '' === $appointment['client']['email'] ) {
				continue;
			}
			$info  = self::describe( $appointment );
			$body  = '<p>' . sprintf(
				/* translators: %s: client name. */
				esc_html__( 'Hello %s,', 'careframe' ),
				esc_html( $appointment['client']['name'] )
			) . '</p>';
			$body .= '<p>' . esc_html__( 'This is a reminder of your upcoming appointment.', 'careframe' ) . '</p>';
			$body .= self::details_html( self::client_rows( $info ) );
			if ( '' !== $appointment['manage_token'] ) {
				$body .= Mailer::button( self::manage_url( $appointment['id'], $appointment['manage_token'] ), __( 'Manage or cancel', 'careframe' ) );
			}
			Mailer::send(
				$appointment['client']['email'],
				/* translators: %s: date and time. */
				sprintf( __( 'Reminder: your appointment on %s', 'careframe' ), $info['when_client'] ),
				$body
			);
			Audit::log( 'appointment', $appointment['id'], 'reminder' );
		}
	}

	/* ---------------------------------------------------------------------
	 * Public manage page: /?fd_appointment=<id>.<token>
	 * ------------------------------------------------------------------- */

	public static function manage_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- the unguessable token in the link is the authorisation.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}
		$raw   = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
		$id    = 0;
		$token = '';
		if ( preg_match( '/^(\d{1,18})\.([A-Za-z0-9_-]{20,128})$/', $raw, $m ) ) {
			$id    = (int) $m[1];
			$token = $m[2];
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );

		$valid = $id && Appointments::verify_token( $id, $token );
		if ( ! $valid && ! Rate_Limiter::allow( 'booking-manage-miss', 20 ) ) {
			wp_die( esc_html__( 'Too many attempts. Please try again later.', 'careframe' ), '', array( 'response' => 429 ) );
		}

		$url  = $valid ? self::manage_url( $id, $token ) : home_url( '/' );
		$vars = array(
			'state'      => 'invalid',
			'manage_url' => $url,
			'notice'     => '',
			'error'      => '',
		);

		if ( $valid ) {
			$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
			if ( 'POST' === $method && isset( $_POST['fd_action'] ) && 'cancel' === $_POST['fd_action'] ) {
				$result = self::cancel_appointment( $id, 'client' );
				set_transient( 'fdk_manage_' . md5( $token ), is_wp_error( $result ) ? $result->get_error_message() : 'cancelled', 60 );
				wp_safe_redirect( $url );
				exit;
			}

			$flash = get_transient( 'fdk_manage_' . md5( $token ) );
			if ( false !== $flash ) {
				delete_transient( 'fdk_manage_' . md5( $token ) );
				if ( 'cancelled' === $flash ) {
					$vars['notice'] = __( 'Your appointment was cancelled. A confirmation is on its way to your inbox.', 'careframe' );
				} else {
					$vars['error'] = (string) $flash;
				}
			}

			$appointment = Appointments::get( $id, true );
			$info        = self::describe( $appointment );
			$upcoming    = (int) Slots::timestamp( $appointment['start_utc'] ) > time();
			$vars        = array_merge(
				$vars,
				array(
					'state'        => isset( $_GET['fd_confirm'] ) && 'cancel' === $_GET['fd_confirm'] ? 'confirm' : 'view',
					'appointment'  => $appointment,
					'info'         => $info,
					'status_label' => Appointments::status_label( $appointment['status'] ),
					'can_cancel'   => $upcoming && in_array( $appointment['status'], array( 'pending', 'confirmed' ), true ),
					'confirm_url'  => add_query_arg( 'fd_confirm', 'cancel', $url ),
					'provider_url' => (string) get_permalink( $appointment['provider_id'] ),
				)
			);
			if ( ! $vars['can_cancel'] ) {
				$vars['state'] = 'view';
			}
		} else {
			status_header( 404 );
		}
		// phpcs:enable

		$vars['business'] = array(
			'name'  => (string) Settings::get( 'business_name', get_bloginfo( 'name' ) ),
			'phone' => (string) Settings::get( 'phone', '' ),
			'email' => (string) Settings::get( 'email', '' ),
		);

		add_filter(
			'document_title_parts',
			static function ( $parts ) {
				$parts['title'] = __( 'Your appointment', 'careframe' );
				return $parts;
			}
		);
		Assets::enqueue( 'booking' );

		get_header();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes its own output.
		echo careframe_template( 'booking-manage.php', $vars );
		get_footer();
		exit;
	}
}
