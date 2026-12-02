<?php
/**
 * The closing of <main>, the site footer, and the end of the document.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;
?>
</main>
<?php
if ( ! careframe_theme_elementor_location( 'footer' ) ) {
	get_template_part( 'template-parts/site-footer' );
}
wp_footer();
?>
</body>
</html>
