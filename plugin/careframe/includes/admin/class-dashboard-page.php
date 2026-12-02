<?php
/**
 * Overview page.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Directory\Post_Types;
use Careframe\Forms\Submissions;
use Careframe\Installer;

defined( 'ABSPATH' ) || exit;

class Dashboard_Page {

	public static function render(): void {
		Admin::require_cap( 'fd_view_submissions' );
		global $wpdb;

		$counts    = Submissions::counts();
		$new       = (int) ( $counts['new'] ?? 0 );
		$open      = array_sum( $counts ) - (int) ( $counts['closed'] ?? 0 );
		$providers = wp_count_posts( Post_Types::PROVIDER );
		$upcoming  = 0;
		if ( current_user_can( 'fd_view_appointments' ) ) {
			$table = Installer::table( 'appointments' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$upcoming = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE start_utc >= %s AND status IN ('pending','confirmed')", careframe_now() ) );
		}
		$preset = (string) get_option( 'fdk_preset', '' );

		Admin::open( __( 'Careframe', 'careframe' ) );
		?>
		<div class="fd-tiles">
			<a class="fd-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=careframe-inbox&status=new' ) ); ?>">
				<span class="fd-tile__value"><?php echo esc_html( number_format_i18n( $new ) ); ?></span>
				<span class="fd-tile__label"><?php esc_html_e( 'New submissions', 'careframe' ); ?></span>
			</a>
			<a class="fd-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=careframe-inbox' ) ); ?>">
				<span class="fd-tile__value"><?php echo esc_html( number_format_i18n( max( 0, $open ) ) ); ?></span>
				<span class="fd-tile__label"><?php esc_html_e( 'Open in the inbox', 'careframe' ); ?></span>
			</a>
			<?php if ( current_user_can( 'fd_view_appointments' ) ) : ?>
				<a class="fd-tile" href="<?php echo esc_url( admin_url( 'admin.php?page=careframe-appointments' ) ); ?>">
					<span class="fd-tile__value"><?php echo esc_html( number_format_i18n( $upcoming ) ); ?></span>
					<span class="fd-tile__label"><?php esc_html_e( 'Upcoming appointments', 'careframe' ); ?></span>
				</a>
			<?php endif; ?>
			<?php if ( current_user_can( 'edit_posts' ) ) : ?>
				<a class="fd-tile" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Post_Types::PROVIDER ) ); ?>">
					<span class="fd-tile__value"><?php echo esc_html( number_format_i18n( (int) ( $providers->publish ?? 0 ) ) ); ?></span>
					<span class="fd-tile__label"><?php echo esc_html( careframe_term( 'provider_plural' ) ); ?></span>
				</a>
			<?php endif; ?>
		</div>

		<?php if ( current_user_can( 'fd_manage_settings' ) ) : ?>
			<?php if ( '' === $preset ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'No preset has been applied yet. A preset creates the pages, forms, sample directory and design for one kind of organisation.', 'careframe' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=careframe-setup' ) ); ?>"><?php esc_html_e( 'Choose a preset', 'careframe' ); ?></a>
				</p></div>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Privacy and security checklist', 'careframe' ); ?></h2>
			<?php Checklist::render(); ?>
		<?php endif; ?>
		<?php
		Admin::close();
	}
}
