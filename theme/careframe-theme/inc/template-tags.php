<?php
/**
 * Helpers the templates call.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Organisation details for the header and footer. They come from the Careframe plugin's settings
 * when it is active, and from the site title otherwise.
 *
 * @return array{name:string,phone:string,address:string,hours:array}
 */
function careframe_theme_org(): array {
	$org = array(
		'name'    => get_bloginfo( 'name' ),
		'phone'   => '',
		'address' => '',
		'hours'   => array(),
	);

	if ( class_exists( '\Careframe\Settings' ) ) {
		$name           = trim( (string) \Careframe\Settings::get( 'business_name', '' ) );
		$org['name']    = '' !== $name ? $name : $org['name'];
		$org['phone']   = trim( (string) \Careframe\Settings::get( 'phone', '' ) );
		$org['address'] = trim( (string) \Careframe\Settings::get( 'address', '' ) );
		$hours          = \Careframe\Settings::hours();
		$org['hours']   = is_array( $hours ) ? $hours : array();
	}

	/**
	 * Filter the organisation details shown by the theme.
	 */
	return (array) apply_filters( 'careframe_theme_org', $org );
}

/**
 * A phone number reduced to what a tel: link accepts.
 */
function careframe_theme_tel( string $phone ): string {
	return preg_replace( '/[^0-9+]/', '', $phone );
}

/**
 * A clock time such as "09:00" in the site's time format.
 */
function careframe_theme_format_time( string $time ): string {
	$stamp = strtotime( '1970-01-02 ' . $time . ':00 UTC' );
	return false === $stamp ? $time : date_i18n( get_option( 'time_format' ), $stamp, true );
}

/**
 * Opening hours grouped into rows: consecutive days with the same hours share a row
 * ("Mon – Fri", "9:00 am – 5:00 pm").
 *
 * @param array $hours Weekday key => list of [ open, close ] pairs.
 * @return array<int,array{days:string,hours:string}>
 */
function careframe_theme_hours_rows( array $hours ): array {
	global $wp_locale;

	$order = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
	$index = array(
		'sun' => 0,
		'mon' => 1,
		'tue' => 2,
		'wed' => 3,
		'thu' => 4,
		'fri' => 5,
		'sat' => 6,
	);

	$any    = false;
	$groups = array();
	foreach ( $order as $day ) {
		$parts = array();
		foreach ( (array) ( $hours[ $day ] ?? array() ) as $pair ) {
			if ( is_array( $pair ) && 2 === count( $pair ) ) {
				$parts[] = careframe_theme_format_time( (string) $pair[0] ) . ' – ' . careframe_theme_format_time( (string) $pair[1] );
			}
		}
		$any  = $any || (bool) $parts;
		$text = $parts ? implode( ', ', $parts ) : __( 'Closed', 'careframe-theme' );
		$last = count( $groups ) - 1;
		if ( $last >= 0 && $groups[ $last ]['hours'] === $text ) {
			$groups[ $last ]['to'] = $day;
		} else {
			$groups[] = array(
				'from'  => $day,
				'to'    => $day,
				'hours' => $text,
			);
		}
	}

	if ( ! $any ) {
		return array();
	}

	$rows = array();
	foreach ( $groups as $group ) {
		$from   = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $index[ $group['from'] ] ) );
		$to     = $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $index[ $group['to'] ] ) );
		$rows[] = array(
			'days'  => $group['from'] === $group['to'] ? $from : $from . ' – ' . $to,
			'hours' => $group['hours'],
		);
	}
	return $rows;
}

/**
 * The header call to action: the Customizer value when set, else the active design's.
 *
 * @return array{label:string,url:string}
 */
function careframe_theme_header_cta(): array {
	$design = careframe_theme_design();
	$label  = trim( (string) get_theme_mod( 'careframe_cta_label', '' ) );
	$url    = trim( (string) get_theme_mod( 'careframe_cta_url', '' ) );
	return array(
		'label' => '' !== $label ? $label : $design['header_cta']['label'],
		'url'   => '' !== $url ? $url : $design['header_cta']['url'],
	);
}

/**
 * Whether a page lays itself out edge to edge: built with Elementor, or created by a Careframe
 * preset (whose sections carry their own inner width).
 */
function careframe_theme_is_built_page( int $post_id = 0 ): bool {
	$post_id = $post_id ? $post_id : (int) get_the_ID();
	$built   = false;

	if ( $post_id ) {
		if ( '' !== (string) get_post_meta( $post_id, '_fd_preset_key', true ) ) {
			$built = true;
		} elseif ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
			$document = \Elementor\Plugin::$instance->documents->get( $post_id );
			$built    = $document && $document->is_built_with_elementor();
		}
	}

	/**
	 * Filter whether a page is output full width, without the theme's title and reading column.
	 */
	return (bool) apply_filters( 'careframe_theme_is_built_page', $built, $post_id );
}

/**
 * Footer small print. `{year}` and `{name}` are replaced.
 */
function careframe_theme_small_print(): string {
	$org  = careframe_theme_org();
	$text = trim( (string) get_theme_mod( 'careframe_small_print', '' ) );
	if ( '' === $text ) {
		/* translators: 1: year, 2: organisation name. */
		$text = sprintf( __( '© %1$s %2$s. All rights reserved.', 'careframe-theme' ), '{year}', '{name}' );
	}
	return str_replace( array( '{year}', '{name}' ), array( gmdate( 'Y' ), $org['name'] ), $text );
}

/**
 * Small inline icons, so the theme requests no icon font.
 */
function careframe_theme_icon( string $name, int $size = 20 ): string {
	$paths = array(
		'phone'   => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
		'chevron' => '<path d="m6 9 6 6 6-6"/>',
		'search'  => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return sprintf(
		'<svg class="cf-icon" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
		$size,
		$paths[ $name ]
	);
}

/**
 * Date line for a post.
 */
function careframe_theme_posted_on(): void {
	printf(
		'<time class="cf-date" datetime="%1$s">%2$s</time>',
		esc_attr( get_the_date( DATE_W3C ) ),
		esc_html( get_the_date() )
	);
}

/**
 * Body class for pages that lay themselves out edge to edge, so the footer can sit flush
 * against their last section.
 */
function careframe_theme_built_body_class( array $classes ): array {
	if ( is_singular() && careframe_theme_is_built_page( (int) get_queried_object_id() ) ) {
		$classes[] = 'careframe-built';
	}
	return $classes;
}
add_filter( 'body_class', 'careframe_theme_built_body_class' );
