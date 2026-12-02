<?php
/**
 * Page not found.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( ! careframe_theme_elementor_location( 'single' ) ) :
	?>
	<div class="cf-shell cf-read cf-404">
		<p class="cf-404__code" aria-hidden="true">404</p>
		<h1><?php esc_html_e( 'That page is not here', 'careframe-theme' ); ?></h1>
		<p><?php esc_html_e( 'The link may be old, or the address may have a typo. Search the site, or start again from the home page.', 'careframe-theme' ); ?></p>
		<?php get_search_form(); ?>
		<p><a class="cf-btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to the home page', 'careframe-theme' ); ?></a></p>
	</div>
	<?php
endif;

get_footer();
