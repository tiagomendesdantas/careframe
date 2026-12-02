<?php
/**
 * Site footer: organisation details, hours, footer menu, small print.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

$careframe_org   = careframe_theme_org();
$careframe_hours = careframe_theme_hours_rows( $careframe_org['hours'] );
?>
<footer class="cf-footer">
	<div class="cf-shell cf-footer__grid">
		<div class="cf-footer__org">
			<p class="cf-footer__name"><?php echo esc_html( $careframe_org['name'] ); ?></p>
			<?php if ( '' !== $careframe_org['address'] ) : ?>
				<address class="cf-footer__address"><?php echo nl2br( esc_html( $careframe_org['address'] ) ); ?></address>
			<?php elseif ( '' !== get_bloginfo( 'description' ) ) : ?>
				<p class="cf-footer__tagline"><?php bloginfo( 'description' ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $careframe_org['phone'] ) : ?>
				<p class="cf-footer__phone">
					<a href="tel:<?php echo esc_attr( careframe_theme_tel( $careframe_org['phone'] ) ); ?>">
						<span class="screen-reader-text"><?php esc_html_e( 'Call', 'careframe-theme' ); ?></span>
						<?php echo esc_html( $careframe_org['phone'] ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>

		<?php if ( $careframe_hours ) : ?>
			<div class="cf-footer__hours">
				<h2 class="cf-footer__label"><?php esc_html_e( 'Hours', 'careframe-theme' ); ?></h2>
				<dl class="cf-hours">
					<?php foreach ( $careframe_hours as $careframe_row ) : ?>
						<div>
							<dt><?php echo esc_html( $careframe_row['days'] ); ?></dt>
							<dd><?php echo esc_html( $careframe_row['hours'] ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
			</div>
		<?php endif; ?>

		<?php if ( has_nav_menu( 'footer' ) ) : ?>
			<nav class="cf-footer__nav" aria-label="<?php esc_attr_e( 'Footer', 'careframe-theme' ); ?>">
				<h2 class="cf-footer__label"><?php esc_html_e( 'Explore', 'careframe-theme' ); ?></h2>
				<?php
				wp_nav_menu(
					array(
						'theme_location' => 'footer',
						'container'      => false,
						'menu_class'     => 'cf-footer__menu',
						'depth'          => 1,
					)
				);
				?>
			</nav>
		<?php endif; ?>
	</div>
	<div class="cf-shell cf-footer__base">
		<p><?php echo esc_html( careframe_theme_small_print() ); ?></p>
	</div>
</footer>
