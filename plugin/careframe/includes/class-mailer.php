<?php
/**
 * Outgoing e-mail. Careframe never puts form answers in a message: staff get a link to the
 * dashboard, and people who submit get a plain acknowledgement.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Mailer {

	/**
	 * Send an HTML e-mail in the site's wrapper.
	 *
	 * @param string|string[] $to          Recipient(s).
	 * @param string          $subject     Subject line.
	 * @param string          $body_html   Inner HTML (already escaped by the caller).
	 * @param array           $attachments Absolute file paths.
	 */
	public static function send( $to, string $subject, string $body_html, array $attachments = array() ): bool {
		$name    = (string) Settings::get( 'business_name', get_bloginfo( 'name' ) );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$html    = careframe_template(
			'email.php',
			array(
				'subject'       => $subject,
				'body_html'     => $body_html,
				'business_name' => $name,
			)
		);
		return (bool) wp_mail( $to, $subject, $html, $headers, $attachments );
	}

	/**
	 * A primary button for use inside $body_html.
	 */
	public static function button( string $url, string $label ): string {
		return sprintf(
			'<p style="margin:24px 0"><a href="%s" style="background:#1f2937;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;display:inline-block;font-weight:600">%s</a></p>',
			esc_url( $url ),
			esc_html( $label )
		);
	}

	/**
	 * Write an .ics file for an appointment and return its path (caller deletes it after sending).
	 */
	public static function ics( array $event ): string {
		$stamp = gmdate( 'Ymd\THis\Z' );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Careframe//Booking//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:' . $event['uid'],
			'DTSTAMP:' . $stamp,
			'DTSTART:' . gmdate( 'Ymd\THis\Z', strtotime( $event['start_utc'] . ' UTC' ) ),
			'DTEND:' . gmdate( 'Ymd\THis\Z', strtotime( $event['end_utc'] . ' UTC' ) ),
			'SUMMARY:' . self::ics_escape( $event['summary'] ),
			'DESCRIPTION:' . self::ics_escape( $event['description'] ),
			'STATUS:CONFIRMED',
			'END:VEVENT',
			'END:VCALENDAR',
		);
		$path  = trailingslashit( get_temp_dir() ) . 'appointment-' . wp_generate_password( 10, false ) . '.ics';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $path, implode( "\r\n", $lines ) . "\r\n" );
		return $path;
	}

	private static function ics_escape( string $text ): string {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\,', '\n', '\n' ), $text );
	}
}
