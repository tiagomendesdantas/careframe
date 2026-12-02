<?php
/**
 * Elementor widget: form.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Form extends Base {

	protected $component = 'form';

	public function get_name() {
		return 'careframe-form';
	}

	public function get_title() {
		return esc_html__( 'Secure Form', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	public function get_keywords() {
		return array( 'careframe', 'form', 'intake', 'referral', 'contact', 'application', 'secure' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$this->add_control(
			'form',
			array(
				'label'       => esc_html__( 'Form', 'careframe' ),
				'type'        => Controls_Manager::SELECT,
				'label_block' => true,
				'options'     => array( '' => esc_html__( 'Choose a form', 'careframe' ) ) + \Careframe\Elementor\Integration::post_options( \Careframe\Directory\Post_Types::FORM ),
				'default'     => '',
				'description' => esc_html__( 'Forms are created under Careframe → Forms.', 'careframe' ),
			)
		);
		$this->heading_control();
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Forms\Renderer::render(
			array(
				'id'      => (int) ( $settings['form'] ?? 0 ),
				'heading' => $settings['heading'] ?? '',
			)
		);
	}
}
