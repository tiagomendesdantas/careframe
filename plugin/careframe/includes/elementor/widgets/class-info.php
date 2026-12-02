<?php
/**
 * Elementor widget: info.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Info extends Base {

	protected $component = 'info';

	public function get_name() {
		return 'careframe-info';
	}

	public function get_title() {
		return esc_html__( 'Contact & Hours', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-info-box';
	}

	public function get_keywords() {
		return array( 'careframe', 'contact', 'hours', 'phone', 'address', 'opening' );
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
			'show',
			array(
				'label'       => esc_html__( 'Show', 'careframe' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => array( 'phone', 'email', 'address', 'hours' ),
				'options'     => array(
					'phone'   => esc_html__( 'Phone', 'careframe' ),
					'email'   => esc_html__( 'Email', 'careframe' ),
					'address' => esc_html__( 'Address', 'careframe' ),
					'hours'   => esc_html__( 'Hours', 'careframe' ),
				),
				'description' => esc_html__( 'The details come from Careframe → Settings.', 'careframe' ),
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Directory\Renderer::info(
			array(
				'heading' => $settings['heading'] ?? '',
				'show'    => implode( ',', (array) ( $settings['show'] ?? array() ) ),
			)
		);
	}
}
