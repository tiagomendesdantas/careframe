<?php
/**
 * Bundled fonts. Every file is served from the theme; nothing is requested from a font CDN.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

const CAREFRAME_THEME_RANGE_LATIN     = 'U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD';
const CAREFRAME_THEME_RANGE_LATIN_EXT = 'U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C0,U+2113,U+2C60-2C7F,U+A720-A7FF';

/**
 * Font families the theme ships, keyed by the name a design uses in `fonts.display` / `fonts.body`.
 *
 * `display` describes how headings are set when the family is the display face; `body` how running
 * text is set when it is the body face. That is what makes two designs with different fonts look
 * like different sites rather than the same site with a font swapped.
 *
 * @return array<string,array<string,mixed>>
 */
function careframe_theme_fonts(): array {
	$sans  = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
	$serif = 'Georgia, "Times New Roman", serif';

	return array(
		'fraunces'  => array(
			'family'  => 'Fraunces',
			'stack'   => '"Fraunces", ' . $serif,
			'weight'  => '100 900',
			'files'   => array(
				array( 'fraunces-latin-opsz-normal.woff2', 'normal', 'latin' ),
				array( 'fraunces-latin-ext-opsz-normal.woff2', 'normal', 'latin-ext' ),
				array( 'fraunces-latin-opsz-italic.woff2', 'italic', 'latin' ),
			),
			'display' => array(
				'weight'   => '500',
				'tracking' => '-0.022em',
				'leading'  => '1.08',
				'stretch'  => 'normal',
				'scale'    => '1',
			),
			'body'    => array(
				'size'    => '1.0625rem',
				'leading' => '1.6',
			),
		),
		'figtree'   => array(
			'family'  => 'Figtree',
			'stack'   => '"Figtree", ' . $sans,
			'weight'  => '300 900',
			'files'   => array(
				array( 'figtree-latin-wght-normal.woff2', 'normal', 'latin' ),
				array( 'figtree-latin-ext-wght-normal.woff2', 'normal', 'latin-ext' ),
				array( 'figtree-latin-wght-italic.woff2', 'italic', 'latin' ),
				array( 'figtree-latin-ext-wght-italic.woff2', 'italic', 'latin-ext' ),
			),
			'display' => array(
				'weight'   => '700',
				'tracking' => '-0.02em',
				'leading'  => '1.12',
				'stretch'  => 'normal',
				'scale'    => '0.94',
			),
			'body'    => array(
				'size'    => '1.0625rem',
				'leading' => '1.6',
			),
		),
		'atkinson'  => array(
			'family'  => 'Atkinson Hyperlegible Next',
			'stack'   => '"Atkinson Hyperlegible Next", ' . $sans,
			'weight'  => '200 800',
			'files'   => array(
				array( 'atkinson-hyperlegible-next-latin-wght-normal.woff2', 'normal', 'latin' ),
				array( 'atkinson-hyperlegible-next-latin-ext-wght-normal.woff2', 'normal', 'latin-ext' ),
				array( 'atkinson-hyperlegible-next-latin-wght-italic.woff2', 'italic', 'latin' ),
				array( 'atkinson-hyperlegible-next-latin-ext-wght-italic.woff2', 'italic', 'latin-ext' ),
			),
			'display' => array(
				'weight'   => '700',
				'tracking' => '-0.012em',
				'leading'  => '1.15',
				'stretch'  => 'normal',
				'scale'    => '0.9',
			),
			'body'    => array(
				'size'    => '1.125rem',
				'leading' => '1.6',
			),
		),
		'archivo'   => array(
			'family'  => 'Archivo',
			'stack'   => '"Archivo", "Arial Narrow", ' . $sans,
			'weight'  => '100 900',
			'stretch' => '62% 125%',
			'files'   => array(
				array( 'archivo-latin-wdth-normal.woff2', 'normal', 'latin' ),
				array( 'archivo-latin-ext-wdth-normal.woff2', 'normal', 'latin-ext' ),
			),
			'display' => array(
				'weight'   => '800',
				'tracking' => '-0.018em',
				'leading'  => '1.04',
				'stretch'  => '112%',
				'scale'    => '0.92',
			),
			'body'    => array(
				'size'    => '1.0625rem',
				'leading' => '1.55',
			),
		),
		'work-sans' => array(
			'family'  => 'Work Sans',
			'stack'   => '"Work Sans", ' . $sans,
			'weight'  => '100 900',
			'files'   => array(
				array( 'work-sans-latin-wght-normal.woff2', 'normal', 'latin' ),
				array( 'work-sans-latin-ext-wght-normal.woff2', 'normal', 'latin-ext' ),
				array( 'work-sans-latin-wght-italic.woff2', 'italic', 'latin' ),
			),
			'display' => array(
				'weight'   => '700',
				'tracking' => '-0.02em',
				'leading'  => '1.12',
				'stretch'  => 'normal',
				'scale'    => '0.94',
			),
			'body'    => array(
				'size'    => '1.0625rem',
				'leading' => '1.6',
			),
		),
		// Used when a design names a family the theme does not ship.
		'system'    => array(
			'family'  => '',
			'stack'   => $sans,
			'weight'  => '',
			'files'   => array(),
			'display' => array(
				'weight'   => '700',
				'tracking' => '-0.015em',
				'leading'  => '1.15',
				'stretch'  => 'normal',
				'scale'    => '0.94',
			),
			'body'    => array(
				'size'    => '1.0625rem',
				'leading' => '1.6',
			),
		),
	);
}

/**
 * One font definition, falling back to the system stack for an unknown key.
 */
function careframe_theme_font( string $key ): array {
	$fonts = careframe_theme_fonts();
	return $fonts[ $key ] ?? $fonts['system'];
}

/**
 * The font keys the active design uses, de-duplicated.
 *
 * @return string[]
 */
function careframe_theme_active_font_keys(): array {
	$design = careframe_theme_design();
	$fonts  = careframe_theme_fonts();
	$keys   = array();
	foreach ( array( $design['fonts']['body'], $design['fonts']['display'] ) as $key ) {
		if ( isset( $fonts[ $key ] ) && $fonts[ $key ]['files'] && ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
		}
	}
	return $keys;
}

/**
 * @font-face rules for the families the active design names, and no others.
 */
function careframe_theme_font_face_css(): string {
	$base = get_template_directory_uri() . '/assets/fonts/';
	$css  = '';
	foreach ( careframe_theme_active_font_keys() as $key ) {
		$font = careframe_theme_font( $key );
		foreach ( $font['files'] as $file ) {
			list( $name, $style, $subset ) = $file;
			$css .= sprintf(
				'@font-face{font-family:"%1$s";font-style:%2$s;font-weight:%3$s;%4$sfont-display:swap;src:url("%5$s") format("woff2");unicode-range:%6$s}',
				$font['family'],
				$style,
				$font['weight'],
				isset( $font['stretch'] ) ? 'font-stretch:' . $font['stretch'] . ';' : '',
				esc_url_raw( $base . $name ),
				'latin' === $subset ? CAREFRAME_THEME_RANGE_LATIN : CAREFRAME_THEME_RANGE_LATIN_EXT
			);
		}
	}
	return $css;
}

/**
 * Preload the upright latin file of each active family: the two files nearly every page needs.
 */
function careframe_theme_preload_fonts(): void {
	$base = get_template_directory_uri() . '/assets/fonts/';
	foreach ( careframe_theme_active_font_keys() as $key ) {
		$font = careframe_theme_font( $key );
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( $base . $font['files'][0][0] )
		);
	}
}
add_action( 'wp_head', 'careframe_theme_preload_fonts', 2 );
