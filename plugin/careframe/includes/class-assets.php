<?php
/**
 * Front-end assets. Each component has its own small stylesheet and script, loaded only on pages
 * that render it.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Assets {

	/** Component => has script. Every component has assets/css/<name>.css. */
	const COMPONENTS = array(
		'directory' => true,
		'router'    => true,
		'form'      => true,
		'booking'   => true,
		'services'  => false,
		'info'      => false,
		'profile'   => false,
		'sections'  => false,
	);

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'sections' ), 20 );
		add_action( 'elementor/frontend/after_register_styles', array( __CLASS__, 'register' ), 5 );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue_all_styles' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue_all_styles' ) );
	}

	public static function register(): void {
		if ( wp_style_is( 'careframe-base', 'registered' ) ) {
			return;
		}
		wp_register_style( 'careframe-base', CAREFRAME_URL . 'assets/css/base.css', array(), CAREFRAME_VERSION );
		wp_register_script( 'careframe-core', CAREFRAME_URL . 'assets/js/core.js', array(), CAREFRAME_VERSION, true );
		wp_localize_script(
			'careframe-core',
			'CareframeConfig',
			array(
				'rest'     => esc_url_raw( rest_url( 'careframe/v1/' ) ),
				'locale'   => str_replace( '_', '-', determine_locale() ),
				'timezone' => wp_timezone_string(),
				'i18n'     => array(
					'error'    => __( 'Something went wrong. Please try again.', 'careframe' ),
					'loading'  => __( 'Loading…', 'careframe' ),
					'required' => __( 'This field is required.', 'careframe' ),
					'next'     => __( 'Next', 'careframe' ),
					'back'     => __( 'Back', 'careframe' ),
					/* translators: 1: current step number, 2: total steps. */
					'stepOf'   => __( 'Step %1$s of %2$s', 'careframe' ),
				),
			)
		);
		foreach ( self::COMPONENTS as $name => $has_script ) {
			wp_register_style( 'careframe-' . $name, CAREFRAME_URL . 'assets/css/' . $name . '.css', array( 'careframe-base' ), CAREFRAME_VERSION );
			if ( $has_script ) {
				wp_register_script( 'careframe-' . $name, CAREFRAME_URL . 'assets/js/' . $name . '.js', array( 'careframe-core' ), CAREFRAME_VERSION, true );
			}
		}
	}

	/**
	 * Pages made of preset sections need the section styles even when none of their widgets asks
	 * for them (headings, buttons and text are Elementor core widgets).
	 */
	public static function sections(): void {
		if ( ! is_singular() ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( get_post_meta( $id, '_fd_preset', true ) || false !== strpos( (string) get_post_meta( $id, '_elementor_data', true ), 'fd-sec' ) || false !== strpos( (string) get_post_field( 'post_content', $id ), 'fd-sec' ) ) {
			self::enqueue( 'sections' );
		}
	}

	/**
	 * Enqueue what one component needs. Safe to call while rendering the page body.
	 */
	public static function enqueue( string $component ): void {
		self::register();
		wp_enqueue_style( 'careframe-base' );
		if ( ! isset( self::COMPONENTS[ $component ] ) ) {
			return;
		}
		wp_enqueue_style( 'careframe-' . $component );
		if ( self::COMPONENTS[ $component ] ) {
			wp_enqueue_script( 'careframe-' . $component );
		}
	}

	/**
	 * The Elementor editor previews widgets before any front-end hook ran, so it gets every stylesheet.
	 */
	public static function enqueue_all_styles(): void {
		self::register();
		wp_enqueue_style( 'careframe-base' );
		foreach ( array_keys( self::COMPONENTS ) as $name ) {
			wp_enqueue_style( 'careframe-' . $name );
		}
	}
}
