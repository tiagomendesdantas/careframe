<?php
/**
 * A single post.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	if ( careframe_theme_elementor_location( 'single' ) ) {
		continue;
	}
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'cf-page' ); ?>>
		<header class="cf-pagehead">
			<div class="cf-shell cf-read">
				<?php if ( 'post' === get_post_type() ) : ?>
					<p class="cf-entry__meta"><?php careframe_theme_posted_on(); ?></p>
				<?php endif; ?>
				<?php the_title( '<h1 class="cf-pagehead__title entry-title">', '</h1>' ); ?>
			</div>
		</header>
		<?php if ( has_post_thumbnail() ) : ?>
			<figure class="cf-shell cf-read cf-featured"><?php the_post_thumbnail( 'large' ); ?></figure>
		<?php endif; ?>
		<div class="cf-shell cf-read entry-content">
			<?php
			the_content();
			wp_link_pages(
				array(
					'before' => '<nav class="cf-pagelinks" aria-label="' . esc_attr__( 'Page', 'careframe-theme' ) . '">',
					'after'  => '</nav>',
				)
			);
			?>
		</div>
		<footer class="cf-shell cf-read cf-entry__footer">
			<?php the_tags( '<p class="cf-tags"><span class="screen-reader-text">' . esc_html__( 'Tags:', 'careframe-theme' ) . ' </span>', ' ', '</p>' ); ?>
			<?php
			the_post_navigation(
				array(
					'prev_text' => '<span class="cf-postnav__label">' . esc_html__( 'Previous', 'careframe-theme' ) . '</span> %title',
					'next_text' => '<span class="cf-postnav__label">' . esc_html__( 'Next', 'careframe-theme' ) . '</span> %title',
				)
			);
			?>
		</footer>
	</article>
	<?php
	if ( comments_open() || get_comments_number() ) {
		comments_template();
	}
endwhile;

get_footer();
