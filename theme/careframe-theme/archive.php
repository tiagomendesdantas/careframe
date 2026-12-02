<?php
/**
 * Archives: category, tag, author, date.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( ! careframe_theme_elementor_location( 'archive' ) ) :
	?>
	<header class="cf-pagehead">
		<div class="cf-shell cf-read">
			<?php the_archive_title( '<h1 class="cf-pagehead__title">', '</h1>' ); ?>
			<?php the_archive_description( '<div class="cf-pagehead__intro">', '</div>' ); ?>
		</div>
	</header>
	<div class="cf-shell cf-read cf-list">
		<?php
		if ( have_posts() ) {
			while ( have_posts() ) {
				the_post();
				get_template_part( 'template-parts/content' );
			}
			the_posts_pagination(
				array(
					'prev_text' => __( 'Newer', 'careframe-theme' ),
					'next_text' => __( 'Older', 'careframe-theme' ),
				)
			);
		} else {
			get_template_part( 'template-parts/content', 'none' );
		}
		?>
	</div>
	<?php
endif;

get_footer();
