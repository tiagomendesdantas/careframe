<?php
/**
 * Post types and taxonomies: providers (people, programmes or locations), services, forms.
 *
 * @package Careframe
 */

namespace Careframe\Directory;

use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Post_Types {

	const PROVIDER = 'fd_provider';
	const SERVICE  = 'fd_service';
	const FORM     = 'fd_form';

	/** Taxonomy => terminology key prefix. */
	const TAXONOMIES = array(
		'fd_specialty' => 'specialty',
		'fd_coverage'  => 'coverage',
		'fd_area'      => 'area',
		'fd_audience'  => 'audience',
	);

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'classic_editor' ), 10, 2 );
		add_filter( 'single_template', array( __CLASS__, 'single_template' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
	}

	public static function register(): void {
		$provider  = careframe_term( 'provider_singular' );
		$providers = careframe_term( 'provider_plural' );

		register_post_type(
			self::PROVIDER,
			array(
				'labels'        => array(
					'name'               => $providers,
					'singular_name'      => $provider,
					/* translators: %s: singular name, for example "Provider". */
					'add_new_item'       => sprintf( __( 'Add %s', 'careframe' ), $provider ),
					/* translators: %s: singular name, for example "Provider". */
					'edit_item'          => sprintf( __( 'Edit %s', 'careframe' ), $provider ),
					/* translators: %s: singular name, for example "Provider". */
					'new_item'           => sprintf( __( 'New %s', 'careframe' ), $provider ),
					/* translators: %s: plural name, for example "Providers". */
					'search_items'       => sprintf( __( 'Search %s', 'careframe' ), $providers ),
					/* translators: %s: plural name, for example "Providers". */
					'not_found'          => sprintf( __( 'No %s found', 'careframe' ), mb_strtolower( $providers ) ),
					'featured_image'     => __( 'Photo', 'careframe' ),
					'set_featured_image' => __( 'Set photo', 'careframe' ),
					'menu_name'          => $providers,
				),
				'public'        => true,
				'show_in_menu'  => 'careframe',
				'show_in_rest'  => true,
				'has_archive'   => false,
				'rewrite'       => array(
					'slug'       => sanitize_title( careframe_term( 'directory_slug' ) ),
					'with_front' => false,
				),
				'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ),
				'menu_position' => 26,
			)
		);

		foreach ( self::TAXONOMIES as $taxonomy => $key ) {
			$singular = careframe_term( $key . '_singular' );
			$plural   = careframe_term( $key . '_plural' );
			register_taxonomy(
				$taxonomy,
				self::PROVIDER,
				array(
					'labels'            => array(
						'name'          => $plural,
						'singular_name' => $singular,
						'menu_name'     => $plural,
						/* translators: %s: singular taxonomy name, for example "Specialty". */
						'add_new_item'  => sprintf( __( 'Add %s', 'careframe' ), $singular ),
						/* translators: %s: singular taxonomy name, for example "Specialty". */
						'edit_item'     => sprintf( __( 'Edit %s', 'careframe' ), $singular ),
						/* translators: %s: plural taxonomy name, for example "Specialties". */
						'search_items'  => sprintf( __( 'Search %s', 'careframe' ), $plural ),
						/* translators: %s: plural taxonomy name, for example "Specialties". */
						'all_items'     => sprintf( __( 'All %s', 'careframe' ), mb_strtolower( $plural ) ),
					),
					'public'            => true,
					'publicly_queryable' => false,
					'hierarchical'      => true,
					'show_in_rest'      => true,
					'show_admin_column' => true,
					'rewrite'           => false,
				)
			);
		}

		$service  = careframe_term( 'service_singular' );
		$services = careframe_term( 'service_plural' );
		register_post_type(
			self::SERVICE,
			array(
				'labels'       => array(
					'name'          => $services,
					'singular_name' => $service,
					/* translators: %s: singular name, for example "Service". */
					'add_new_item'  => sprintf( __( 'Add %s', 'careframe' ), $service ),
					/* translators: %s: singular name, for example "Service". */
					'edit_item'     => sprintf( __( 'Edit %s', 'careframe' ), $service ),
					'menu_name'     => $services,
				),
				'public'       => true,
				'show_in_menu' => 'careframe',
				'show_in_rest' => true,
				'has_archive'  => false,
				'rewrite'      => array(
					'slug'       => sanitize_title( careframe_term( 'service_slug' ) ),
					'with_front' => false,
				),
				'supports'     => array( 'title', 'editor', 'excerpt', 'page-attributes' ),
			)
		);

		register_post_type(
			self::FORM,
			array(
				'labels'              => array(
					'name'          => __( 'Forms', 'careframe' ),
					'singular_name' => __( 'Form', 'careframe' ),
					'add_new_item'  => __( 'Add form', 'careframe' ),
					'edit_item'     => __( 'Edit form', 'careframe' ),
					'menu_name'     => __( 'Forms', 'careframe' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'careframe',
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'capability_type'     => 'page',
				'capabilities'        => array(
					'edit_post'          => 'fd_manage_settings',
					'read_post'          => 'fd_manage_settings',
					'delete_post'        => 'fd_manage_settings',
					'edit_posts'         => 'fd_manage_settings',
					'edit_others_posts'  => 'fd_manage_settings',
					'publish_posts'      => 'fd_manage_settings',
					'read_private_posts' => 'fd_manage_settings',
					'delete_posts'       => 'fd_manage_settings',
					'create_posts'       => 'fd_manage_settings',
				),
				'supports'            => array( 'title' ),
			)
		);
	}

	/**
	 * Providers, services and forms are edited with fields, not blocks.
	 */
	public static function classic_editor( $use, $post_type ) {
		return in_array( $post_type, array( self::PROVIDER, self::SERVICE, self::FORM ), true ) ? false : $use;
	}

	/**
	 * Use the plugin's profile and service templates unless the theme ships its own.
	 */
	public static function single_template( $template ) {
		if ( is_singular( self::PROVIDER ) && ! locate_template( array( 'single-' . self::PROVIDER . '.php' ) ) ) {
			return careframe_locate_template( 'single-provider.php' );
		}
		if ( is_singular( self::SERVICE ) && ! locate_template( array( 'single-' . self::SERVICE . '.php' ) ) ) {
			return careframe_locate_template( 'single-service.php' );
		}
		return $template;
	}

	public static function title_placeholder( $text, $post ) {
		if ( self::PROVIDER === $post->post_type ) {
			return __( 'Name', 'careframe' );
		}
		if ( self::FORM === $post->post_type ) {
			return __( 'Form name (staff see this; visitors do not)', 'careframe' );
		}
		return $text;
	}

	/**
	 * Provider meta with defaults applied.
	 *
	 * @return array<string,mixed>
	 */
	public static function provider_meta( int $id ): array {
		$modes = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $id, '_fd_modes', true ) ) ) );
		$hours = get_post_meta( $id, '_fd_weekly_hours', true );
		$off   = get_post_meta( $id, '_fd_time_off', true );
		$svc   = get_post_meta( $id, '_fd_services', true );
		return array(
			'credentials'  => (string) get_post_meta( $id, '_fd_credentials', true ),
			'role'         => (string) get_post_meta( $id, '_fd_role', true ),
			'languages'    => (string) get_post_meta( $id, '_fd_languages', true ),
			'accepting'    => (string) ( get_post_meta( $id, '_fd_accepting', true ) ?: 'yes' ),
			'phone'        => (string) get_post_meta( $id, '_fd_phone', true ),
			'location'     => (string) get_post_meta( $id, '_fd_location', true ),
			'modes'        => array_values( $modes ),
			'booking_mode' => (string) ( get_post_meta( $id, '_fd_booking_mode', true ) ?: 'none' ),
			'booking_url'  => (string) get_post_meta( $id, '_fd_booking_url', true ),
			'services'     => is_array( $svc ) ? array_map( 'intval', $svc ) : array(),
			'weekly_hours' => is_array( $hours ) ? $hours : array(),
			'time_off'     => is_array( $off ) ? $off : array(),
		);
	}

	/**
	 * Service meta with defaults applied.
	 *
	 * @return array<string,mixed>
	 */
	public static function service_meta( int $id ): array {
		return array(
			'duration'   => max( 5, (int) ( get_post_meta( $id, '_fd_duration', true ) ?: 30 ) ),
			'buffer'     => max( 0, (int) get_post_meta( $id, '_fd_buffer', true ) ),
			'price_note' => (string) get_post_meta( $id, '_fd_price_note', true ),
			'bookable'   => '0' !== (string) get_post_meta( $id, '_fd_bookable', true ),
			'icon'       => (string) ( get_post_meta( $id, '_fd_icon', true ) ?: 'spark' ),
		);
	}
}
