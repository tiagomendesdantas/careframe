<?php
/**
 * Shown when a list has nothing in it.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="cf-none">
	<?php if ( is_search() ) : ?>
		<p><?php esc_html_e( 'Nothing matched that search. Try a different word, or fewer words.', 'careframe-theme' ); ?></p>
		<?php get_search_form(); ?>
	<?php else : ?>
		<p><?php esc_html_e( 'There is nothing here yet.', 'careframe-theme' ); ?></p>
	<?php endif; ?>
</div>
