<?php
/**
 * Elementor widget: router.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Router extends Base {

	protected $component = 'router';

	public function get_name() {
		return 'careframe-router';
	}

	public function get_title() {
		return esc_html__( 'Care Router', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-flow';
	}

	public function get_keywords() {
		return array( 'careframe', 'router', 'wizard', 'match', 'triage', 'find care', 'questions' );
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
			'fd_router_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Questions and rules are edited under Careframe → Routing.', 'careframe' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Directory\Router::render( array( 'heading' => $settings['heading'] ?? '' ) );
	}
}
