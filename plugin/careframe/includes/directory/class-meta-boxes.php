<?php
/**
 * Edit screens for providers and services: plain fields, no blocks, no code.
 *
 * @package Careframe
 */

namespace Careframe\Directory;

use Careframe\Hours;

defined( 'ABSPATH' ) || exit;

class Meta_Boxes {

	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		add_action( 'save_post_' . Post_Types::PROVIDER, array( __CLASS__, 'save_provider' ), 10, 2 );
		add_action( 'save_post_' . Post_Types::SERVICE, array( __CLASS__, 'save_service' ), 10, 2 );
	}

	public static function register(): void {
		add_meta_box( 'fd-provider-details', __( 'Details', 'careframe' ), array( __CLASS__, 'provider_details' ), Post_Types::PROVIDER, 'normal', 'high' );
		add_meta_box( 'fd-provider-booking', __( 'Booking', 'careframe' ), array( __CLASS__, 'provider_booking' ), Post_Types::PROVIDER, 'normal', 'default' );
		add_meta_box( 'fd-service-details', __( 'Details', 'careframe' ), array( __CLASS__, 'service_details' ), Post_Types::SERVICE, 'normal', 'high' );
	}

	private static function row( string $label, string $control, string $help = '' ): void {
		echo '<tr><th scope="row">' . $label . '</th><td>' . $control; // phpcs:ignore WordPress.Security.EscapeOutput -- callers escape.
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function text( string $name, string $value, string $placeholder = '', string $type = 'text' ): string {
		return sprintf( '<input type="%s" class="regular-text" id="%s" name="%s" value="%s" placeholder="%s">', esc_attr( $type ), esc_attr( $name ), esc_attr( $name ), esc_attr( $value ), esc_attr( $placeholder ) );
	}

	private static function label( string $for, string $text ): string {
		return '<label for="' . esc_attr( $for ) . '">' . esc_html( $text ) . '</label>';
	}

	public static function provider_details( \WP_Post $post ): void {
		$meta = Post_Types::provider_meta( $post->ID );
		wp_nonce_field( 'fd_save_provider', 'fd_provider_nonce' );
		echo '<table class="form-table" role="presentation"><tbody>';
		self::row( self::label( 'fd_credentials', __( 'Credentials', 'careframe' ) ), self::text( 'fd_credentials', $meta['credentials'], 'MD, LCSW-C' ), __( 'Shown after the name.', 'careframe' ) );
		self::row( self::label( 'fd_role', __( 'Role or title', 'careframe' ) ), self::text( 'fd_role', $meta['role'] ) );
		self::row( self::label( 'fd_languages', __( 'Languages', 'careframe' ) ), self::text( 'fd_languages', $meta['languages'], 'English, Spanish' ) );
		self::row( self::label( 'fd_location', __( 'Location line', 'careframe' ) ), self::text( 'fd_location', $meta['location'] ), __( 'Optional. When empty, the locations selected in the sidebar are listed.', 'careframe' ) );
		self::row( self::label( 'fd_phone', __( 'Phone', 'careframe' ) ), self::text( 'fd_phone', $meta['phone'], '', 'tel' ) );

		$modes  = '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Visit types', 'careframe' ) . '</legend>';
		$modes .= '<label><input type="checkbox" name="fd_modes[]" value="online" ' . checked( in_array( 'online', $meta['modes'], true ), true, false ) . '> ' . esc_html__( 'Online', 'careframe' ) . '</label><br>';
		$modes .= '<label><input type="checkbox" name="fd_modes[]" value="in_person" ' . checked( in_array( 'in_person', $meta['modes'], true ), true, false ) . '> ' . esc_html__( 'In person', 'careframe' ) . '</label></fieldset>';
		self::row( esc_html__( 'Visit types', 'careframe' ), $modes );

		$accepting = '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Availability', 'careframe' ) . '</legend>';
		foreach ( array( 'yes', 'waitlist', 'no' ) as $value ) {
			$accepting .= '<label><input type="radio" name="fd_accepting" value="' . esc_attr( $value ) . '" ' . checked( $meta['accepting'], $value, false ) . '> ' . esc_html( careframe_term( 'accepting_' . $value ) ) . '</label><br>';
		}
		$accepting .= '</fieldset>';
		self::row( esc_html__( 'Availability', 'careframe' ), $accepting );
		echo '</tbody></table>';
	}

	public static function provider_booking( \WP_Post $post ): void {
		$meta    = Post_Types::provider_meta( $post->ID );
		$options = array(
			'none'     => __( 'No booking button', 'careframe' ),
			'internal' => __( 'Calendar on this site', 'careframe' ),
			'external' => __( 'Link to an external scheduling page', 'careframe' ),
			'request'  => __( 'Appointment request form', 'careframe' ),
		);
		$select  = '<select id="fd_booking_mode" name="fd_booking_mode">';
		foreach ( $options as $value => $label ) {
			$select .= '<option value="' . esc_attr( $value ) . '" ' . selected( $meta['booking_mode'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$select .= '</select>';

		echo '<table class="form-table" role="presentation"><tbody>';
		self::row( self::label( 'fd_booking_mode', __( 'How people book', 'careframe' ) ), $select );
		self::row( self::label( 'fd_booking_url', __( 'External scheduling link', 'careframe' ) ), self::text( 'fd_booking_url', $meta['booking_url'], 'https://', 'url' ), __( 'Used when the mode above is "external". The Care Router can send people to different links by location or coverage.', 'careframe' ) );

		$services = get_posts(
			array(
				'post_type'      => Post_Types::SERVICE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$list     = '';
		foreach ( $services as $service ) {
			$list .= '<label><input type="checkbox" name="fd_services[]" value="' . (int) $service->ID . '" ' . checked( in_array( $service->ID, $meta['services'], true ), true, false ) . '> ' . esc_html( get_the_title( $service ) ) . '</label><br>';
		}
		self::row( esc_html( careframe_term( 'service_plural' ) ), $list ? '<fieldset>' . $list . '</fieldset>' : '<em>' . esc_html__( 'Add services first.', 'careframe' ) . '</em>', __( 'What this person can be booked for.', 'careframe' ) );

		$hours = '<table class="fd-hours-table"><tbody>';
		foreach ( careframe_weekdays() as $day ) {
			$hours .= '<tr><th scope="row"><label for="fd_hours_' . esc_attr( $day ) . '">' . esc_html( careframe_weekday_label( $day ) ) . '</label></th><td><input type="text" class="regular-text" id="fd_hours_' . esc_attr( $day ) . '" name="fd_hours[' . esc_attr( $day ) . ']" value="' . esc_attr( Hours::format_ranges( $meta['weekly_hours'][ $day ] ?? array() ) ) . '" placeholder="09:00-12:00, 13:00-17:00"></td></tr>';
		}
		$hours .= '</tbody></table>';
		self::row( esc_html__( 'Weekly availability', 'careframe' ), $hours, __( '24-hour times in the site timezone. Leave a day empty when unavailable. Used by the calendar on this site.', 'careframe' ) );

		self::row(
			self::label( 'fd_time_off', __( 'Time off', 'careframe' ) ),
			'<textarea id="fd_time_off" name="fd_time_off" rows="3" class="large-text code" placeholder="2026-12-24 to 2026-12-26">' . esc_textarea( Hours::format_time_off( $meta['time_off'] ) ) . '</textarea>',
			__( 'One period per line, as YYYY-MM-DD or YYYY-MM-DD to YYYY-MM-DD.', 'careframe' )
		);
		echo '</tbody></table>';
	}

	public static function service_details( \WP_Post $post ): void {
		$meta = Post_Types::service_meta( $post->ID );
		wp_nonce_field( 'fd_save_service', 'fd_service_nonce' );
		$icons = array( 'spark', 'heart', 'user', 'users', 'video', 'home', 'calendar', 'chat', 'file', 'shield', 'tool', 'bus', 'phone', 'clock' );
		$icon  = '<select id="fd_icon" name="fd_icon">';
		foreach ( $icons as $name ) {
			$icon .= '<option value="' . esc_attr( $name ) . '" ' . selected( $meta['icon'], $name, false ) . '>' . esc_html( $name ) . '</option>';
		}
		$icon .= '</select>';

		echo '<table class="form-table" role="presentation"><tbody>';
		self::row( self::label( 'fd_bookable', __( 'Online booking', 'careframe' ) ), '<label><input type="checkbox" id="fd_bookable" name="fd_bookable" value="1" ' . checked( $meta['bookable'], true, false ) . '> ' . esc_html__( 'Can be booked in the calendar', 'careframe' ) . '</label>' );
		self::row( self::label( 'fd_duration', __( 'Duration (minutes)', 'careframe' ) ), '<input type="number" id="fd_duration" name="fd_duration" min="5" max="480" step="5" value="' . (int) $meta['duration'] . '" class="small-text">' );
		self::row( self::label( 'fd_buffer', __( 'Buffer after (minutes)', 'careframe' ) ), '<input type="number" id="fd_buffer" name="fd_buffer" min="0" max="240" step="5" value="' . (int) $meta['buffer'] . '" class="small-text">', __( 'Time kept free after each appointment.', 'careframe' ) );
		self::row( self::label( 'fd_price_note', __( 'Price or coverage note', 'careframe' ) ), self::text( 'fd_price_note', $meta['price_note'], __( 'Covered by most plans', 'careframe' ) ) );
		self::row( self::label( 'fd_icon', __( 'Icon', 'careframe' ) ), $icon );
		echo '</tbody></table>';
	}

	private static function can_save( int $post_id, string $nonce_field, string $action ): bool {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}
		if ( ! isset( $_POST[ $nonce_field ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ $nonce_field ] ) ), $action ) ) {
			return false;
		}
		return current_user_can( 'edit_post', $post_id );
	}

	public static function save_provider( int $post_id, \WP_Post $post ): void {
		if ( ! self::can_save( $post_id, 'fd_provider_nonce', 'fd_save_provider' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in can_save().
		foreach ( array( 'credentials', 'role', 'languages', 'location', 'phone' ) as $key ) {
			update_post_meta( $post_id, '_fd_' . $key, isset( $_POST[ 'fd_' . $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'fd_' . $key ] ) ) : '' );
		}
		$modes = isset( $_POST['fd_modes'] ) ? array_intersect( array( 'online', 'in_person' ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['fd_modes'] ) ) ) : array();
		update_post_meta( $post_id, '_fd_modes', implode( ',', $modes ) );

		$accepting = isset( $_POST['fd_accepting'] ) ? sanitize_key( wp_unslash( $_POST['fd_accepting'] ) ) : 'yes';
		update_post_meta( $post_id, '_fd_accepting', in_array( $accepting, array( 'yes', 'waitlist', 'no' ), true ) ? $accepting : 'yes' );

		$mode = isset( $_POST['fd_booking_mode'] ) ? sanitize_key( wp_unslash( $_POST['fd_booking_mode'] ) ) : 'none';
		update_post_meta( $post_id, '_fd_booking_mode', in_array( $mode, array( 'none', 'internal', 'external', 'request' ), true ) ? $mode : 'none' );
		update_post_meta( $post_id, '_fd_booking_url', isset( $_POST['fd_booking_url'] ) ? esc_url_raw( wp_unslash( $_POST['fd_booking_url'] ) ) : '' );

		$services = isset( $_POST['fd_services'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['fd_services'] ) ) ) ) : array();
		update_post_meta( $post_id, '_fd_services', $services );

		$hours = isset( $_POST['fd_hours'] ) && is_array( $_POST['fd_hours'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['fd_hours'] ) ) : array();
		update_post_meta( $post_id, '_fd_weekly_hours', Hours::parse_week( $hours ) );
		update_post_meta( $post_id, '_fd_time_off', Hours::parse_time_off( isset( $_POST['fd_time_off'] ) ? sanitize_textarea_field( wp_unslash( $_POST['fd_time_off'] ) ) : '' ) );
		// phpcs:enable
	}

	public static function save_service( int $post_id, \WP_Post $post ): void {
		if ( ! self::can_save( $post_id, 'fd_service_nonce', 'fd_save_service' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in can_save().
		update_post_meta( $post_id, '_fd_bookable', isset( $_POST['fd_bookable'] ) ? '1' : '0' );
		update_post_meta( $post_id, '_fd_duration', max( 5, min( 480, isset( $_POST['fd_duration'] ) ? absint( $_POST['fd_duration'] ) : 30 ) ) );
		update_post_meta( $post_id, '_fd_buffer', max( 0, min( 240, isset( $_POST['fd_buffer'] ) ? absint( $_POST['fd_buffer'] ) : 0 ) ) );
		update_post_meta( $post_id, '_fd_price_note', isset( $_POST['fd_price_note'] ) ? sanitize_text_field( wp_unslash( $_POST['fd_price_note'] ) ) : '' );
		update_post_meta( $post_id, '_fd_icon', isset( $_POST['fd_icon'] ) ? sanitize_key( wp_unslash( $_POST['fd_icon'] ) ) : 'spark' );
		// phpcs:enable
	}
}
