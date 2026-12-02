<?php
/**
 * Elementor widget: directory.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

class Directory extends Base {

	protected $component = 'directory';

	public function get_name() {
		return 'careframe-directory';
	}

	public function get_title() {
		return esc_html__( 'Provider Directory', 'careframe' );
	}

	public function get_icon() {
		return 'eicon-search-results';
	}

	public function get_keywords() {
		return array( 'careframe', 'directory', 'providers', 'team', 'staff', 'search', 'filter' );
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
			'filters',
			array(
				'label'       => esc_html__( 'Filters shown', 'careframe' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => \Careframe\Directory\Renderer::ALL_FILTERS,
				'options'     => array(
					'search'    => esc_html__( 'Search box', 'careframe' ),
					'specialty' => careframe_term( 'specialty_singular' ),
					'coverage'  => careframe_term( 'coverage_singular' ),
					'area'      => careframe_term( 'area_singular' ),
					'audience'  => careframe_term( 'audience_singular' ),
					'mode'      => esc_html__( 'Visit type', 'careframe' ),
					'accepting' => careframe_term( 'accepting_filter' ),
				),
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'careframe' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => array(
					'grid' => esc_html__( 'Grid', 'careframe' ),
					'list' => esc_html__( 'List', 'careframe' ),
				),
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
			'per_page',
			array(
				'label'   => esc_html__( 'Results per page', 'careframe' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 48,
				'default' => 12,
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
			'heading'  => $settings['heading'] ?? '',
			'filters'  => (array) ( $settings['filters'] ?? array() ),
			'layout'   => $settings['layout'] ?? 'grid',
			'columns'  => $settings['columns'] ?? 3,
			'per_page' => $settings['per_page'] ?? 12,
		);
		foreach ( array_keys( \Careframe\Directory\Query::FILTERS ) as $filter ) {
			if ( ! empty( $settings[ 'only_' . $filter ] ) ) {
				$atts[ $filter ] = (array) $settings[ 'only_' . $filter ];
			}
		}
		return \Careframe\Directory\Renderer::directory( $atts );
	}
}
