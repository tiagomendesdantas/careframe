<?php
/**
 * Shortcodes. Each one calls the same renderer as its Elementor widget.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Shortcodes {

	public static function init(): void {
		add_shortcode( 'careframe_directory', array( __CLASS__, 'directory' ) );
		add_shortcode( 'careframe_providers', array( __CLASS__, 'providers' ) );
		add_shortcode( 'careframe_router', array( __CLASS__, 'router' ) );
		add_shortcode( 'careframe_form', array( __CLASS__, 'form' ) );
		add_shortcode( 'careframe_booking', array( __CLASS__, 'booking' ) );
		add_shortcode( 'careframe_services', array( __CLASS__, 'services' ) );
		add_shortcode( 'careframe_info', array( __CLASS__, 'info' ) );
		add_shortcode( 'careframe_notice', array( __CLASS__, 'notice' ) );
		add_shortcode( 'careframe_art', array( __CLASS__, 'art' ) );
		add_shortcode( 'careframe_faq', array( __CLASS__, 'faq' ) );
		add_shortcode( 'careframe_faq_item', array( __CLASS__, 'faq_item' ) );
	}

	private static function atts( $atts ): array {
		return is_array( $atts ) ? $atts : array();
	}

	public static function directory( $atts ): string {
		return Directory\Renderer::directory( self::atts( $atts ) );
	}

	public static function providers( $atts ): string {
		return Directory\Renderer::providers( self::atts( $atts ) );
	}

	public static function router( $atts ): string {
		return Directory\Router::render( self::atts( $atts ) );
	}

	public static function form( $atts ): string {
		return Forms\Renderer::render( self::atts( $atts ) );
	}

	public static function booking( $atts ): string {
		$atts = self::atts( $atts );
		// A link such as /book/?fd_service=12 preselects the service or the provider.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- public, read-only.
		if ( empty( $atts['service'] ) && isset( $_GET['fd_service'] ) ) {
			$atts['service'] = absint( $_GET['fd_service'] );
		}
		if ( empty( $atts['provider'] ) && isset( $_GET['fd_provider'] ) ) {
			$atts['provider'] = absint( $_GET['fd_provider'] );
		}
		// phpcs:enable
		return Booking\Renderer::render( $atts );
	}

	public static function services( $atts ): string {
		return Directory\Renderer::services( self::atts( $atts ) );
	}

	public static function info( $atts ): string {
		return Directory\Renderer::info( self::atts( $atts ) );
	}

	public static function notice( $atts, $content = '' ): string {
		$atts = self::atts( $atts );
		if ( empty( $atts['text'] ) && '' !== trim( (string) $content ) ) {
			$atts['text'] = $content;
		}
		return Directory\Renderer::notice( $atts );
	}

	public static function art( $atts ): string {
		$atts = self::atts( $atts );
		return Presets\Sections::art( (string) ( $atts['name'] ?? 'clinic' ) );
	}

	/** @var array<int,array{question:string,answer:string}> Items collected while a [careframe_faq] is open. */
	private static $faq_items = array();

	public static function faq( $atts, $content = '' ): string {
		$atts            = self::atts( $atts );
		self::$faq_items = array();
		do_shortcode( (string) $content );
		$items           = self::$faq_items;
		self::$faq_items = array();
		return Presets\Sections::faq( $items, ! empty( $atts['schema'] ) );
	}

	public static function faq_item( $atts, $content = '' ): string {
		$atts              = self::atts( $atts );
		self::$faq_items[] = array(
			'question' => html_entity_decode( (string) ( $atts['q'] ?? '' ), ENT_QUOTES, 'UTF-8' ),
			'answer'   => trim( (string) $content ),
		);
		return '';
	}
}
