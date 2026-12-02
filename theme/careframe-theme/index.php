<?php
/**
 * Fallback template and the posts page.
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
				if ( is_home() && ! is_front_page() ) {
					single_post_title();
				} else {
					esc_html_e( 'Latest', 'careframe-theme' );
				}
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
