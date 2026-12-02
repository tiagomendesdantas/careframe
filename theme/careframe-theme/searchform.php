<?php
/**
 * Search form with a visible label.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

$careframe_search_id = wp_unique_id( 'cf-search-' );
?>
<form role="search" method="get" class="cf-search" action="<?php echo esc_url( home_url( '/' ) ); ?>">
	<label for="<?php echo esc_attr( $careframe_search_id ); ?>"><?php esc_html_e( 'Search this site', 'careframe-theme' ); ?></label>
	<div class="cf-search__row">
		<input type="search" id="<?php echo esc_attr( $careframe_search_id ); ?>" name="s" value="<?php echo esc_attr( get_search_query() ); ?>">
		<button type="submit" class="cf-btn cf-btn--primary"><?php esc_html_e( 'Search', 'careframe-theme' ); ?></button>
	</div>
</form>
