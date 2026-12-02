<?php
/**
 * Elementor widget: booking.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Booking extends Base {

	protected $component = 'booking';

	public function get_name() {
		return 'careframe-booking';
	}

	public function get_title() {
		return esc_html__( 'Booking', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_keywords() {
		return array( 'careframe', 'booking', 'appointment', 'calendar', 'schedule' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$this->heading_control();
		$this->add_control(
			'provider',
			array(
				'label'       => careframe_term( 'provider_singular' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'default'     => '',
				'options'     => array( '' => esc_html__( 'Let the visitor choose', 'careframe' ) ) + \Careframe\Elementor\Integration::post_options( \Careframe\Directory\Post_Types::PROVIDER ),
				'description' => esc_html__( 'Only people whose booking mode is "Calendar on this site" can be booked here.', 'careframe' ),
			)
		);
		$this->add_control(
			'service',
			array(
				'label'       => careframe_term( 'service_singular' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'default'     => '',
				'options'     => array( '' => esc_html__( 'Let the visitor choose', 'careframe' ) ) + \Careframe\Elementor\Integration::post_options( \Careframe\Directory\Post_Types::SERVICE ),
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Shortcodes::booking(
			array(
				'heading'  => $settings['heading'] ?? '',
				'provider' => (int) ( $settings['provider'] ?? 0 ),
				'service'  => (int) ( $settings['service'] ?? 0 ),
			)
		);
	}
}
