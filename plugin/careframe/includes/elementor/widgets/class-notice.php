<?php
/**
 * Elementor widget: notice.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Notice extends Base {

	protected $component = '';

	public function get_name() {
		return 'careframe-notice';
	}

	public function get_title() {
		return esc_html__( 'Notice', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-alert';
	}

	public function get_keywords() {
		return array( 'careframe', 'notice', 'alert', 'banner', 'emergency', 'crisis' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$this->add_control(
			'tone',
			array(
				'label'   => esc_html__( 'Tone', 'careframe' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'info',
				'options' => array(
					'info'   => esc_html__( 'Information', 'careframe' ),
					'urgent' => esc_html__( 'Urgent', 'careframe' ),
					'ok'     => esc_html__( 'Positive', 'careframe' ),
				),
			)
		);
		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'careframe' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'default'     => esc_html__( 'In an emergency', 'careframe' ),
			)
		);
		$this->add_control(
			'text',
			array(
				'label'   => esc_html__( 'Text', 'careframe' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'This website is not monitored for emergencies. Call your local emergency number.', 'careframe' ),
			)
		);
		$this->add_control(
			'link_label',
			array(
				'label' => esc_html__( 'Link label', 'careframe' ),
				'type'  => Controls_Manager::TEXT,
			)
		);
		$this->add_control(
			'link',
			array(
				'label' => esc_html__( 'Link', 'careframe' ),
				'type'  => Controls_Manager::URL,
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Directory\Renderer::notice(
			array(
				'tone'       => $settings['tone'] ?? 'info',
				'title'      => $settings['title'] ?? '',
				'text'       => $settings['text'] ?? '',
				'link_label' => $settings['link_label'] ?? '',
				'link_url'   => $settings['link']['url'] ?? '',
			)
		);
	}
}
