<?php
/**
 * Public page behind the "Manage or cancel" link of an appointment e-mail.
 *
 * Override by copying to <theme>/careframe/booking-manage.php.
 *
 * @var string $state        invalid | view | confirm
 * @var string $manage_url   This page.
 * @var string $notice       Success message after an action.
 * @var string $error        Error message after an action.
 * @var array  $business     name, phone, email.
 * @var array  $appointment  Only when valid: the appointment with decrypted client details.
 * @var array  $info         Only when valid: provider, service, location, when_site, when_client.
 * @var string $status_label Only when valid.
 * @var bool   $can_cancel   Only when valid.
 * @var string $confirm_url  Only when valid.
 * @var string $provider_url Only when valid.
 *
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;

$fd_contact = array();
if ( '' !== $business['phone'] ) {
	$fd_contact[] = '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $business['phone'] ) ) . '">' . esc_html( $business['phone'] ) . '</a>';
}
if ( '' !== $business['email'] ) {
	$fd_contact[] = '<a href="' . esc_url( 'mailto:' . $business['email'] ) . '">' . esc_html( $business['email'] ) . '</a>';
}
?>
<section id="fd-manage" class="fd fd-booking fd-booking--manage" aria-labelledby="fd-manage-title">
	<div class="fd-booking__manage fd-stack">

		<?php if ( 'invalid' === $state ) : ?>

			<h1 id="fd-manage-title" class="fd-booking__title"><?php esc_html_e( 'We could not find this appointment', 'careframe' ); ?></h1>
			<p><?php esc_html_e( 'The link may be incomplete. Please open it again from your confirmation e-mail.', 'careframe' ); ?></p>
			<?php if ( $fd_contact ) : ?>
				<p class="fd-muted">
					<?php
					printf(
						/* translators: %s: phone number and/or e-mail address. */
						esc_html__( 'Need help? Contact us: %s', 'careframe' ),
						wp_kses_post( implode( ' · ', $fd_contact ) )
					);
					?>
				</p>
			<?php endif; ?>

		<?php else : ?>

			<h1 id="fd-manage-title" class="fd-booking__title"><?php esc_html_e( 'Your appointment', 'careframe' ); ?></h1>

			<?php if ( '' !== $notice ) : ?>
				<div class="fd-notice fd-notice--ok" role="status">
					<?php echo careframe_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p><?php echo esc_html( $notice ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $error ) : ?>
				<div class="fd-notice fd-notice--urgent" role="alert">
					<?php echo careframe_icon( 'alert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p><?php echo esc_html( $error ); ?></p>
				</div>
			<?php endif; ?>

			<dl class="fd-booking__summary fd-card">
				<div>
					<dt><?php esc_html_e( 'Status', 'careframe' ); ?></dt>
					<dd><span class="fd-booking__state fd-booking__state--<?php echo esc_attr( $appointment['status'] ); ?>"><?php echo esc_html( $status_label ); ?></span></dd>
				</div>
				<?php if ( '' !== $info['service'] ) : ?>
					<div>
						<dt><?php echo esc_html( careframe_term( 'service_singular' ) ); ?></dt>
						<dd><?php echo esc_html( $info['service'] ); ?></dd>
					</div>
				<?php endif; ?>
				<div>
					<dt><?php esc_html_e( 'With', 'careframe' ); ?></dt>
					<dd><?php echo esc_html( $info['provider'] ); ?></dd>
				</div>
				<div>
					<dt><?php esc_html_e( 'When', 'careframe' ); ?></dt>
					<dd>
						<?php echo esc_html( $info['when_client'] ); ?>
						<?php if ( $info['when_client'] !== $info['when_site'] ) : ?>
							<span class="fd-hint">
								<?php
								printf(
									/* translators: %s: date and time in the organisation's timezone. */
									esc_html__( 'Our local time: %s', 'careframe' ),
									esc_html( $info['when_site'] )
								);
								?>
							</span>
						<?php endif; ?>
					</dd>
				</div>
				<?php if ( '' !== $info['location'] ) : ?>
					<div>
						<dt><?php esc_html_e( 'Where', 'careframe' ); ?></dt>
						<dd><?php echo esc_html( $info['location'] ); ?></dd>
					</div>
				<?php endif; ?>
				<div>
					<dt><?php esc_html_e( 'Booked for', 'careframe' ); ?></dt>
					<dd><?php echo esc_html( $appointment['client']['name'] ); ?></dd>
				</div>
			</dl>

			<?php if ( 'confirm' === $state ) : ?>

				<form class="fd-booking__confirm fd-card fd-stack" method="post" action="<?php echo esc_url( $manage_url ); ?>">
					<h2><?php esc_html_e( 'Cancel this appointment?', 'careframe' ); ?></h2>
					<p><?php esc_html_e( 'The time will be offered to someone else. This cannot be undone.', 'careframe' ); ?></p>
					<input type="hidden" name="fd_action" value="cancel">
					<p class="fd-booking__actions">
						<button type="submit" class="fd-btn fd-btn--primary"><?php esc_html_e( 'Yes, cancel it', 'careframe' ); ?></button>
						<a class="fd-btn fd-btn--quiet" href="<?php echo esc_url( $manage_url ); ?>"><?php esc_html_e( 'Keep my appointment', 'careframe' ); ?></a>
					</p>
				</form>

			<?php elseif ( $can_cancel ) : ?>

				<p class="fd-muted"><?php esc_html_e( 'To change the time, cancel this appointment and book a new one.', 'careframe' ); ?></p>
				<p class="fd-booking__actions">
					<a class="fd-btn" href="<?php echo esc_url( $confirm_url ); ?>"><?php esc_html_e( 'Cancel appointment', 'careframe' ); ?></a>
				</p>

			<?php elseif ( 'cancelled' === $appointment['status'] && '' !== $provider_url ) : ?>

				<p class="fd-booking__actions">
					<a class="fd-btn fd-btn--primary" href="<?php echo esc_url( $provider_url ); ?>"><?php esc_html_e( 'Book a new time', 'careframe' ); ?></a>
				</p>

			<?php endif; ?>

			<?php if ( $fd_contact ) : ?>
				<p class="fd-muted">
					<?php
					printf(
						/* translators: %s: phone number and/or e-mail address. */
						esc_html__( 'Questions? Contact us: %s', 'careframe' ),
						wp_kses_post( implode( ' · ', $fd_contact ) )
					);
					?>
				</p>
			<?php endif; ?>

		<?php endif; ?>

	</div>
</section>
