<?php
/**
 * Pages. A page built with Elementor or created by a Careframe preset is output edge to edge,
 * because its sections bring their own inner width and their own h1. Any other page gets a title
 * and a readable column.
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

	if ( careframe_theme_is_built_page() ) :
		?>
		<div id="post-<?php the_ID(); ?>" <?php post_class( 'cf-built' ); ?>>
			<?php the_content(); ?>
		</div>
		<?php
	else :
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( 'cf-page' ); ?>>
			<header class="cf-pagehead">
				<div class="cf-shell cf-read">
					<?php the_title( '<h1 class="cf-pagehead__title entry-title">', '</h1>' ); ?>
				</div>
			</header>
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
		</article>
		<?php
		if ( comments_open() || get_comments_number() ) {
			comments_template();
		}
	endif;
endwhile;

get_footer();
