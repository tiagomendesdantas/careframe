<?php
/**
 * Booking component markup. The steps themselves are drawn by assets/js/booking.js; the server
 * sends the shell, the wording and a fallback for visitors without JavaScript.
 *
 * @package Careframe
 */

namespace Careframe\Booking;

use Careframe\Assets;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Renderer {

	/**
	 * @param array $atts provider (int, fix the provider), service (int, fix the service), heading (string).
	 */
	public static function render( array $atts = array() ): string {
		$atts = array_merge(
			array(
				'provider' => 0,
				'service'  => 0,
				'heading'  => '',
			),
			$atts
		);
		$provider = absint( $atts['provider'] );
		$service  = absint( $atts['service'] );
		$heading  = trim( (string) $atts['heading'] );

		Assets::enqueue( 'booking' );

		$phone   = (string) Settings::get( 'phone', '' );
		$email   = (string) Settings::get( 'email', '' );
		$contact = array();
		if ( '' !== $phone ) {
			$contact[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>';
		}
		if ( '' !== $email ) {
			$contact[] = '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>';
		}
		$contact_html = implode( ' · ', $contact );

		if ( ( $provider && ! Appointments::is_bookable_provider( $provider ) ) || ( $service && ! Appointments::is_bookable_service( $service ) ) ) {
			return self::unavailable( $heading, $contact_html );
		}

		$config = array(
			'provider'     => $provider,
			'service'      => $service,
			'siteTimezone' => wp_timezone_string(),
			'contact'      => wp_strip_all_tags( implode( ' · ', array_filter( array( $phone, $email ) ) ) ),
			'i18n'         => self::strings(),
		);

		ob_start();
		?>
		<div class="fd fd-booking" data-fd-booking data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="fd-booking__heading"><?php echo esc_html( $heading ); ?></h2>
			<?php endif; ?>
			<ol class="fd-progress" data-fd-progress aria-hidden="true"></ol>
			<p class="fd-visually-hidden" data-fd-status role="status" aria-live="polite"></p>
			<div class="fd-booking__panel" data-fd-panel>
				<p class="fd-booking__loading fd-muted"><?php esc_html_e( 'Loading available times…', 'careframe' ); ?></p>
			</div>
			<noscript>
				<div class="fd-notice fd-notice--info">
					<?php echo careframe_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p>
						<?php
						esc_html_e( 'Online booking needs JavaScript.', 'careframe' );
						if ( '' !== $contact_html ) {
							echo ' ';
							printf(
								/* translators: %s: phone number and/or e-mail address. */
								esc_html__( 'You can also reach us at %s.', 'careframe' ),
								wp_kses_post( $contact_html )
							);
						}
						?>
					</p>
				</div>
			</noscript>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	private static function unavailable( string $heading, string $contact_html ): string {
		ob_start();
		?>
		<div class="fd fd-booking">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="fd-booking__heading"><?php echo esc_html( $heading ); ?></h2>
			<?php endif; ?>
			<div class="fd-notice fd-notice--info">
				<?php echo careframe_icon( 'info' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p>
					<?php
					esc_html_e( 'Online booking is not available here.', 'careframe' );
					if ( '' !== $contact_html ) {
						echo ' ';
						printf(
							/* translators: %s: phone number and/or e-mail address. */
							esc_html__( 'Please contact us at %s.', 'careframe' ),
							wp_kses_post( $contact_html )
						);
					}
					?>
				</p>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Wording used by the script. Placeholders are filled in the browser.
	 *
	 * @return array<string,string>
	 */
	private static function strings(): array {
		return array(
			'unavailable'    => __( 'Online booking is not available right now.', 'careframe' ),
			/* translators: %s: phone number and/or e-mail address. */
			'contact'        => __( 'Please contact us at %1$s.', 'careframe' ),
			'loadError'      => __( 'We could not load the available times. Please try again.', 'careframe' ),
			'retry'          => __( 'Try again', 'careframe' ),
			'chooseService'  => __( 'What would you like to book?', 'careframe' ),
			'chooseProvider' => __( 'Who would you like to see?', 'careframe' ),
			'anyProvider'    => __( 'First available', 'careframe' ),
			'anyHint'        => __( 'We will match you with whoever is free at the time you pick.', 'careframe' ),
			'chooseTime'     => __( 'Choose a day and time', 'careframe' ),
			/* translators: %1$s: number of minutes. */
			'minutes'        => __( '%1$s min', 'careframe' ),
			/* translators: %1$s: timezone, for example "New York (EST)". */
			'timesShownIn'   => __( 'Times are shown in %1$s time.', 'careframe' ),
			/* translators: %1$s: timezone, for example "New York (EST)". */
			'showIn'         => __( 'Show in %1$s time', 'careframe' ),
			'previousWeek'   => __( 'Earlier days', 'careframe' ),
			'nextWeek'       => __( 'Later days', 'careframe' ),
			'days'           => __( 'Days', 'careframe' ),
			'loadingTimes'   => __( 'Loading times…', 'careframe' ),
			'noTimesRange'   => __( 'No times are open on these days.', 'careframe' ),
			'noTimesDay'     => __( 'No times are open on this day.', 'careframe' ),
			'noTimesAtAll'   => __( 'No times are open for booking at the moment.', 'careframe' ),
			/* translators: %1$s: a date, for example "Monday, December 14". */
			'nextAvailable'  => __( 'Go to the next opening: %1$s', 'careframe' ),
			/* translators: %1$s: a date, for example "Monday, December 14". */
			'timesOn'        => __( 'Times on %1$s', 'careframe' ),
			/* translators: %1$s: number of open times. */
			'timesCount'     => __( '%1$s times open', 'careframe' ),
			'noneOpen'       => __( 'none open', 'careframe' ),
			'yourDetails'    => __( 'Your details', 'careframe' ),
			'name'           => __( 'Full name', 'careframe' ),
			'email'          => __( 'E-mail', 'careframe' ),
			'emailHint'      => __( 'We send the confirmation and the link to cancel here.', 'careframe' ),
			'phone'          => __( 'Phone', 'careframe' ),
			'note'           => __( 'Anything we should know?', 'careframe' ),
			'noteHint'       => __( 'Your note is stored encrypted and is never sent by e-mail.', 'careframe' ),
			'optional'       => __( 'optional', 'careframe' ),
			'requiredName'   => __( 'Please enter your name.', 'careframe' ),
			'invalidEmail'   => __( 'Please enter a valid e-mail address.', 'careframe' ),
			'confirm'        => __( 'Confirm appointment', 'careframe' ),
			'change'         => __( 'Change', 'careframe' ),
			'service'        => careframe_term( 'service_singular' ),
			'with'           => __( 'With', 'careframe' ),
			'when'           => __( 'When', 'careframe' ),
			'taken'          => __( 'That time was just taken. Please choose another.', 'careframe' ),
			'tokenRefreshed' => __( 'This page was open for a while. Please press confirm again.', 'careframe' ),
			'booked'         => __( 'Your appointment is confirmed', 'careframe' ),
			'requested'      => __( 'We received your request', 'careframe' ),
			'requestedHint'  => __( 'We will e-mail you as soon as it is confirmed.', 'careframe' ),
			/* translators: %1$s: e-mail address. */
			'sentTo'         => __( 'A confirmation is on its way to %1$s.', 'careframe' ),
			'manage'         => __( 'Manage or cancel', 'careframe' ),
			'bookAnother'    => __( 'Book another appointment', 'careframe' ),
		);
	}
}
