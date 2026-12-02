<?php
/**
 * Provider profile page. Copy to <theme>/careframe/single-provider.php to customise.
 *
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main id="primary" class="fd-main">
	<?php
	while ( have_posts() ) {
		the_post();
		echo Careframe\Directory\Renderer::profile( get_post() ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderer.
	}
	?>
</main>
<?php
get_footer();
