<?php
/**
 * Notice bar and site header.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

$careframe_notice = trim( (string) get_theme_mod( 'careframe_notice', '' ) );
$careframe_org    = careframe_theme_org();
$careframe_cta    = careframe_theme_header_cta();
$careframe_phone  = get_theme_mod( 'careframe_header_phone', true ) ? $careframe_org['phone'] : '';
?>
<?php if ( '' !== $careframe_notice ) : ?>
	<aside class="cf-noticebar" aria-label="<?php esc_attr_e( 'Notice', 'careframe-theme' ); ?>">
		<p class="cf-shell"><?php echo careframe_theme_sanitize_notice( $careframe_notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised with wp_kses. ?></p>
	</aside>
<?php endif; ?>
<header class="cf-header">
	<div class="cf-shell cf-header__row">
		<div class="cf-brand">
			<?php if ( has_custom_logo() ) : ?>
				<?php the_custom_logo(); ?>
			<?php else : ?>
				<a class="cf-brand__name" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"<?php echo is_front_page() ? ' aria-current="page"' : ''; ?>><?php bloginfo( 'name' ); ?></a>
			<?php endif; ?>
		</div>

		<button type="button" class="cf-menu-toggle" aria-expanded="false" aria-controls="cf-panel">
			<span class="cf-menu-toggle__bars" aria-hidden="true"><span></span><span></span><span></span></span>
			<span class="cf-menu-toggle__label"><?php esc_html_e( 'Menu', 'careframe-theme' ); ?></span>
		</button>

		<div class="cf-header__panel" id="cf-panel">
			<nav class="cf-nav" aria-label="<?php esc_attr_e( 'Primary', 'careframe-theme' ); ?>">
				<?php
				wp_nav_menu(
					array(
						'theme_location' => 'primary',
						'container'      => false,
						'menu_id'        => 'cf-menu',
						'menu_class'     => 'cf-menu',
						'depth'          => 2,
						'walker'         => new Careframe_Theme_Nav_Walker(),
						'fallback_cb'    => 'careframe_theme_menu_fallback',
					)
				);
				?>
			</nav>

			<?php if ( '' !== $careframe_phone || ( '' !== $careframe_cta['label'] && '' !== $careframe_cta['url'] ) ) : ?>
				<div class="cf-header__actions">
					<?php if ( '' !== $careframe_phone ) : ?>
						<a class="cf-header__phone" href="tel:<?php echo esc_attr( careframe_theme_tel( $careframe_phone ) ); ?>">
							<?php echo careframe_theme_icon( 'phone', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
							<span class="screen-reader-text"><?php esc_html_e( 'Call', 'careframe-theme' ); ?></span>
							<span><?php echo esc_html( $careframe_phone ); ?></span>
						</a>
					<?php endif; ?>
					<?php if ( '' !== $careframe_cta['label'] && '' !== $careframe_cta['url'] ) : ?>
						<a class="cf-btn cf-btn--primary cf-header__cta" href="<?php echo esc_url( $careframe_cta['url'] ); ?>"><?php echo esc_html( $careframe_cta['label'] ); ?></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</header>
