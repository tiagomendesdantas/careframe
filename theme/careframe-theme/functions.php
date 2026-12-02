<?php
/**
 * Careframe theme: the presentation shell for the Careframe plugin. Everything functional
 * (directory, forms, booking, CRM) lives in the plugin; the theme owns tokens, typography,
 * header and footer.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

define( 'CAREFRAME_THEME_VERSION', '1.0.0' );

if ( ! isset( $content_width ) ) {
	$content_width = 1140; // Matches Elementor's default boxed container.
}

require get_template_directory() . '/inc/fonts.php';
require get_template_directory() . '/inc/design.php';
require get_template_directory() . '/inc/template-tags.php';
require get_template_directory() . '/inc/nav.php';
require get_template_directory() . '/inc/customizer.php';

function careframe_theme_setup(): void {
	load_theme_textdomain( 'careframe-theme', get_template_directory() . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	add_theme_support(
		'custom-logo',
		array(
			'height'      => 96,
			'width'       => 320,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' )
	);
	add_theme_support( 'editor-styles' );
	add_editor_style( 'assets/css/editor.css' );

	register_nav_menus(
		array(
			'primary' => __( 'Primary menu (header)', 'careframe-theme' ),
			'footer'  => __( 'Footer menu', 'careframe-theme' ),
		)
	);
}
add_action( 'after_setup_theme', 'careframe_theme_setup' );

function careframe_theme_assets(): void {
	wp_enqueue_style( 'careframe-theme', get_stylesheet_uri(), array(), CAREFRAME_THEME_VERSION );
	wp_add_inline_style( 'careframe-theme', careframe_theme_inline_css() );
	wp_enqueue_script( 'careframe-theme', get_template_directory_uri() . '/assets/js/theme.js', array(), CAREFRAME_THEME_VERSION, array( 'strategy' => 'defer' ) );

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		wp_enqueue_script( 'comment-reply' );
	}
}
add_action( 'wp_enqueue_scripts', 'careframe_theme_assets' );

/**
 * Elementor Pro's Theme Builder can take over the header, footer, single and archive areas.
 */
function careframe_theme_register_elementor_locations( $manager ): void {
	if ( is_object( $manager ) && method_exists( $manager, 'register_all_core_location' ) ) {
		$manager->register_all_core_location();
	}
}
add_action( 'elementor/theme/register_locations', 'careframe_theme_register_elementor_locations' );

/**
 * Whether an Elementor Theme Builder template rendered the given location.
 */
function careframe_theme_elementor_location( string $location ): bool {
	return function_exists( 'elementor_theme_do_location' ) && elementor_theme_do_location( $location );
}

/**
 * Excerpts end with an ellipsis, not "[…]".
 */
function careframe_theme_excerpt_more(): string {
	return '…';
}
add_filter( 'excerpt_more', 'careframe_theme_excerpt_more' );

/**
 * Mark the document as script-capable before anything paints, so the no-JavaScript menu
 * (always open) does not flash.
 */
function careframe_theme_js_class(): void {
	echo "<script>document.documentElement.className=document.documentElement.className.replace('no-js','js');</script>\n";
}
add_action( 'wp_head', 'careframe_theme_js_class', 0 );

/**
 * WordPress swaps emoji for images served from s.w.org on browsers that lack them. A Careframe
 * site makes no third-party request, so that swap is off; native emoji still render.
 * Return false from `careframe_theme_disable_emoji` to turn it back on.
 */
function careframe_theme_disable_emoji(): void {
	if ( ! apply_filters( 'careframe_theme_disable_emoji', true ) ) {
		return;
	}
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	add_filter( 'emoji_svg_url', '__return_false' );
}
add_action( 'init', 'careframe_theme_disable_emoji' );

/**
 * Elementor loads Roboto and Roboto Slab from fonts.googleapis.com on every page it builds, even
 * when its default fonts are switched off. This theme ships its own type and makes no third-party
 * request, so that loading is off. To use a Google font picked in Elementor, return true from
 * `careframe_theme_allow_google_fonts`.
 */
function careframe_theme_elementor_google_fonts( $print ) {
	return apply_filters( 'careframe_theme_allow_google_fonts', false ) ? $print : false;
}
add_filter( 'elementor/frontend/print_google_fonts', 'careframe_theme_elementor_google_fonts' );
