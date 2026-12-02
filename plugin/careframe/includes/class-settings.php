<?php
/**
 * Settings and per-preset terminology.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION = 'fdk_settings';

	/** Settings stored encrypted. */
	const SECRETS = array( 'turnstile_secret', 'crm_webhook_secret', 'crm_hubspot_token' );

	/** @var array|null */
	private static $cache = null;

	public static function defaults(): array {
		return array(
			'business_name'            => get_bloginfo( 'name' ),
			'phone'                    => '',
			'email'                    => get_option( 'admin_email' ),
			'address'                  => '',
			'hours'                    => array(
				'mon' => array( array( '09:00', '17:00' ) ),
				'tue' => array( array( '09:00', '17:00' ) ),
				'wed' => array( array( '09:00', '17:00' ) ),
				'thu' => array( array( '09:00', '17:00' ) ),
				'fri' => array( array( '09:00', '17:00' ) ),
				'sat' => array(),
				'sun' => array(),
			),
			'notify_emails'            => get_option( 'admin_email' ),
			'retention_days'           => 0,
			'min_fill_seconds'         => 3,
			'rate_limit_per_hour'      => 6,
			'turnstile_site_key'       => '',
			'turnstile_secret'         => '',
			'upload_max_mb'            => 10,
			'upload_types'             => 'pdf,jpg,jpeg,png,doc,docx',
			'booking_step'             => 30,
			'booking_min_notice_hours' => 12,
			'booking_max_days'         => 60,
			'booking_auto_confirm'     => 1,
			'booking_reminder_hours'   => 24,
			'crm_webhook_enabled'      => 0,
			'crm_webhook_url'          => '',
			'crm_webhook_secret'       => '',
			'crm_hubspot_enabled'      => 0,
			'crm_hubspot_token'        => '',
			'directory_per_page'       => 12,
			'delete_data_on_uninstall' => 0,
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * Read a setting. Secrets come back decrypted.
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		if ( ! array_key_exists( $key, $all ) ) {
			return $default;
		}
		$value = $all[ $key ];
		if ( in_array( $key, self::SECRETS, true ) ) {
			return Crypto::is_sealed( $value ) ? (string) Crypto::open( $value ) : (string) $value;
		}
		return $value;
	}

	/**
	 * Merge and save settings. Secrets are sealed before they reach the database.
	 */
	public static function update( array $values ): void {
		$all = self::all();
		foreach ( $values as $key => $value ) {
			if ( in_array( $key, self::SECRETS, true ) ) {
				$value = (string) $value;
				$value = ( '' === $value || Crypto::is_sealed( $value ) ) ? $value : Crypto::seal( $value );
			}
			$all[ $key ] = $value;
		}
		self::$cache = $all;
		update_option( self::OPTION, $all, false );
	}

	public static function flush(): void {
		self::$cache = null;
		self::$terms = null;
	}

	/**
	 * The e-mail addresses that receive "something arrived" notices.
	 *
	 * @return string[]
	 */
	public static function notify_emails(): array {
		$emails = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', (string) self::get( 'notify_emails', '' ) ) ) );
		return $emails ? array_values( array_unique( $emails ) ) : array( get_option( 'admin_email' ) );
	}

	/**
	 * Default wording. A preset replaces any of these.
	 */
	public static function terminology_defaults(): array {
		return array(
			'provider_singular'  => __( 'Provider', 'careframe' ),
			'provider_plural'    => __( 'Providers', 'careframe' ),
			'specialty_singular' => __( 'Specialty', 'careframe' ),
			'specialty_plural'   => __( 'Specialties', 'careframe' ),
			'coverage_singular'  => __( 'Insurance', 'careframe' ),
			'coverage_plural'    => __( 'Insurance plans', 'careframe' ),
			'area_singular'      => __( 'Location', 'careframe' ),
			'area_plural'        => __( 'Locations', 'careframe' ),
			'audience_singular'  => __( 'Age group', 'careframe' ),
			'audience_plural'    => __( 'Age groups', 'careframe' ),
			'service_singular'   => __( 'Service', 'careframe' ),
			'service_plural'     => __( 'Services', 'careframe' ),
			'accepting_yes'      => __( 'Accepting new clients', 'careframe' ),
			'accepting_waitlist' => __( 'Waitlist open', 'careframe' ),
			'accepting_no'       => __( 'Not accepting new clients', 'careframe' ),
			'accepting_filter'   => __( 'Accepting new clients only', 'careframe' ),
			'search_placeholder' => __( 'Search by name or keyword', 'careframe' ),
			'book_cta'           => __( 'Book an appointment', 'careframe' ),
			'profile_cta'        => __( 'View profile', 'careframe' ),
			'request_cta'        => __( 'Request an appointment', 'careframe' ),
			'directory_slug'     => 'providers',
			'service_slug'       => 'services',
		);
	}

	/** @var array|null */
	private static $terms = null;

	public static function terminology( string $key ): string {
		if ( null === self::$terms || ! did_action( 'init' ) ) {
			$stored      = get_option( 'fdk_terminology', array() );
			self::$terms = array_merge( self::terminology_defaults(), is_array( $stored ) ? array_filter( $stored, 'strlen' ) : array() );
		}
		return isset( self::$terms[ $key ] ) ? (string) self::$terms[ $key ] : '';
	}

	/**
	 * Organisation hours as stored, keyed by weekday.
	 */
	public static function hours(): array {
		$hours = self::get( 'hours', array() );
		return is_array( $hours ) ? $hours : array();
	}
}
