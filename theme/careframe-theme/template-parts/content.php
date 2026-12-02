<?php
/**
 * One post in a list.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'cf-entry' ); ?>>
	<?php if ( 'post' === get_post_type() ) : ?>
		<p class="cf-entry__meta"><?php careframe_theme_posted_on(); ?></p>
	<?php endif; ?>
	<h2 class="cf-entry__title"><a href="<?php the_permalink(); ?>" rel="bookmark"><?php the_title(); ?></a></h2>
	<div class="cf-entry__summary"><?php the_excerpt(); ?></div>
	<p class="cf-entry__more">
		<a href="<?php the_permalink(); ?>">
			<?php esc_html_e( 'Continue reading', 'careframe-theme' ); ?><span class="screen-reader-text">: <?php the_title(); ?></span>
		</a>
	</p>
</article>
