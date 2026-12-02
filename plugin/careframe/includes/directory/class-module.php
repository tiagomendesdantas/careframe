<?php
/**
 * Directory module: REST endpoints and admin fields.
 *
 * @package Careframe
 */

namespace Careframe\Directory;

defined( 'ABSPATH' ) || exit;

class Module {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		if ( is_admin() ) {
			Meta_Boxes::init();
		}
	}

	public static function routes(): void {
		register_rest_route(
			'careframe/v1',
			'/providers',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'providers' ),
			)
		);
		register_rest_route(
			'careframe/v1',
			'/route',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'route' ),
			)
		);
	}

	/**
	 * Keep "base" (the page the visitor is on) on this site, so result links cannot point elsewhere.
	 */
	private static function safe_base( $base ): string {
		$base = is_string( $base ) ? esc_url_raw( $base ) : '';
		if ( '' === $base ) {
			return home_url( '/' );
		}
		$host = wp_parse_url( $base, PHP_URL_HOST );
		if ( $host !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return home_url( '/' );
		}
		return strtok( $base, '?#' );
	}

	public static function providers( \WP_REST_Request $request ) {
		$params = $request->get_params();
		$fixed  = array();
		foreach ( array_keys( Query::FILTERS ) as $name ) {
			if ( isset( $params[ 'fixed_' . $name ] ) ) {
				$fixed[ $name ] = $params[ 'fixed_' . $name ];
			}
		}
		$config = Renderer::directory_config(
			array(
				'per_page' => $params['per_page'] ?? null,
				'columns'  => $params['columns'] ?? 3,
				'layout'   => $params['layout'] ?? 'grid',
				'fixed'    => $fixed,
			)
		);

		Renderer::$base_url = self::safe_base( $params['base'] ?? '' );
		$results            = Renderer::results( Query::normalise( $params ), $config );
		Renderer::$base_url = '';

		return rest_ensure_response( $results );
	}

	public static function route( \WP_REST_Request $request ) {
		$params = (array) $request->get_json_params();
		if ( ! $params ) {
			$params = $request->get_params();
		}
		Renderer::$base_url = self::safe_base( $params['base'] ?? '' );
		$html               = Router::result_html( Router::answers( $params ) );
		Renderer::$base_url = '';
		return rest_ensure_response( array( 'html' => $html ) );
	}
}
