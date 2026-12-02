<?php
/**
 * Elementor widget: faq.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Repeater;

defined( 'ABSPATH' ) || exit;

class Faq extends Base {

	protected $component = 'sections';

	public function get_name() {
		return 'careframe-faq';
	}

	public function get_title() {
		return esc_html__( 'Questions & Answers', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-help-o';
	}

	public function get_keywords() {
		return array( 'careframe', 'faq', 'questions', 'answers', 'accordion' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$repeater = new Repeater();
		$repeater->add_control(
			'question',
			array(
				'label'       => esc_html__( 'Question', 'careframe' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
			)
		);
		$repeater->add_control(
			'answer',
			array(
				'label' => esc_html__( 'Answer', 'careframe' ),
				'type'  => Controls_Manager::WYSIWYG,
			)
		);
		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Questions', 'careframe' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ question }}}',
				'default'     => array(),
			)
		);
		$this->add_control(
			'schema',
			array(
				'label'        => esc_html__( 'Add FAQ structured data', 'careframe' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		return \Careframe\Presets\Sections::faq( (array) ( $settings['items'] ?? array() ), 'yes' === ( $settings['schema'] ?? '' ) );
	}
}
