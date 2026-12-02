<?php
/**
 * Setup: pick the preset that matches the organisation and apply it.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Presets\Presets;

defined( 'ABSPATH' ) || exit;

class Setup_Page {

	const SLUG = 'careframe-setup';

	public static function init(): void {
		add_action( 'admin_post_fd_apply_preset', array( __CLASS__, 'handle_apply' ) );
	}

	public static function render(): void {
		Admin::require_cap( 'fd_manage_settings' );
		$current   = (string) get_option( 'fdk_preset', '' );
		$presets   = Presets::available();
		$elementor = did_action( 'elementor/loaded' );
		$theme     = wp_get_theme();

		Admin::open( __( 'Setup', 'careframe' ), __( 'A preset builds a working site for one kind of organisation: pages, menus, forms, a sample directory, routing rules and the design. Everything it creates can be edited or deleted afterwards.', 'careframe' ) );
		?>
		<?php if ( ! $elementor ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'Elementor is not active. The preset pages will still work, built from shortcodes; activate the free Elementor plugin first if you want to edit them visually.', 'careframe' ); ?></p></div>
		<?php endif; ?>
		<?php if ( 'careframe-theme' !== $theme->get_stylesheet() && 'careframe-theme' !== $theme->get_template() ) : ?>
			<div class="notice notice-info inline"><p><?php esc_html_e( 'The Careframe theme is not active. Presets work with any theme, but the fonts, header and footer in the demo come from the Careframe theme.', 'careframe' ); ?></p></div>
		<?php endif; ?>

		<div class="fd-presets">
			<?php foreach ( $presets as $slug => $preset ) : ?>
				<?php $tokens = $preset['design']['tokens'] ?? array(); ?>
				<section class="fd-preset<?php echo $current === $slug ? ' is-current' : ''; ?>">
					<div class="fd-preset__swatch" style="background:<?php echo esc_attr( $tokens['bg'] ?? '#fff' ); ?>;color:<?php echo esc_attr( $tokens['ink'] ?? '#111' ); ?>;border-color:<?php echo esc_attr( $tokens['line'] ?? '#ddd' ); ?>">
						<span style="background:<?php echo esc_attr( $tokens['accent'] ?? '#333' ); ?>"></span>
						<span style="background:<?php echo esc_attr( $tokens['accent_soft'] ?? '#eee' ); ?>"></span>
						<span style="background:<?php echo esc_attr( $tokens['highlight'] ?? '#ccc' ); ?>"></span>
						<strong><?php echo esc_html( $preset['meta']['sample'] ?? '' ); ?></strong>
					</div>
					<h2><?php echo esc_html( $preset['meta']['name'] ?? $slug ); ?></h2>
					<p><?php echo esc_html( $preset['meta']['description'] ?? '' ); ?></p>
					<ul class="fd-preset__list">
						<?php foreach ( (array) ( $preset['meta']['includes'] ?? array() ) as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'fd_apply_preset' ); ?>
						<input type="hidden" name="action" value="fd_apply_preset">
						<input type="hidden" name="preset" value="<?php echo esc_attr( $slug ); ?>">
						<p><label><input type="checkbox" name="sample" value="1" checked> <?php esc_html_e( 'Include the sample directory entries and services', 'careframe' ); ?></label></p>
						<p><label><input type="checkbox" name="front" value="1" <?php checked( '' === $current ); ?>> <?php esc_html_e( 'Make the preset home page the site front page', 'careframe' ); ?></label></p>
						<?php submit_button( $current === $slug ? __( 'Apply again', 'careframe' ) : __( 'Apply this preset', 'careframe' ), $current === $slug ? 'secondary' : 'primary', '', false ); ?>
						<?php if ( $current === $slug ) : ?>
							<span class="fd-preset__current"><?php esc_html_e( 'Applied', 'careframe' ); ?></span>
						<?php endif; ?>
					</form>
				</section>
			<?php endforeach; ?>
		</div>

		<h2><?php esc_html_e( 'What applying a preset does', 'careframe' ); ?></h2>
		<ul class="ul-disc">
			<li><?php esc_html_e( 'Creates the preset pages and forms, or updates the ones it created before. Pages and forms you made yourself are never touched.', 'careframe' ); ?></li>
			<li><?php esc_html_e( 'Sets the wording, the design and the routing rules to the preset. Applying a preset again resets those three.', 'careframe' ); ?></li>
			<li><?php esc_html_e( 'Sample names, phone numbers and addresses are fictional. Replace them before you publish.', 'careframe' ); ?></li>
		</ul>
		<?php
		Admin::close();
	}

	public static function handle_apply(): void {
		Admin::require_cap( 'fd_manage_settings' );
		check_admin_referer( 'fd_apply_preset' );
		$slug   = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		$result = Presets::apply(
			$slug,
			array(
				'sample' => ! empty( $_POST['sample'] ),
				'front'  => ! empty( $_POST['front'] ),
			)
		);
		if ( is_wp_error( $result ) ) {
			Admin::set_flash( $result->get_error_message(), 'error' );
		} else {
			Admin::set_flash(
				sprintf(
					/* translators: 1: number of pages, 2: number of forms, 3: number of directory entries. */
					__( 'Preset applied: %1$d pages, %2$d forms and %3$d directory entries are in place.', 'careframe' ),
					$result['pages'],
					$result['forms'],
					$result['providers']
				)
			);
		}
		Admin::redirect( self::SLUG );
	}
}
