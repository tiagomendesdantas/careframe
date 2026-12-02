<?php
/**
 * WordPress privacy tools: export and erase what Careframe holds about one e-mail address.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Privacy {

	public static function init(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy' ) );
	}

	public static function exporters( array $exporters ): array {
		$exporters['careframe'] = array(
			'exporter_friendly_name' => __( 'Careframe submissions and appointments', 'careframe' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function erasers( array $erasers ): array {
		$erasers['careframe'] = array(
			'eraser_friendly_name' => __( 'Careframe submissions and appointments', 'careframe' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	public static function export( string $email, int $page = 1 ): array {
		$data = array();

		$list = Forms\Submissions::query(
			array(
				'email'    => $email,
				'per_page' => 500,
			)
		);
		foreach ( $list['rows'] as $row ) {
			$full  = Forms\Submissions::get( (int) $row['id'] );
			$items = array(
				array(
					'name'  => __( 'Received', 'careframe' ),
					'value' => $row['created_at'] . ' UTC',
				),
			);
			foreach ( $full ? $full['entries'] : array() as $entry ) {
				$items[] = array(
					'name'  => $entry['label'],
					'value' => is_array( $entry['value'] ) ? implode( ', ', $entry['value'] ) : (string) $entry['value'],
				);
			}
			$data[] = array(
				'group_id'    => 'careframe-submissions',
				'group_label' => __( 'Form submissions', 'careframe' ),
				'item_id'     => 'careframe-submission-' . $row['id'],
				'data'        => $items,
			);
		}

		foreach ( Booking\Appointments::by_email( $email ) as $appointment ) {
			$items = array(
				array(
					'name'  => __( 'Start', 'careframe' ),
					'value' => $appointment['start_utc'] . ' UTC',
				),
				array(
					'name'  => __( 'Status', 'careframe' ),
					'value' => Booking\Appointments::status_label( (string) $appointment['status'] ),
				),
			);
			$labels = array(
				'name'  => __( 'Name', 'careframe' ),
				'email' => __( 'Email', 'careframe' ),
				'phone' => __( 'Phone', 'careframe' ),
				'note'  => __( 'Note', 'careframe' ),
			);
			foreach ( $labels as $key => $label ) {
				if ( '' !== (string) ( $appointment['client'][ $key ] ?? '' ) ) {
					$items[] = array(
						'name'  => $label,
						'value' => (string) $appointment['client'][ $key ],
					);
				}
			}
			$data[] = array(
				'group_id'    => 'careframe-appointments',
				'group_label' => __( 'Appointments', 'careframe' ),
				'item_id'     => 'careframe-appointment-' . $appointment['id'],
				'data'        => $items,
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	public static function erase( string $email, int $page = 1 ): array {
		$removed = 0;

		$list = Forms\Submissions::query(
			array(
				'email'    => $email,
				'per_page' => 500,
			)
		);
		foreach ( $list['rows'] as $row ) {
			Forms\Submissions::delete( (int) $row['id'] );
			Crm\Dispatcher::forget( 'submission', (int) $row['id'] );
			++$removed;
		}

		foreach ( Booking\Appointments::by_email( $email ) as $appointment ) {
			Booking\Appointments::delete( (int) $appointment['id'] );
			Crm\Dispatcher::forget( 'appointment', (int) $appointment['id'] );
			++$removed;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . __( 'When you send a form or book an appointment on this site, your answers are stored on this website. Answers marked sensitive, uploaded documents and your booking contact details are encrypted before they are stored. Notification emails to our staff do not contain your answers.', 'careframe' ) . '</p>';
		$text .= '<p>' . __( 'We keep a keyed hash of your email address so we can find and delete your records if you ask, and a keyed hash of your network address for a short time to limit automated submissions. Neither can be turned back into the original value.', 'careframe' ) . '</p>';
		$text .= '<p>' . __( 'If this site is connected to a customer relationship system, only the fields its owner selected are sent there.', 'careframe' ) . '</p>';
		wp_add_privacy_policy_content( 'Careframe', wp_kses_post( $text ) );
	}
}
