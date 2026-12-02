<?php
/**
 * Elementor widget: art.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Art extends Base {

	protected $component = 'sections';

	public function get_name() {
		return 'careframe-art';
	}

	public function get_title() {
		return esc_html__( 'Illustration', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-image';
	}

	public function get_keywords() {
		return array( 'careframe', 'illustration', 'art', 'hero', 'decoration' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$this->add_control(
			'art',
			array(
				'label'   => esc_html__( 'Illustration', 'careframe' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'clinic',
				'options' => \Careframe\Presets\Sections::art_options(),
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Presets\Sections::art( (string) ( $settings['art'] ?? 'clinic' ) );
	}
}
