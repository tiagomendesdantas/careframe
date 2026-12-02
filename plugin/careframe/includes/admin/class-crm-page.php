<?php
/**
 * CRM admin page: connectors, test events and the delivery log.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Audit;
use Careframe\Crm\Dispatcher;
use Careframe\Crm\Hubspot;
use Careframe\Crm\Webhook;
use Careframe\Crypto;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Crm_Page {

	const SLUG = 'careframe-crm';
	const CAP  = 'fd_manage_settings';

	public static function init(): void {
		add_action( 'admin_post_careframe_crm_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_careframe_crm_secret', array( __CLASS__, 'handle_secret' ) );
		add_action( 'admin_post_careframe_crm_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_post_careframe_crm_resend', array( __CLASS__, 'handle_resend' ) );
		add_action( 'admin_post_careframe_crm_run', array( __CLASS__, 'handle_run' ) );
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Every handler starts here: capability first, then the nonce for that action.
	 */
	private static function guard( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change CRM settings.', 'careframe' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function notice( string $type, string $message ): void {
		set_transient(
			'fdk_crm_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			120
		);
	}

	private static function back(): void {
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function handle_save(): void {
		self::guard( 'careframe_crm_save' );

		$url      = isset( $_POST['crm_webhook_url'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['crm_webhook_url'] ) ) ) : '';
		$wants    = ! empty( $_POST['crm_webhook_enabled'] );
		$values   = array(
			'crm_hubspot_enabled' => ! empty( $_POST['crm_hubspot_enabled'] ) ? 1 : 0,
		);
		$problems = array();

		if ( '' !== $url && ! Webhook::is_allowed_url( $url ) ) {
			// The saved URL and its on/off state are left exactly as they were.
			$problems[] = __( 'The webhook URL must start with https:// (http is accepted only for localhost). The webhook settings were not changed.', 'careframe' );
		} else {
			$values['crm_webhook_url']     = $url;
			$values['crm_webhook_enabled'] = $wants && '' !== $url ? 1 : 0;
			if ( $wants && '' === $url ) {
				$problems[] = __( 'The webhook was left switched off: enter an endpoint URL first.', 'careframe' );
			}
		}

		$token = isset( $_POST['crm_hubspot_token'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['crm_hubspot_token'] ) ) : '';
		if ( ! empty( $_POST['crm_hubspot_token_remove'] ) ) {
			$values['crm_hubspot_token'] = '';
		} elseif ( '' !== $token ) {
			$values['crm_hubspot_token'] = $token;
		}

		$has_token = array_key_exists( 'crm_hubspot_token', $values ) ? '' !== $values['crm_hubspot_token'] : '' !== (string) Settings::get( 'crm_hubspot_token', '' );
		if ( $values['crm_hubspot_enabled'] && ! $has_token ) {
			$values['crm_hubspot_enabled'] = 0;
			$problems[]                    = __( 'HubSpot was left switched off: save a token first.', 'careframe' );
		}

		Settings::update( $values );
		if ( ! empty( $values['crm_webhook_enabled'] ) ) {
			Webhook::secret();
		}
		Audit::log( 'settings', 0, 'settings', 'crm' );

		if ( $problems ) {
			self::notice( 'warning', implode( ' ', $problems ) );
		} else {
			self::notice( 'success', __( 'CRM settings saved.', 'careframe' ) );
		}
		self::back();
	}

	public static function handle_secret(): void {
		self::guard( 'careframe_crm_secret' );
		$secret = Webhook::regenerate_secret();
		// Kept encrypted and only for a few minutes, so the page can show it once.
		set_transient( 'fdk_crm_reveal_' . get_current_user_id(), Crypto::seal( $secret ), 300 );
		Audit::log( 'settings', 0, 'settings', 'crm webhook secret' );
		self::notice( 'success', __( 'New signing secret generated. Update the receiving side: events signed with the old secret will no longer verify.', 'careframe' ) );
		self::back();
	}

	public static function handle_test(): void {
		self::guard( 'careframe_crm_test' );
		$id        = isset( $_POST['connector'] ) ? sanitize_key( wp_unslash( $_POST['connector'] ) ) : '';
		$connector = Dispatcher::connector( $id );
		if ( ! $connector ) {
			self::notice( 'error', __( 'Unknown connector.', 'careframe' ) );
			self::back();
		}

		$result = Dispatcher::send_test( $id );
		if ( $result['ok'] && ! $result['skipped'] ) {
			/* translators: 1: connector name, 2: HTTP status code. */
			self::notice( 'success', sprintf( __( 'Test event delivered to %1$s (HTTP %2$d).', 'careframe' ), $connector->label(), $result['code'] ) );
		} else {
			/* translators: 1: connector name, 2: what went wrong. */
			self::notice( 'error', sprintf( __( 'Test event to %1$s was not delivered. %2$s', 'careframe' ), $connector->label(), $result['error'] ) );
		}
		self::back();
	}

	public static function handle_resend(): void {
		self::guard( 'careframe_crm_resend' );
		$id = isset( $_POST['delivery'] ) ? absint( $_POST['delivery'] ) : 0;
		if ( ! $id || ! Dispatcher::resend( $id ) ) {
			self::notice( 'error', __( 'That delivery cannot be resent: it was already delivered, or its content is no longer held.', 'careframe' ) );
			self::back();
		}

		$result = Dispatcher::attempt( $id );
		if ( null === $result ) {
			self::notice( 'info', __( 'Queued again. It will be sent on the next run.', 'careframe' ) );
		} elseif ( $result['ok'] ) {
			self::notice( 'success', __( 'Delivered.', 'careframe' ) );
		} else {
			/* translators: %s: what went wrong. */
			self::notice( 'error', sprintf( __( 'Still not delivered. %s', 'careframe' ), $result['error'] ) );
		}
		self::back();
	}

	public static function handle_run(): void {
		self::guard( 'careframe_crm_run' );
		$count = Dispatcher::process();
		self::notice(
			'info',
			/* translators: %d: number of deliveries attempted. */
			sprintf( _n( '%d delivery attempted.', '%d deliveries attempted.', $count, 'careframe' ), $count )
		);
		self::back();
	}

	private static function hidden_form( string $id, string $action, array $fields = array() ): void {
		printf( '<form id="%s" method="post" action="%s" style="display:none">', esc_attr( $id ), esc_url( admin_url( 'admin-post.php' ) ) );
		printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
		wp_nonce_field( $action );
		foreach ( $fields as $name => $value ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}
		echo '</form>';
	}

	private static function local_time( $utc ): string {
		if ( ! $utc ) {
			return '—';
		}
		return (string) get_date_from_gmt( (string) $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) );
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'careframe' ), '', array( 'response' => 403 ) );
		}

		$user_id = get_current_user_id();
		$notice  = get_transient( 'fdk_crm_notice_' . $user_id );
		delete_transient( 'fdk_crm_notice_' . $user_id );

		$webhook_enabled = (bool) Settings::get( 'crm_webhook_enabled', 0 );
		$webhook_url     = (string) Settings::get( 'crm_webhook_url', '' );
		$hubspot_enabled = (bool) Settings::get( 'crm_hubspot_enabled', 0 );
		$hubspot_saved   = '' !== (string) Settings::get( 'crm_hubspot_token', '' );

		// A freshly generated secret is shown in full exactly once.
		$reveal      = '';
		$reveal_blob = get_transient( 'fdk_crm_reveal_' . $user_id );
		if ( $reveal_blob ) {
			delete_transient( 'fdk_crm_reveal_' . $user_id );
			$reveal = (string) Crypto::open( $reveal_blob );
		} elseif ( '' === Webhook::secret( false ) ) {
			$reveal = Webhook::secret();
		}
		$masked = Webhook::masked_secret();

		$connectors = Dispatcher::connectors();
		$webhook    = new Webhook();
		$hubspot    = new Hubspot();
		$rows       = Dispatcher::recent( 50 );
		$pending    = Dispatcher::pending_count();
		$cron_off   = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		?>
		<div class="wrap fd-admin fd-crm">
			<style>
				.fd-crm .fd-crm-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 16px; margin: 16px 0; max-width: 1100px; }
				.fd-crm .fd-crm-card { background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; padding: 16px 20px; }
				.fd-crm .fd-crm-card h2 { margin: 0 0 4px; font-size: 15px; }
				.fd-crm .fd-crm-card p.description { margin: 0 0 12px; }
				.fd-crm .fd-crm-row { margin: 12px 0; }
				.fd-crm .fd-crm-row > label { display: block; font-weight: 600; margin-bottom: 4px; }
				.fd-crm .fd-crm-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; padding-top: 12px; border-top: 1px solid #dcdcde; }
				.fd-crm code.fd-crm-secret { display: inline-block; padding: 4px 8px; font-size: 13px; user-select: all; word-break: break-all; }
				.fd-crm .fd-crm-pill { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: #f0f0f1; color: #3c434a; }
				.fd-crm .fd-crm-pill.is-sent { background: #e6f3eb; color: #17603a; }
				.fd-crm .fd-crm-pill.is-failed, .fd-crm .fd-crm-pill.is-dead { background: #fdecea; color: #a61b12; }
				.fd-crm .fd-crm-pill.is-pending, .fd-crm .fd-crm-pill.is-sending { background: #fbf0d9; color: #7a4b00; }
				.fd-crm details.fd-crm-snippet { max-width: 1100px; margin: 8px 0 24px; }
				.fd-crm details.fd-crm-snippet pre { background: #1d2327; color: #f0f0f1; padding: 12px 14px; overflow: auto; border-radius: 4px; font-size: 12px; line-height: 1.5; }
				.fd-crm .fd-crm-log-head { display: flex; align-items: center; gap: 12px; max-width: 1100px; }
				.fd-crm table.fd-crm-log { max-width: 1100px; }
			</style>

			<h1><?php esc_html_e( 'CRM', 'careframe' ); ?></h1>
			<p class="description" style="max-width:780px">
				<?php esc_html_e( 'When a form is submitted or an appointment is booked or cancelled, Careframe can pass the contact on to your CRM. Only the contact details and the answers you mapped on each form leave the site. Answers marked sensitive stay here unless you map that field yourself.', 'careframe' ); ?>
			</p>

			<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( in_array( $notice['type'], array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info' ); ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<?php if ( $cron_off ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'WP-Cron is switched off on this site (DISABLE_WP_CRON). Events are delivered whenever your server calls wp-cron.php, so make sure that runs at least every five minutes.', 'careframe' ); ?></p></div>
			<?php endif; ?>

			<form id="fd-crm-save" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="careframe_crm_save">
				<?php wp_nonce_field( 'careframe_crm_save' ); ?>

				<div class="fd-crm-cards">
					<div class="fd-crm-card">
						<h2><?php echo esc_html( $webhook->label() ); ?></h2>
						<p class="description"><?php esc_html_e( 'One JSON POST per event, signed so the receiver can check it came from this site. Use it with Zapier, Make, n8n or your own endpoint.', 'careframe' ); ?></p>

						<div class="fd-crm-row">
							<label><input type="checkbox" name="crm_webhook_enabled" value="1" <?php checked( $webhook_enabled ); ?>> <?php esc_html_e( 'Send events to this webhook', 'careframe' ); ?></label>
						</div>
						<div class="fd-crm-row">
							<label for="fd-crm-webhook-url"><?php esc_html_e( 'Endpoint URL', 'careframe' ); ?></label>
							<input type="url" class="regular-text code" id="fd-crm-webhook-url" name="crm_webhook_url" value="<?php echo esc_attr( $webhook_url ); ?>" placeholder="https://" autocomplete="off" style="width:100%">
							<p class="description"><?php esc_html_e( 'Must be https. Plain http is accepted only for localhost, for testing.', 'careframe' ); ?></p>
						</div>
						<div class="fd-crm-row">
							<label><?php esc_html_e( 'Signing secret', 'careframe' ); ?></label>
							<?php if ( '' !== $reveal ) : ?>
								<code class="fd-crm-secret"><?php echo esc_html( $reveal ); ?></code>
								<p class="description"><strong><?php esc_html_e( 'Copy it now.', 'careframe' ); ?></strong> <?php esc_html_e( 'It is shown in full only this once. If you lose it, generate a new one.', 'careframe' ); ?></p>
							<?php else : ?>
								<code class="fd-crm-secret"><?php echo esc_html( $masked ); ?></code>
								<p class="description"><?php esc_html_e( 'Hidden after it was first shown. Generating a new secret invalidates this one.', 'careframe' ); ?></p>
							<?php endif; ?>
						</div>

						<div class="fd-crm-actions">
							<button type="submit" class="button" form="fd-crm-test-webhook"><?php esc_html_e( 'Send test event', 'careframe' ); ?></button>
							<button type="submit" class="button" form="fd-crm-secret" onclick="return window.confirm( <?php echo esc_attr( (string) wp_json_encode( __( 'Generate a new signing secret? The receiving side must be updated with it.', 'careframe' ) ) ); ?> );"><?php esc_html_e( 'Generate new secret', 'careframe' ); ?></button>
						</div>
						<p class="description" style="margin-top:8px"><?php esc_html_e( 'The test uses the URL as saved. Save your changes first.', 'careframe' ); ?></p>
					</div>

					<div class="fd-crm-card">
						<h2><?php echo esc_html( $hubspot->label() ); ?></h2>
						<p class="description"><?php esc_html_e( 'Creates the contact in HubSpot, or updates it when the e-mail address already exists. Beta: built to HubSpot’s published API and not yet confirmed against a live account. Run the test below before relying on it.', 'careframe' ); ?></p>

						<div class="fd-crm-row">
							<label><input type="checkbox" name="crm_hubspot_enabled" value="1" <?php checked( $hubspot_enabled ); ?>> <?php esc_html_e( 'Send contacts to HubSpot', 'careframe' ); ?></label>
						</div>
						<div class="fd-crm-row">
							<label for="fd-crm-hubspot-token"><?php esc_html_e( 'Access token', 'careframe' ); ?></label>
							<input type="password" class="regular-text code" id="fd-crm-hubspot-token" name="crm_hubspot_token" value="" autocomplete="new-password" style="width:100%" placeholder="<?php echo esc_attr( $hubspot_saved ? __( 'Leave empty to keep the saved token', 'careframe' ) : 'pat-…' ); ?>">
							<?php if ( $hubspot_saved ) : ?>
								<p class="description"><span class="fd-crm-pill is-sent"><?php esc_html_e( 'A token is saved', 'careframe' ); ?></span> <?php esc_html_e( 'It is stored encrypted and is never shown again.', 'careframe' ); ?></p>
								<p><label><input type="checkbox" name="crm_hubspot_token_remove" value="1"> <?php esc_html_e( 'Remove the saved token', 'careframe' ); ?></label></p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'In HubSpot: Development > Keys > Service keys > Create service key, with the scope crm.objects.contacts.write. A token from an existing legacy private app also works.', 'careframe' ); ?></p>
							<?php endif; ?>
						</div>
						<div class="fd-crm-row">
							<p class="description"><?php esc_html_e( 'Sent: e-mail address, first and last name, phone, and the HubSpot properties you mapped on each form. Contacts without an e-mail address are skipped.', 'careframe' ); ?></p>
						</div>

						<div class="fd-crm-actions">
							<button type="submit" class="button" form="fd-crm-test-hubspot"><?php esc_html_e( 'Send test contact', 'careframe' ); ?></button>
						</div>
						<p class="description" style="margin-top:8px"><?php esc_html_e( 'The test creates or updates a contact with your own e-mail address and the name “Careframe Test”. Delete it in HubSpot afterwards.', 'careframe' ); ?></p>
					</div>
				</div>

				<?php submit_button( __( 'Save CRM settings', 'careframe' ), 'primary', 'submit', false ); ?>
			</form>

			<?php
			self::hidden_form( 'fd-crm-test-webhook', 'careframe_crm_test', array( 'connector' => 'webhook' ) );
			self::hidden_form( 'fd-crm-test-hubspot', 'careframe_crm_test', array( 'connector' => 'hubspot' ) );
			self::hidden_form( 'fd-crm-secret', 'careframe_crm_secret' );
			self::hidden_form( 'fd-crm-run', 'careframe_crm_run' );
			?>

			<h2 style="margin-top:32px"><?php esc_html_e( 'Checking the signature on the receiving side', 'careframe' ); ?></h2>
			<p class="description" style="max-width:780px">
				<?php esc_html_e( 'Every request carries the header X-Careframe-Signature: t=<timestamp>,v1=<signature>. The signature is the HMAC-SHA256 of the timestamp, a dot and the raw request body, keyed with the signing secret. Reject requests whose timestamp is more than five minutes off.', 'careframe' ); ?>
			</p>
			<details class="fd-crm-snippet">
				<summary><?php esc_html_e( 'PHP', 'careframe' ); ?></summary>
<pre><?php echo esc_html( self::snippet_php() ); ?></pre>
			</details>
			<details class="fd-crm-snippet">
				<summary><?php esc_html_e( 'Node.js', 'careframe' ); ?></summary>
<pre><?php echo esc_html( self::snippet_node() ); ?></pre>
			</details>

			<div class="fd-crm-log-head">
				<h2><?php esc_html_e( 'Deliveries', 'careframe' ); ?></h2>
				<?php if ( $pending ) : ?>
					<span class="fd-crm-pill is-pending">
						<?php
						/* translators: %d: number of deliveries waiting. */
						echo esc_html( sprintf( _n( '%d waiting', '%d waiting', $pending, 'careframe' ), $pending ) );
						?>
					</span>
					<button type="submit" class="button button-small" form="fd-crm-run"><?php esc_html_e( 'Run queue now', 'careframe' ); ?></button>
				<?php endif; ?>
			</div>
			<p class="description" style="max-width:780px">
				<?php esc_html_e( 'A failed delivery is retried after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours. The log never shows what was sent, only whether it arrived.', 'careframe' ); ?>
			</p>

			<table class="widefat striped fd-crm-log">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Time', 'careframe' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Event', 'careframe' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Connector', 'careframe' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'careframe' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Attempts', 'careframe' ); ?></th>
						<th scope="col"><?php esc_html_e( 'HTTP', 'careframe' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last error', 'careframe' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'careframe' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'Nothing has been sent yet.', 'careframe' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$label  = isset( $connectors[ $row['connector'] ] ) ? $connectors[ $row['connector'] ]->label() : $row['connector'];
						$status = (string) $row['status'];
						?>
						<tr>
							<td><?php echo esc_html( self::local_time( $row['created_at'] ) ); ?></td>
							<td>
								<code><?php echo esc_html( $row['event'] ); ?></code>
								<?php if ( (int) $row['object_id'] ) : ?>
									<span class="description">#<?php echo esc_html( (string) (int) $row['object_id'] ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $label ); ?></td>
							<td>
								<span class="fd-crm-pill is-<?php echo esc_attr( sanitize_html_class( $status ) ); ?>"><?php echo esc_html( Dispatcher::status_label( $status ) ); ?></span>
								<?php if ( 'pending' === $status && (int) $row['attempts'] > 0 ) : ?>
									<br><span class="description">
										<?php
										/* translators: %s: date and time of the next attempt. */
										echo esc_html( sprintf( __( 'Next try: %s', 'careframe' ), self::local_time( $row['next_attempt_at'] ) ) );
										?>
									</span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) (int) $row['attempts'] ); ?></td>
							<td><?php echo (int) $row['last_code'] ? esc_html( (string) (int) $row['last_code'] ) : '—'; ?></td>
							<td><?php echo esc_html( (string) $row['last_error'] ); ?></td>
							<td>
								<?php if ( Dispatcher::can_resend( $row ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
										<input type="hidden" name="action" value="careframe_crm_resend">
										<input type="hidden" name="delivery" value="<?php echo esc_attr( (string) (int) $row['id'] ); ?>">
										<?php wp_nonce_field( 'careframe_crm_resend' ); ?>
										<button type="submit" class="button button-small"><?php esc_html_e( 'Resend', 'careframe' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function snippet_php(): string {
		return <<<'SNIPPET'
$secret = 'cfwh_…';                                   // the signing secret from this page
$body   = file_get_contents( 'php://input' );         // raw body, before any decoding
$header = $_SERVER['HTTP_X_CAREFRAME_SIGNATURE'] ?? '';

parse_str( str_replace( ',', '&', $header ), $parts ); // t=…&v1=…
$timestamp = (int) ( $parts['t'] ?? 0 );
$expected  = hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );

$valid = abs( time() - $timestamp ) <= 300
	&& hash_equals( $expected, (string) ( $parts['v1'] ?? '' ) );

if ( ! $valid ) {
	http_response_code( 401 );
	exit;
}
$event = json_decode( $body, true );                   // $event['id'] repeats on retries: use it to ignore duplicates
SNIPPET;
	}

	private static function snippet_node(): string {
		return <<<'SNIPPET'
import crypto from 'node:crypto';

// rawBody: the request body as a string or Buffer, before JSON parsing
export function isFromCareframe( rawBody, header, secret ) {
	const parts = Object.fromEntries( String( header ).split( ',' ).map( ( part ) => part.trim().split( '=' ) ) );
	const timestamp = Number( parts.t );
	if ( ! Number.isFinite( timestamp ) || Math.abs( Date.now() / 1000 - timestamp ) > 300 ) {
		return false;
	}
	const expected = crypto.createHmac( 'sha256', secret ).update( `${ parts.t }.` ).update( rawBody ).digest( 'hex' );
	const given = String( parts.v1 || '' );
	return given.length === expected.length && crypto.timingSafeEqual( Buffer.from( given ), Buffer.from( expected ) );
}
SNIPPET;
	}
}
