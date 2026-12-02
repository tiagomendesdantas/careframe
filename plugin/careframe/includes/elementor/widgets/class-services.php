<?php
/**
 * Elementor widget: services.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Services extends Base {

	protected $component = 'services';

	public function get_name() {
		return 'careframe-services';
	}

	public function get_title() {
		return esc_html__( 'Services', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-apps';
	}

	public function get_keywords() {
		return array( 'careframe', 'services', 'programs', 'offer', 'list' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$this->add_control(
			'count',
			array(
				'label'   => esc_html__( 'How many', 'careframe' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 48,
				'default' => 6,
			)
		);
		$this->add_control(
			'columns',
			array(
				'label'   => esc_html__( 'Columns on wide screens', 'careframe' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '3',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);
		$this->add_control(
			'show_meta',
			array(
				'label'        => esc_html__( 'Show duration and price note', 'careframe' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Directory\Renderer::services(
			array(
				'count'     => $settings['count'] ?? 6,
				'columns'   => $settings['columns'] ?? 3,
				'show_meta' => 'yes' === ( $settings['show_meta'] ?? 'yes' ) ? '1' : '0',
			)
		);
	}
}
