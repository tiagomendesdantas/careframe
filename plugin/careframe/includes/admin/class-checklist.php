<?php
/**
 * Privacy and security checklist: what is in place on this site and what still needs the owner.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Crypto;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Checklist {

	/**
	 * @return array<int,array{state:string,title:string,detail:string}> state: ok | warn | todo.
	 */
	public static function items(): array {
		$items = array();

		$https   = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$items[] = array(
			'state'  => $https ? 'ok' : 'warn',
			'title'  => __( 'HTTPS', 'careframe' ),
			'detail' => $https ? __( 'The site address uses HTTPS.', 'careframe' ) : __( 'The site address is not HTTPS. Do not collect personal information until it is.', 'careframe' ),
		);

		$source  = Crypto::source();
		$details = array(
			'constant' => __( 'The encryption key is set in wp-config.php, away from the database.', 'careframe' ),
			'file'     => __( 'The encryption key is in wp-content/careframe-key.php. Back that file up separately from the database; without it, stored answers cannot be read.', 'careframe' ),
			'database' => __( 'The key file could not be written, so the encryption key sits in the database next to the data it protects. Define CAREFRAME_KEY in wp-config.php to fix this.', 'careframe' ),
			'injected' => __( 'The encryption key is supplied by custom code.', 'careframe' ),
		);
		$items[] = array(
			'state'  => 'database' === $source ? 'warn' : 'ok',
			'title'  => __( 'Encryption key', 'careframe' ),
			'detail' => $details[ $source ] ?? '',
		);

		$dir     = \Careframe\Forms\Uploads::dir();
		$items[] = array(
			'state'  => is_dir( $dir ) && is_writable( $dir ) ? 'ok' : 'warn',
			'title'  => __( 'Uploaded documents', 'careframe' ),
			'detail' => is_dir( $dir ) && is_writable( $dir )
				? __( 'Documents are encrypted on disk and served only to signed-in staff. Even if the folder were reachable by URL, the files are unreadable without the key.', 'careframe' )
				: __( 'The private upload folder cannot be written. File fields will reject uploads until this is fixed.', 'careframe' ),
		);

		$retention = (int) Settings::get( 'retention_days', 0 );
		$items[]   = array(
			'state'  => $retention > 0 ? 'ok' : 'todo',
			'title'  => __( 'Retention period', 'careframe' ),
			'detail' => $retention > 0
				/* translators: %d: number of days. */
				? sprintf( __( 'Submissions are deleted automatically after %d days.', 'careframe' ), $retention )
				: __( 'Submissions are kept until someone deletes them. Set a retention period under Settings, or per form.', 'careframe' ),
		);

		$staff   = count_users();
		$has     = ! empty( $staff['avail_roles']['fd_staff'] );
		$items[] = array(
			'state'  => $has ? 'ok' : 'todo',
			'title'  => __( 'Staff access', 'careframe' ),
			'detail' => $has
				? __( 'At least one person has the Careframe Staff role, which can read the inbox without being a site administrator.', 'careframe' )
				: __( 'Only administrators can read the inbox. Give intake staff the "Careframe Staff" role instead of an administrator account.', 'careframe' ),
		);

		$items[] = array(
			'state'  => 'ok',
			'title'  => __( 'Email', 'careframe' ),
			'detail' => __( 'Notification emails contain a link to the inbox and never the answers themselves.', 'careframe' ),
		);

		$turnstile = '' !== (string) Settings::get( 'turnstile_site_key', '' ) && '' !== (string) Settings::get( 'turnstile_secret', '' );
		$items[]   = array(
			'state'  => 'ok',
			'title'  => __( 'Spam protection', 'careframe' ),
			'detail' => $turnstile
				? __( 'Signed time check, honeypot, rate limit and Cloudflare Turnstile are active.', 'careframe' )
				: __( 'Signed time check, honeypot and rate limit are active. Cloudflare Turnstile can be added under Settings.', 'careframe' ),
		);

		$items[] = array(
			'state'  => 'todo',
			'title'  => __( 'Outside this plugin', 'careframe' ),
			'detail' => __( 'Careframe is software, not a compliance programme. If you handle protected health information, your host must sign the agreements your law requires (in the US, a Business Associate Agreement), and your backups, staff accounts and policies matter as much as this checklist.', 'careframe' ),
		);

		return $items;
	}

	public static function render(): void {
		$labels = array(
			'ok'   => __( 'In place', 'careframe' ),
			'warn' => __( 'Needs attention', 'careframe' ),
			'todo' => __( 'Your decision', 'careframe' ),
		);
		echo '<ul class="fd-checklist">';
		foreach ( self::items() as $item ) {
			printf(
				'<li class="fd-checklist__item is-%1$s"><span class="fd-checklist__state">%2$s</span><div><strong>%3$s</strong><p>%4$s</p></div></li>',
				esc_attr( $item['state'] ),
				esc_html( $labels[ $item['state'] ] ),
				esc_html( $item['title'] ),
				esc_html( $item['detail'] )
			);
		}
		echo '</ul>';
	}
}
