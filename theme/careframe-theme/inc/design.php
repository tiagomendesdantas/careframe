<?php
/**
 * Design tokens. The Careframe plugin stores the active preset's design in the `fdk_design` option;
 * the theme turns it into the `--fd-*` custom properties that both the theme and the plugin's
 * components read.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * The three designs the theme ships, read from inc/designs.json (the contrast test reads the same file).
 *
 * @return array<string,array<string,mixed>>
 */
function careframe_theme_designs(): array {
	static $designs = null;
	if ( null === $designs ) {
		$raw     = file_get_contents( get_template_directory() . '/inc/designs.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$designs = json_decode( (string) $raw, true );
		$designs = is_array( $designs ) ? $designs : array();
	}
	return $designs;
}

/**
 * A CSS length safe to print: 14px, 0.5rem, 0.
 */
function careframe_theme_sanitize_length( $value, string $fallback ): string {
	$value = is_string( $value ) || is_numeric( $value ) ? trim( (string) $value ) : '';
	if ( preg_match( '/^\d{1,3}(\.\d{1,3})?(px|rem|em)$/', $value ) ) {
		return $value;
	}
	if ( is_numeric( $value ) && $value >= 0 && $value <= 200 ) {
		return (float) $value . 'px';
	}
	return $fallback;
}

/**
 * The active design: tokens, fonts and art, always complete and safe to print.
 *
 * Order: the plugin's `fdk_design` option, then the Customizer's built-in choice, then `clinic`.
 * A design that names a known `art` inherits that built-in row for any token it leaves out.
 */
function careframe_theme_design(): array {
	static $resolved = null;
	if ( null !== $resolved && ! is_customize_preview() ) {
		return $resolved;
	}

	$designs = careframe_theme_designs();
	$stored  = get_option( 'fdk_design' );
	$choice  = (string) get_theme_mod( 'careframe_design', 'clinic' );
	$base    = $designs[ $choice ] ?? $designs['clinic'];
	$source  = array();

	if ( is_array( $stored ) && $stored ) {
		$source = $stored;
		$art    = isset( $stored['art'] ) ? sanitize_key( $stored['art'] ) : '';
		$base   = $designs[ $art ] ?? $designs['clinic'];
	}

	$tokens = $base['tokens'];
	foreach ( (array) ( $source['tokens'] ?? array() ) as $name => $value ) {
		if ( 'radius' === $name ) {
			$tokens['radius'] = careframe_theme_sanitize_length( $value, $tokens['radius'] );
		} elseif ( isset( $tokens[ $name ] ) || 'accent_ink' === $name ) {
			$colour = sanitize_hex_color( is_string( $value ) ? $value : '' );
			if ( $colour ) {
				$tokens[ $name ] = $colour;
			}
		}
	}

	// A custom accent without an explicit accent_ink gets whichever of white or ink reads better.
	if ( empty( $source['tokens']['accent_ink'] ) && ! empty( $source['tokens']['accent'] ) ) {
		$tokens['accent_ink'] = careframe_theme_contrast( '#ffffff', $tokens['accent'] ) >= careframe_theme_contrast( $tokens['ink'], $tokens['accent'] ) ? '#ffffff' : $tokens['ink'];
	}

	$fonts = $base['fonts'];
	foreach ( array( 'display', 'body' ) as $role ) {
		if ( ! empty( $source['fonts'][ $role ] ) ) {
			$fonts[ $role ] = sanitize_key( $source['fonts'][ $role ] );
		}
	}

	$cta = array(
		'label' => '',
		'url'   => '',
	);
	if ( isset( $source['header_cta'] ) && is_array( $source['header_cta'] ) ) {
		$cta['label'] = sanitize_text_field( (string) ( $source['header_cta']['label'] ?? '' ) );
		$cta['url']   = esc_url_raw( (string) ( $source['header_cta']['url'] ?? '' ) );
	}

	$resolved = array(
		'tokens'     => $tokens,
		'fonts'      => $fonts,
		'art'        => isset( $source['art'] ) ? sanitize_key( $source['art'] ) : $base['art'],
		'header_cta' => $cta,
	);

	/**
	 * Filter the resolved design (tokens, fonts, art, header_cta) before it is printed.
	 */
	$resolved = apply_filters( 'careframe_theme_design', $resolved );
	return $resolved;
}

/**
 * @return int[] Red, green, blue.
 */
function careframe_theme_rgb( string $hex ): array {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

function careframe_theme_luminance( string $hex ): float {
	$weights = array( 0.2126, 0.7152, 0.0722 );
	$sum     = 0.0;
	foreach ( careframe_theme_rgb( $hex ) as $i => $value ) {
		$value /= 255;
		$sum   += $weights[ $i ] * ( $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 ) );
	}
	return $sum;
}

/**
 * WCAG contrast ratio between two hex colours.
 */
function careframe_theme_contrast( string $a, string $b ): float {
	$la = careframe_theme_luminance( $a );
	$lb = careframe_theme_luminance( $b );
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

/**
 * Custom properties for the active design.
 *
 * @return array<string,string>
 */
function careframe_theme_custom_properties(): array {
	$design  = careframe_theme_design();
	$t       = $design['tokens'];
	$display = careframe_theme_font( $design['fonts']['display'] );
	$body    = careframe_theme_font( $design['fonts']['body'] );
	$ink     = implode( ', ', careframe_theme_rgb( $t['ink'] ) );
	$dark    = careframe_theme_luminance( $t['bg'] ) < 0.2;

	// The focus ring has to stand out from the page: blue by default, ink when blue would not.
	$focus = '#1a56db';
	if ( careframe_theme_contrast( $focus, $t['bg'] ) < 3 ) {
		$focus = $t['ink'];
	}

	return array(
		'--fd-bg'               => $t['bg'],
		'--fd-surface'          => $t['surface'],
		'--fd-ink'              => $t['ink'],
		'--fd-muted'            => $t['muted'],
		'--fd-line'             => $t['line'],
		'--fd-accent'           => $t['accent'],
		'--fd-accent-ink'       => $t['accent_ink'],
		'--fd-accent-soft'      => $t['accent_soft'],
		'--fd-highlight'        => $t['highlight'],
		'--fd-urgent'           => $dark ? '#ffb4ab' : '#a61b12',
		'--fd-urgent-soft'      => $dark ? '#4a1410' : '#fdecea',
		'--fd-ok'               => $dark ? '#8fd6a8' : '#17603a',
		'--fd-ok-soft'          => $dark ? '#12351f' : '#e6f3eb',
		'--fd-wait'             => $dark ? '#f0c46a' : '#7a4b00',
		'--fd-wait-soft'        => $dark ? '#3d2a05' : '#fbf0d9',
		'--fd-focus'            => $focus,
		'--fd-radius'           => $t['radius'],
		'--fd-font-display'     => $display['stack'],
		'--fd-font-body'        => $body['stack'],
		'--fd-shadow'           => "0 1px 2px rgba($ink, 0.06), 0 6px 20px rgba($ink, 0.07)",
		'--cf-display-weight'   => $display['display']['weight'],
		'--cf-display-tracking' => $display['display']['tracking'],
		'--cf-display-leading'  => $display['display']['leading'],
		'--cf-display-stretch'  => $display['display']['stretch'],
		'--cf-display-scale'    => $display['display']['scale'],
		'--cf-body-size'        => $body['body']['size'],
		'--cf-body-leading'     => $body['body']['leading'],
	);
}

/**
 * `:root{…}` block for the active design.
 */
function careframe_theme_tokens_css(): string {
	$css = ':root{';
	foreach ( careframe_theme_custom_properties() as $name => $value ) {
		$css .= $name . ':' . $value . ';';
	}
	return $css . '}';
}

/**
 * Tokens and @font-face rules, printed inline right after the stylesheet link.
 */
function careframe_theme_inline_css(): string {
	return careframe_theme_font_face_css() . careframe_theme_tokens_css();
}

/**
 * Body class naming the active design, for the handful of rules that differ per design.
 */
function careframe_theme_body_class( array $classes ): array {
	$design    = careframe_theme_design();
	$classes[] = 'careframe-style-' . ( $design['art'] ? $design['art'] : 'default' );
	$classes[] = 'careframe-display-' . $design['fonts']['display'];
	return $classes;
}
add_filter( 'body_class', 'careframe_theme_body_class' );

/**
 * Give the block editor the active palette, so colours picked there match the site.
 */
function careframe_theme_editor_palette(): void {
	$t = careframe_theme_design()['tokens'];
	add_theme_support(
		'editor-color-palette',
		array(
			array(
				'name'  => __( 'Accent', 'careframe-theme' ),
				'slug'  => 'accent',
				'color' => $t['accent'],
			),
			array(
				'name'  => __( 'Ink', 'careframe-theme' ),
				'slug'  => 'ink',
				'color' => $t['ink'],
			),
			array(
				'name'  => __( 'Muted', 'careframe-theme' ),
				'slug'  => 'muted',
				'color' => $t['muted'],
			),
			array(
				'name'  => __( 'Background', 'careframe-theme' ),
				'slug'  => 'background',
				'color' => $t['bg'],
			),
			array(
				'name'  => __( 'Surface', 'careframe-theme' ),
				'slug'  => 'surface',
				'color' => $t['surface'],
			),
			array(
				'name'  => __( 'Accent soft', 'careframe-theme' ),
				'slug'  => 'accent-soft',
				'color' => $t['accent_soft'],
			),
			array(
				'name'  => __( 'Highlight', 'careframe-theme' ),
				'slug'  => 'highlight',
				'color' => $t['highlight'],
			),
		)
	);
}
add_action( 'after_setup_theme', 'careframe_theme_editor_palette', 20 );

/**
 * Block editor: the same tokens and fonts as the front end.
 */
function careframe_theme_block_editor_settings( array $settings ): array {
	$settings['styles'][] = array(
		'css'            => careframe_theme_inline_css(),
		'__unstableType' => 'theme',
	);
	return $settings;
}
add_filter( 'block_editor_settings_all', 'careframe_theme_block_editor_settings' );

/**
 * Classic editor (used for provider bios): the same tokens and fonts as the front end.
 */
function careframe_theme_tinymce( array $init ): array {
	$css                   = str_replace( array( "\n", '"' ), array( ' ', "'" ), careframe_theme_inline_css() );
	$init['content_style'] = isset( $init['content_style'] ) ? $init['content_style'] . ' ' . $css : $css;
	return $init;
}
add_filter( 'tiny_mce_before_init', 'careframe_theme_tinymce' );
