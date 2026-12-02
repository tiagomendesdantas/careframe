<?php
/**
 * Search results.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( ! careframe_theme_elementor_location( 'archive' ) ) :
	?>
	<header class="cf-pagehead">
		<div class="cf-shell cf-read">
			<h1 class="cf-pagehead__title">
				<?php
				/* translators: %s: the words searched for. */
				printf( esc_html__( 'Results for “%s”', 'careframe-theme' ), esc_html( get_search_query() ) );
				?>
			</h1>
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
					'prev_text' => __( 'Previous', 'careframe-theme' ),
					'next_text' => __( 'Next', 'careframe-theme' ),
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
