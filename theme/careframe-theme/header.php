<?php
/**
 * Document head, skip link, site header, and the opening of <main>.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?> class="no-js">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="cf-skip" href="#main"><?php esc_html_e( 'Skip to content', 'careframe-theme' ); ?></a>
<?php
if ( ! careframe_theme_elementor_location( 'header' ) ) {
	get_template_part( 'template-parts/site-header' );
}
?>
<main id="main" class="cf-main" tabindex="-1">
