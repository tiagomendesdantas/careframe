<?php
/**
 * Public helper functions.
 *
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current time as a UTC MySQL datetime string.
 */
function careframe_now(): string {
	return gmdate( 'Y-m-d H:i:s' );
}

/**
 * Wording that changes per preset (for example "Insurance" in a clinic, "Funding" in human services).
 */
function careframe_term( string $key ): string {
	return Careframe\Settings::terminology( $key );
}

/**
 * Locate a template: a theme may override any file in plugin/templates by placing it in
 * <theme>/careframe/<name>.php.
 */
function careframe_locate_template( string $name ): string {
	$name     = ltrim( $name, '/' );
	$override = locate_template( array( 'careframe/' . $name ) );
	return $override ? $override : CAREFRAME_DIR . 'templates/' . $name;
}

/**
 * Render a template to a string.
 *
 * @param string $name Template file name relative to templates/.
 * @param array  $vars Variables made available to the template.
 */
function careframe_template( string $name, array $vars = array() ): string {
	$file = careframe_locate_template( $name );
	if ( ! is_readable( $file ) ) {
		return '';
	}
	ob_start();
	// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- templates receive a known array.
	extract( $vars, EXTR_SKIP );
	include $file;
	return (string) ob_get_clean();
}

/**
 * Initials for the monogram shown when a provider has no photo.
 */
function careframe_initials( string $name ): string {
	$name  = trim( preg_replace( '/\b(dr|mr|mrs|ms|prof)\.?\s+/i', '', $name ) );
	$name  = trim( preg_replace( '/,.*$/', '', $name ) );
	$words = preg_split( '/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY );
	if ( ! $words ) {
		return '';
	}
	$first = mb_substr( $words[0], 0, 1 );
	$last  = count( $words ) > 1 ? mb_substr( $words[ count( $words ) - 1 ], 0, 1 ) : '';
	return mb_strtoupper( $first . $last );
}

/**
 * Inline SVG monogram. Deterministic per name, so a provider keeps the same mark everywhere.
 */
function careframe_monogram( string $name, int $size = 96 ): string {
	$initials = careframe_initials( $name );
	$seed     = abs( crc32( $name ) );
	$variant  = $seed % 4;
	$id       = 'fdm' . substr( md5( $name . $size ), 0, 8 );
	$shapes   = array(
		'<circle cx="78" cy="22" r="34" fill="var(--fd-accent)" opacity=".16"/><circle cx="14" cy="88" r="26" fill="var(--fd-accent)" opacity=".10"/>',
		'<rect x="52" y="-18" width="70" height="70" rx="18" transform="rotate(18 87 17)" fill="var(--fd-accent)" opacity=".14"/><circle cx="16" cy="84" r="22" fill="var(--fd-accent)" opacity=".10"/>',
		'<path d="M0 70 Q30 44 56 66 T100 56 V100 H0Z" fill="var(--fd-accent)" opacity=".14"/><circle cx="80" cy="20" r="14" fill="var(--fd-accent)" opacity=".12"/>',
		'<path d="M100 0 V58 A58 58 0 0 1 42 0Z" fill="var(--fd-accent)" opacity=".14"/><path d="M0 100 V62 A38 38 0 0 1 38 100Z" fill="var(--fd-accent)" opacity=".10"/>',
	);
	return sprintf(
		'<svg class="fd-monogram" width="%1$d" height="%1$d" viewBox="0 0 100 100" role="img" aria-label="%2$s" xmlns="http://www.w3.org/2000/svg"><clipPath id="%5$s"><rect width="100" height="100" rx="50"/></clipPath><g clip-path="url(#%5$s)"><rect width="100" height="100" fill="var(--fd-accent-soft)"/>%3$s</g><text x="50" y="50" dy=".35em" text-anchor="middle" font-family="var(--fd-font-display)" font-size="34" font-weight="600" fill="var(--fd-accent)">%4$s</text></svg>',
		$size,
		esc_attr( $name ),
		$shapes[ $variant ],
		esc_html( $initials ),
		esc_attr( $id )
	);
}

/**
 * Small inline icon set. Kept inline so no icon font or CDN is ever requested.
 */
function careframe_icon( string $name, int $size = 20 ): string {
	$paths = array(
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'pin'      => '<path d="M12 21s7-6.1 7-11.5A7 7 0 0 0 5 9.500C5 14.900 12 21 12 21Z"/><circle cx="12" cy="9.500" r="2.500"/>',
		'phone'    => '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
		'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
		'video'    => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>',
		'check'    => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
		'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		'alert'    => '<path d="M12 3 2 20h20L12 3Z"/><path d="M12 10v4M12 17v.500"/>',
		'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.500"/>',
		'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
		'heart'    => '<path d="M12 20s-7-4.400-7-10a4 4 0 0 1 7-2.600A4 4 0 0 1 19 10c0 5.600-7 10-7 10Z"/>',
		'home'     => '<path d="m3 11 9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1v-9Z"/>',
		'tool'     => '<path d="M14.500 6.500a4 4 0 0 0 5 5L11 20a2.100 2.100 0 0 1-3-3l8.500-8.500a4 4 0 0 0-2-2Z"/>',
		'users'    => '<circle cx="9" cy="8" r="3.500"/><path d="M2 20a7 7 0 0 1 14 0M16 4.500a3.500 3.500 0 0 1 0 7M18 14a6 6 0 0 1 4 6"/>',
		'file'     => '<path d="M6 3h8l4 4v14H6V3Z"/><path d="M14 3v4h4M9 13h6M9 17h6"/>',
		'chat'     => '<path d="M4 5h16v11H9l-5 4V5Z"/>',
		'shield'   => '<path d="M12 3 4 6v6c0 4.500 3.400 8 8 9 4.600-1 8-4.500 8-9V6l-8-3Z"/>',
		'bus'      => '<rect x="4" y="4" width="16" height="13" rx="2"/><path d="M4 11h16M8 17v3M16 17v3"/>',
		'spark'    => '<path d="M12 3v6M12 15v6M3 12h6M15 12h6"/>',
		'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
		'chevron'  => '<path d="m9 6 6 6-6 6"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		$name = 'spark';
	}
	return sprintf(
		'<svg class="fd-icon" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
		$size,
		$paths[ $name ]
	);
}

/**
 * Three-letter weekday keys in ISO order.
 *
 * @return string[]
 */
function careframe_weekdays(): array {
	return array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
}

/**
 * Localised weekday name for a key from careframe_weekdays().
 */
function careframe_weekday_label( string $key ): string {
	global $wp_locale;
	$index = array(
		'sun' => 0,
		'mon' => 1,
		'tue' => 2,
		'wed' => 3,
		'thu' => 4,
		'fri' => 5,
		'sat' => 6,
	);
	return isset( $index[ $key ] ) ? $wp_locale->get_weekday( $index[ $key ] ) : $key;
}
