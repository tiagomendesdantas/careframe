<?php
/**
 * Settings page.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Audit;
use Careframe\Hours;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Settings_Page {

	const SLUG = 'careframe-settings';

	public static function init(): void {
		add_action( 'admin_post_fd_save_settings', array( __CLASS__, 'handle_save' ) );
	}

	private static function text( string $key, string $label, string $help = '', string $type = 'text', string $class = 'regular-text' ): void {
		printf(
			'<tr><th scope="row"><label for="fd_%1$s">%2$s</label></th><td><input type="%3$s" class="%4$s" id="fd_%1$s" name="fd[%1$s]" value="%5$s">%6$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( $class ),
			esc_attr( (string) Settings::get( $key, '' ) ),
			'' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	private static function number( string $key, string $label, string $help, int $min, int $max ): void {
		printf(
			'<tr><th scope="row"><label for="fd_%1$s">%2$s</label></th><td><input type="number" class="small-text" id="fd_%1$s" name="fd[%1$s]" value="%3$d" min="%4$d" max="%5$d"><p class="description">%6$s</p></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			(int) Settings::get( $key, 0 ),
			(int) $min,
			(int) $max,
			esc_html( $help )
		);
	}

	private static function checkbox( string $key, string $label, string $text ): void {
		printf(
			'<tr><th scope="row">%2$s</th><td><label><input type="checkbox" name="fd[%1$s]" value="1" %3$s> %4$s</label></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			checked( (bool) Settings::get( $key, 0 ), true, false ),
			esc_html( $text )
		);
	}

	public static function render(): void {
		Admin::require_cap( 'fd_manage_settings' );
		$hours = Settings::hours();
		Admin::open( __( 'Settings', 'careframe' ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'fd_save_settings' ); ?>
			<input type="hidden" name="action" value="fd_save_settings">

			<h2><?php esc_html_e( 'Organisation', 'careframe' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Shown in the Contact & Hours widget, the footer and emails.', 'careframe' ); ?></p>
			<table class="form-table" role="presentation"><tbody>
				<?php
				self::text( 'business_name', __( 'Name', 'careframe' ) );
				self::text( 'phone', __( 'Phone', 'careframe' ), '', 'tel' );
				self::text( 'email', __( 'Public email', 'careframe' ), '', 'email' );
				?>
				<tr><th scope="row"><label for="fd_address"><?php esc_html_e( 'Address', 'careframe' ); ?></label></th><td><textarea id="fd_address" name="fd[address]" rows="3" class="regular-text"><?php echo esc_textarea( (string) Settings::get( 'address', '' ) ); ?></textarea></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Opening hours', 'careframe' ); ?></th><td>
					<table class="fd-hours-table"><tbody>
					<?php foreach ( careframe_weekdays() as $day ) : ?>
						<tr><th scope="row"><label for="fd_hours_<?php echo esc_attr( $day ); ?>"><?php echo esc_html( careframe_weekday_label( $day ) ); ?></label></th><td><input type="text" class="regular-text" id="fd_hours_<?php echo esc_attr( $day ); ?>" name="fd_hours[<?php echo esc_attr( $day ); ?>]" value="<?php echo esc_attr( Hours::format_ranges( $hours[ $day ] ?? array() ) ); ?>" placeholder="09:00-17:00"></td></tr>
					<?php endforeach; ?>
					</tbody></table>
					<p class="description"><?php esc_html_e( '24-hour times, for example 09:00-12:00, 13:00-17:00. Leave empty when closed.', 'careframe' ); ?></p>
				</td></tr>
			</tbody></table>

			<h2><?php esc_html_e( 'Notifications', 'careframe' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<?php self::text( 'notify_emails', __( 'Send notices to', 'careframe' ), __( 'One or more addresses, separated by commas. Notices say that something arrived and link to the inbox; they never contain the answers.', 'careframe' ), 'text', 'large-text' ); ?>
			</tbody></table>

			<h2><?php esc_html_e( 'Forms and privacy', 'careframe' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<?php
				self::number( 'retention_days', __( 'Delete submissions after (days)', 'careframe' ), __( '0 keeps them until someone deletes them. A form can set its own period.', 'careframe' ), 0, 3650 );
				self::number( 'rate_limit_per_hour', __( 'Submissions per hour, per visitor', 'careframe' ), __( 'Per form. 0 turns the limit off.', 'careframe' ), 0, 500 );
				self::number( 'min_fill_seconds', __( 'Minimum seconds to fill a form', 'careframe' ), __( 'Faster submissions are treated as automated.', 'careframe' ), 0, 60 );
				self::number( 'upload_max_mb', __( 'Largest upload (MB)', 'careframe' ), __( 'Per file. Your server may impose a lower limit.', 'careframe' ), 1, 100 );
				self::text( 'upload_types', __( 'Accepted file types', 'careframe' ), __( 'Extensions separated by commas. Supported: pdf, jpg, jpeg, png, gif, webp, heic, doc, docx, xls, xlsx, txt, rtf, odt.', 'careframe' ) );
				self::text( 'turnstile_site_key', __( 'Turnstile site key', 'careframe' ), __( 'Optional. Adds Cloudflare Turnstile to every form. This is the only feature that contacts a third party from your pages.', 'careframe' ) );
				?>
				<tr><th scope="row"><label for="fd_turnstile_secret"><?php esc_html_e( 'Turnstile secret key', 'careframe' ); ?></label></th><td>
					<input type="password" class="regular-text" id="fd_turnstile_secret" name="fd[turnstile_secret]" value="" autocomplete="new-password" placeholder="<?php echo '' !== (string) Settings::get( 'turnstile_secret', '' ) ? esc_attr__( 'A secret is saved. Type to replace it.', 'careframe' ) : ''; ?>">
					<?php if ( '' !== (string) Settings::get( 'turnstile_secret', '' ) ) : ?>
						<label><input type="checkbox" name="fd_clear_turnstile" value="1"> <?php esc_html_e( 'Remove the saved secret', 'careframe' ); ?></label>
					<?php endif; ?>
				</td></tr>
			</tbody></table>

			<h2><?php esc_html_e( 'Booking', 'careframe' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<tr><th scope="row"><label for="fd_booking_step"><?php esc_html_e( 'Offer start times every', 'careframe' ); ?></label></th><td>
					<select id="fd_booking_step" name="fd[booking_step]">
						<?php foreach ( array( 10, 15, 20, 30, 60 ) as $step ) : ?>
							<option value="<?php echo (int) $step; ?>" <?php selected( (int) Settings::get( 'booking_step', 30 ), $step ); ?>><?php /* translators: %d: minutes. */ echo esc_html( sprintf( __( '%d minutes', 'careframe' ), $step ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</td></tr>
				<?php
				self::number( 'booking_min_notice_hours', __( 'Minimum notice (hours)', 'careframe' ), __( 'How soon before the start an appointment can still be booked.', 'careframe' ), 0, 720 );
				self::number( 'booking_max_days', __( 'Bookable up to (days ahead)', 'careframe' ), '', 1, 365 );
				self::number( 'booking_reminder_hours', __( 'Send a reminder (hours before)', 'careframe' ), __( '0 sends no reminder.', 'careframe' ), 0, 168 );
				self::checkbox( 'booking_auto_confirm', __( 'Confirmation', 'careframe' ), __( 'Confirm bookings automatically. When off, each booking waits for staff to confirm it.', 'careframe' ) );
				?>
			</tbody></table>

			<h2><?php esc_html_e( 'Directory', 'careframe' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<?php self::number( 'directory_per_page', __( 'Results per page', 'careframe' ), '', 1, 48 ); ?>
			</tbody></table>

			<h2><?php esc_html_e( 'Uninstall', 'careframe' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<?php self::checkbox( 'delete_data_on_uninstall', __( 'Data', 'careframe' ), __( 'Delete every submission, document, appointment and setting when the plugin is deleted.', 'careframe' ) ); ?>
			</tbody></table>

			<?php submit_button(); ?>
		</form>
		<?php
		Admin::close();
	}

	public static function handle_save(): void {
		Admin::require_cap( 'fd_manage_settings' );
		check_admin_referer( 'fd_save_settings' );

		$raw   = isset( $_POST['fd'] ) && is_array( $_POST['fd'] ) ? wp_unslash( $_POST['fd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per key below.
		$clean = array();

		foreach ( array( 'business_name', 'phone', 'notify_emails', 'upload_types', 'turnstile_site_key' ) as $key ) {
			$clean[ $key ] = isset( $raw[ $key ] ) ? sanitize_text_field( (string) $raw[ $key ] ) : '';
		}
		$clean['email']   = isset( $raw['email'] ) ? sanitize_email( (string) $raw['email'] ) : '';
		$clean['address'] = isset( $raw['address'] ) ? sanitize_textarea_field( (string) $raw['address'] ) : '';

		$ranges = array(
			'retention_days'           => array( 0, 3650 ),
			'rate_limit_per_hour'      => array( 0, 500 ),
			'min_fill_seconds'         => array( 0, 60 ),
			'upload_max_mb'            => array( 1, 100 ),
			'booking_min_notice_hours' => array( 0, 720 ),
			'booking_max_days'         => array( 1, 365 ),
			'booking_reminder_hours'   => array( 0, 168 ),
			'directory_per_page'       => array( 1, 48 ),
		);
		foreach ( $ranges as $key => $range ) {
			$clean[ $key ] = max( $range[0], min( $range[1], isset( $raw[ $key ] ) ? (int) $raw[ $key ] : $range[0] ) );
		}
		$step                  = isset( $raw['booking_step'] ) ? (int) $raw['booking_step'] : 30;
		$clean['booking_step'] = in_array( $step, array( 10, 15, 20, 30, 60 ), true ) ? $step : 30;

		foreach ( array( 'booking_auto_confirm', 'delete_data_on_uninstall' ) as $key ) {
			$clean[ $key ] = empty( $raw[ $key ] ) ? 0 : 1;
		}

		$hours          = isset( $_POST['fd_hours'] ) && is_array( $_POST['fd_hours'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['fd_hours'] ) ) : array();
		$clean['hours'] = Hours::parse_week( $hours );

		if ( ! empty( $_POST['fd_clear_turnstile'] ) ) {
			$clean['turnstile_secret'] = '';
		} elseif ( isset( $raw['turnstile_secret'] ) && '' !== trim( (string) $raw['turnstile_secret'] ) ) {
			$clean['turnstile_secret'] = sanitize_text_field( (string) $raw['turnstile_secret'] );
		}

		Settings::update( $clean );
		Audit::log( 'settings', 0, 'settings' );
		Admin::set_flash( __( 'Settings saved.', 'careframe' ) );
		Admin::redirect( self::SLUG );
	}
}
