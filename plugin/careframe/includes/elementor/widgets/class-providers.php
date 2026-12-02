<?php
/**
 * Elementor widget: providers.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Providers extends Base {

	protected $component = 'directory';

	public function get_name() {
		return 'careframe-providers';
	}

	public function get_title() {
		return esc_html__( 'Provider Cards', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-person';
	}

	public function get_keywords() {
		return array( 'careframe', 'providers', 'team', 'staff', 'cards', 'people' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'fd_content',
			array(
				'label' => esc_html__( 'Content', 'careframe' ),
			)
		);
		$this->add_control(
			'ids',
			array(
				'label'       => esc_html__( 'Show these (leave empty for the first ones)', 'careframe' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => \Careframe\Elementor\Integration::post_options( \Careframe\Directory\Post_Types::PROVIDER ),
			)
		);
		$this->add_control(
			'count',
			array(
				'label'   => esc_html__( 'How many', 'careframe' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 24,
				'default' => 4,
			)
		);
		$this->add_control(
			'columns',
			array(
				'label'   => esc_html__( 'Columns on wide screens', 'careframe' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '4',
				'options' => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);
		foreach ( \Careframe\Directory\Query::FILTERS as $filter => $taxonomy ) {
			$this->add_control(
				'only_' . $filter,
				array(
					/* translators: %s: taxonomy name, for example "Specialty". */
					'label'       => sprintf( esc_html__( 'Only: %s', 'careframe' ), careframe_term( $filter . '_singular' ) ),
					'type'        => Controls_Manager::SELECT2,
					'multiple'    => true,
					'label_block' => true,
					'options'     => \Careframe\Elementor\Integration::term_options( $taxonomy ),
				)
			);
		}
		$this->end_controls_section();

		$this->register_appearance_controls();
	}

	protected function output( array $settings ): string {
		$atts = array(
			'ids'     => (array) ( $settings['ids'] ?? array() ),
			'count'   => $settings['count'] ?? 4,
			'columns' => $settings['columns'] ?? 4,
		);
		foreach ( array_keys( \Careframe\Directory\Query::FILTERS ) as $filter ) {
			if ( ! empty( $settings[ 'only_' . $filter ] ) ) {
				$atts[ $filter ] = (array) $settings[ 'only_' . $filter ];
			}
		}
		return \Careframe\Directory\Renderer::providers( $atts );
	}
}
