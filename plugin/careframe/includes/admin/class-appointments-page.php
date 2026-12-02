<?php
/**
 * Staff screen: appointments list, one appointment's details, status changes.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Audit;
use Careframe\Booking\Appointments;
use Careframe\Booking\Module;
use Careframe\Booking\Slots;

defined( 'ABSPATH' ) || exit;

class Appointments_Page {

	const SLUG   = 'careframe-appointments';
	const ACTION = 'careframe_appointment_action';

	/** @var bool */
	private static $ready = false;

	public static function init(): void {
		if ( self::$ready ) {
			return;
		}
		self::$ready = true;
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Status changes posted from the details screen.
	 */
	public static function handle(): void {
		$id = isset( $_POST['appointment'] ) ? absint( $_POST['appointment'] ) : 0;
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

		if ( ! current_user_can( 'fd_manage_appointments' ) ) {
			wp_die( esc_html__( 'You are not allowed to change appointments.', 'careframe' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION . '_' . $id );

		$before = Appointments::get( $id );
		$notice = 'error';

		if ( $before ) {
			if ( 'cancel' === $do ) {
				$result = Module::cancel_appointment( $id, 'staff' );
				$notice = is_wp_error( $result ) ? 'error' : 'cancelled';
			} elseif ( in_array( $do, array( 'confirmed', 'completed', 'no_show' ), true ) ) {
				$result = Appointments::set_status( $id, $do );
				if ( ! is_wp_error( $result ) ) {
					$notice = $do;
					Audit::log( 'appointment', $id, 'status', $before['status'] . ' → ' . $do );
					if ( 'confirmed' === $do ) {
						Module::notify_confirmed( $id );
					}
				}
			}
		}

		wp_safe_redirect(
			self::url(
				array(
					'appointment' => $id,
					'fd_notice'   => $notice,
				)
			)
		);
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'fd_view_appointments' ) ) {
			wp_die( esc_html__( 'You are not allowed to see appointments.', 'careframe' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$id = isset( $_GET['appointment'] ) ? absint( $_GET['appointment'] ) : 0;

		echo '<div class="wrap fd-admin fd-admin--appointments">';
		if ( $id ) {
			self::details( $id );
		} else {
			self::listing();
		}
		echo '</div>';
	}

	private static function when( string $start_utc ): string {
		$ts = (int) Slots::timestamp( $start_utc );
		return wp_date( 'D, ' . get_option( 'date_format', 'F j, Y' ) . ' · ' . get_option( 'time_format', 'g:i a' ), $ts );
	}

	private static function post_title( int $post_id ): string {
		if ( ! $post_id ) {
			return '—';
		}
		$title = get_the_title( $post_id );
		return '' !== $title ? $title : '#' . $post_id;
	}

	/* ---------------------------------------------------------------------
	 * List
	 * ------------------------------------------------------------------- */

	private static function listing(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'upcoming';
		$tab  = in_array( $tab, array( 'upcoming', 'past', 'cancelled' ), true ) ? $tab : 'upcoming';
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$per_page = 20;
		$counts   = Appointments::counts();
		$result   = Appointments::query(
			array(
				'tab'         => $tab,
				'page'        => $page,
				'per_page'    => $per_page,
				'with_client' => true,
			)
		);
		$tabs     = array(
			'upcoming'  => __( 'Upcoming', 'careframe' ),
			'past'      => __( 'Past', 'careframe' ),
			'cancelled' => __( 'Cancelled', 'careframe' ),
		);
		?>
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Appointments', 'careframe' ); ?></h1>
		<hr class="wp-header-end">

		<?php if ( $counts['pending'] ) : ?>
			<div class="notice notice-warning inline">
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of appointments. */
							_n( '%d appointment is awaiting confirmation.', '%d appointments are awaiting confirmation.', $counts['pending'], 'careframe' ),
							$counts['pending']
						)
					);
					?>
				</p>
			</div>
		<?php endif; ?>

		<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Appointment lists', 'careframe' ); ?>">
			<?php foreach ( $tabs as $key => $label ) : ?>
				<a class="nav-tab<?php echo $key === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( self::url( array( 'tab' => $key ) ) ); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?>
					<?php if ( 'upcoming' === $key ) : ?>
						<span class="count">(<?php echo esc_html( number_format_i18n( $counts['upcoming'] ) ); ?>)</span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<table class="widefat striped fd-admin__table" style="margin-top:12px">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'When', 'careframe' ); ?></th>
					<th scope="col"><?php echo esc_html( careframe_term( 'provider_singular' ) ); ?></th>
					<th scope="col"><?php echo esc_html( careframe_term( 'service_singular' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Client', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'careframe' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'careframe' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $result['rows'] ) : ?>
					<tr>
						<td colspan="6">
							<?php
							if ( 'upcoming' === $tab ) {
								esc_html_e( 'No upcoming appointments. New bookings from the website appear here.', 'careframe' );
							} else {
								esc_html_e( 'Nothing here yet.', 'careframe' );
							}
							?>
						</td>
					</tr>
				<?php endif; ?>
				<?php foreach ( $result['rows'] as $row ) : ?>
					<?php $link = self::url( array( 'appointment' => $row['id'] ) ); ?>
					<tr>
						<td><a href="<?php echo esc_url( $link ); ?>"><strong><?php echo esc_html( self::when( $row['start_utc'] ) ); ?></strong></a></td>
						<td><?php echo esc_html( self::post_title( $row['provider_id'] ) ); ?></td>
						<td><?php echo esc_html( self::post_title( $row['service_id'] ) ); ?></td>
						<td>
							<?php echo esc_html( $row['client']['name'] ); ?>
							<?php if ( '' !== $row['client']['email'] ) : ?>
								<br><span class="description"><?php echo esc_html( $row['client']['email'] ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( Appointments::status_label( $row['status'] ) ); ?></td>
						<td><a class="button button-small" href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open', 'careframe' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="description">
			<?php
			printf(
				/* translators: %s: timezone name. */
				esc_html__( 'Times are shown in the site timezone (%s).', 'careframe' ),
				esc_html( wp_timezone_string() )
			);
			?>
		</p>
		<?php
		$pages = (int) ceil( $result['total'] / $per_page );
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', self::url( array( 'tab' => $tab ) ) ),
					'format'    => '',
					'current'   => $page,
					'total'     => $pages,
					'prev_text' => __( '&laquo; Previous', 'careframe' ),
					'next_text' => __( 'Next &raquo;', 'careframe' ),
				)
			);
			if ( $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * One appointment
	 * ------------------------------------------------------------------- */

	private static function details( int $id ): void {
		$appointment = Appointments::get( $id, true );
		?>
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Appointment', 'careframe' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'All appointments', 'careframe' ); ?></a>
		<hr class="wp-header-end">
		<?php
		if ( ! $appointment ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Appointment not found.', 'careframe' ) . '</p></div>';
			return;
		}

		// Opening the details reveals the phone number and the client's note: leave a trace.
		Audit::log( 'appointment', $id, 'viewed' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice  = isset( $_GET['fd_notice'] ) ? sanitize_key( wp_unslash( $_GET['fd_notice'] ) ) : '';
		$notices = array(
			'confirmed' => __( 'Appointment confirmed. The client was notified by e-mail.', 'careframe' ),
			'completed' => __( 'Marked as completed.', 'careframe' ),
			'no_show'   => __( 'Marked as did not attend.', 'careframe' ),
			'cancelled' => __( 'Appointment cancelled. The time is open again and the client was notified by e-mail.', 'careframe' ),
		);
		if ( isset( $notices[ $notice ] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( $notices[ $notice ] ) . '</p></div>';
		} elseif ( 'error' === $notice ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'That change is not possible for this appointment.', 'careframe' ) . '</p></div>';
		}

		$info    = Module::describe( $appointment );
		$client  = $appointment['client'];
		$started = (int) Slots::timestamp( $appointment['start_utc'] ) <= time();
		$booked  = wp_date( get_option( 'date_format', 'F j, Y' ) . ' · ' . get_option( 'time_format', 'g:i a' ), (int) Slots::timestamp( $appointment['created_at'] ) );
		?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><?php esc_html_e( 'When', 'careframe' ); ?></th>
					<td>
						<strong><?php echo esc_html( $info['when_site'] ); ?></strong>
						<?php if ( $info['when_client'] !== $info['when_site'] ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: date and time in the client's timezone. */
									esc_html__( 'For the client: %s', 'careframe' ),
									esc_html( $info['when_client'] )
								);
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( careframe_term( 'provider_singular' ) ); ?></th>
					<td><?php echo esc_html( $info['provider'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html( careframe_term( 'service_singular' ) ); ?></th>
					<td><?php echo '' !== $info['service'] ? esc_html( $info['service'] ) : '—'; ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'careframe' ); ?></th>
					<td><strong><?php echo esc_html( Appointments::status_label( $appointment['status'] ) ); ?></strong></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Booked on', 'careframe' ); ?></th>
					<td><?php echo esc_html( $booked ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Client', 'careframe' ); ?></th>
					<td>
						<strong><?php echo esc_html( $client['name'] ); ?></strong><br>
						<?php if ( '' !== $client['email'] ) : ?>
							<a href="<?php echo esc_url( 'mailto:' . $client['email'] ); ?>"><?php echo esc_html( $client['email'] ); ?></a><br>
						<?php endif; ?>
						<?php if ( '' !== $client['phone'] ) : ?>
							<a href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $client['phone'] ) ); ?>"><?php echo esc_html( $client['phone'] ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Note from the client', 'careframe' ); ?></th>
					<td>
						<?php if ( '' !== $client['note'] ) : ?>
							<?php echo nl2br( esc_html( $client['note'] ) ); ?>
						<?php else : ?>
							<span class="description"><?php esc_html_e( 'No note.', 'careframe' ); ?></span>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Contact details and the note are stored encrypted and are never sent by e-mail.', 'careframe' ); ?></p>
					</td>
				</tr>
			</tbody>
		</table>

		<?php
		if ( current_user_can( 'fd_manage_appointments' ) ) {
			$buttons = array();
			if ( 'pending' === $appointment['status'] ) {
				$buttons['confirmed'] = array( __( 'Confirm', 'careframe' ), 'button-primary' );
			}
			if ( in_array( $appointment['status'], array( 'pending', 'confirmed' ), true ) ) {
				if ( $started ) {
					$buttons['completed'] = array( __( 'Mark completed', 'careframe' ), 'button-primary' );
					$buttons['no_show']   = array( __( 'Mark did not attend', 'careframe' ), 'button' );
				}
				$buttons['cancel'] = array( __( 'Cancel appointment', 'careframe' ), 'button' );
			}
			if ( 'completed' === $appointment['status'] ) {
				$buttons['no_show'] = array( __( 'Change to did not attend', 'careframe' ), 'button' );
			}
			if ( 'no_show' === $appointment['status'] ) {
				$buttons['completed'] = array( __( 'Change to completed', 'careframe' ), 'button' );
			}

			if ( $buttons ) {
				echo '<h2>' . esc_html__( 'Actions', 'careframe' ) . '</h2>';
				echo '<div style="display:flex;flex-wrap:wrap;gap:8px">';
				foreach ( $buttons as $do => $button ) {
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
						<input type="hidden" name="appointment" value="<?php echo esc_attr( (string) $id ); ?>">
						<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
						<?php wp_nonce_field( self::ACTION . '_' . $id ); ?>
						<button type="submit" class="button <?php echo esc_attr( $button[1] ); ?>"><?php echo esc_html( $button[0] ); ?></button>
					</form>
					<?php
				}
				echo '</div>';
				if ( isset( $buttons['cancel'] ) ) {
					echo '<p class="description">' . esc_html__( 'Cancelling frees the time for other bookings and e-mails the client.', 'careframe' ) . '</p>';
				}
			}
		}

		$events = Audit::for_object( 'appointment', $id, 50 );
		?>
		<h2><?php esc_html_e( 'Activity', 'careframe' ); ?></h2>
		<table class="widefat striped" style="max-width:720px">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'When', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Who', 'careframe' ); ?></th>
					<th scope="col"><?php esc_html_e( 'What', 'careframe' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $events as $event ) : ?>
					<?php
					$user = (int) $event['user_id'] ? get_userdata( (int) $event['user_id'] ) : false;
					$who  = $user ? $user->display_name : __( 'Website', 'careframe' );
					$what = Audit::label( (string) $event['action'] );
					if ( '' !== (string) $event['detail'] ) {
						$what .= ': ' . $event['detail'];
					}
					?>
					<tr>
						<td><?php echo esc_html( wp_date( get_option( 'date_format', 'F j, Y' ) . ' · ' . get_option( 'time_format', 'g:i a' ), (int) Slots::timestamp( (string) $event['created_at'] ) ) ); ?></td>
						<td><?php echo esc_html( $who ); ?></td>
						<td><?php echo esc_html( $what ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
}
