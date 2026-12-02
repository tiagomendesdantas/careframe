<?php
/**
 * Elementor integration: a "Careframe" widget category and its widgets.
 *
 * Works with the free Elementor plugin. Careframe is not affiliated with Elementor Ltd.
 *
 * @package Careframe
 */

namespace Careframe\Elementor;

defined( 'ABSPATH' ) || exit;

class Integration {

	const WIDGETS = array( 'Directory', 'Providers', 'Router', 'Form', 'Booking', 'Services', 'Info', 'Notice', 'Faq', 'Art' );

	public static function init(): void {
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );
	}

	public static function category( $elements_manager ): void {
		$elements_manager->add_category(
			'careframe',
			array(
				'title' => 'Careframe',
				'icon'  => 'eicon-heart-o',
			)
		);
	}

	public static function widgets( $widgets_manager ): void {
		if ( ! class_exists( '\\Elementor\\Widget_Base' ) ) {
			return;
		}
		foreach ( self::WIDGETS as $name ) {
			$class = __NAMESPACE__ . '\\Widgets\\' . $name;
			$widgets_manager->register( new $class() );
		}
	}

	/**
	 * Term slug => name, for select controls.
	 */
	public static function term_options( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$out   = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[ $term->slug ] = $term->name;
			}
		}
		return $out;
	}

	/**
	 * Post ID => title, for select controls.
	 */
	public static function post_options( string $post_type ): array {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		) as $post ) {
			$out[ $post->ID ] = get_the_title( $post );
		}
		return $out;
	}
}
