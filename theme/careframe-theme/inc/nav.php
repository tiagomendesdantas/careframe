<?php
/**
 * Navigation: a walker that gives every submenu a real toggle button (no hover-only menus),
 * and a fallback for sites that have not assigned a menu yet.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

class Careframe_Theme_Nav_Walker extends Walker_Nav_Menu {

	/** @var int ID of the item whose submenu is about to open. */
	private $parent_id = 0;

	public function start_lvl( &$output, $depth = 0, $args = null ) {
		$output .= sprintf( '<ul class="sub-menu" id="cf-sub-%d">', $this->parent_id );
	}

	public function end_lvl( &$output, $depth = 0, $args = null ) {
		$output .= '</ul>';
	}

	public function start_el( &$output, $data_object, $depth = 0, $args = null, $current_object_id = 0 ) {
		parent::start_el( $output, $data_object, $depth, $args, $current_object_id );

		$has_children = ! empty( $this->has_children );
		$max_depth    = is_object( $args ) && isset( $args->depth ) ? (int) $args->depth : 0;
		if ( ! $has_children || ( $max_depth > 0 && $depth + 1 >= $max_depth ) ) {
			return;
		}

		$this->parent_id = (int) $data_object->ID;
		$output         .= sprintf(
			'<button type="button" class="cf-subtoggle" aria-expanded="false" aria-controls="cf-sub-%1$d"><span class="screen-reader-text">%2$s</span>%3$s</button>',
			$this->parent_id,
			/* translators: %s: menu item title. */
			esc_html( sprintf( __( 'Submenu for %s', 'careframe-theme' ), wp_strip_all_tags( $data_object->title ) ) ),
			careframe_theme_icon( 'chevron', 16 )
		);
	}
}

/**
 * Shown in the primary location until a menu is assigned: the site's top-level pages.
 */
function careframe_theme_menu_fallback( $args ): void {
	$items = wp_list_pages(
		array(
			'depth'       => 1,
			'title_li'    => '',
			'echo'        => false,
			'sort_column' => 'menu_order, post_title',
			'number'      => 6,
		)
	);
	if ( ! $items ) {
		return;
	}
	printf( '<ul id="%s" class="%s">%s</ul>', esc_attr( $args['menu_id'] ?? '' ), esc_attr( $args['menu_class'] ?? 'cf-menu' ), $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_list_pages() output.
}

/**
 * Mark the current item for assistive technology in the page fallback too.
 */
function careframe_theme_page_menu_aria( $attrs, $page, $depth, $args, $current_page ) {
	if ( (int) $page->ID === (int) $current_page ) {
		$attrs['aria-current'] = 'page';
	}
	return $attrs;
}
add_filter( 'page_menu_link_attributes', 'careframe_theme_page_menu_aria', 10, 5 );
