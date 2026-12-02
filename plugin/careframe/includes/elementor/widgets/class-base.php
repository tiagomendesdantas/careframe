<?php
/**
 * Shared behaviour of the Careframe widgets.
 *
 * @package Careframe
 */

namespace Careframe\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;

defined( 'ABSPATH' ) || exit;

abstract class Base extends Widget_Base {

	/** Component whose assets this widget needs, or '' for the base styles only. */
	protected $component = '';

	public function get_categories() {
		return array( 'careframe' );
	}

	public function get_style_depends() {
		$styles = array( 'careframe-base' );
		if ( '' !== $this->component ) {
			$styles[] = 'careframe-' . $this->component;
		}
		if ( in_array( $this->component, array( 'router', 'profile' ), true ) ) {
			$styles[] = 'careframe-directory';
		}
		return $styles;
	}

	public function get_script_depends() {
		return in_array( $this->component, array( 'directory', 'router', 'form', 'booking' ), true )
			? array( 'careframe-core', 'careframe-' . $this->component )
			: array();
	}

	/**
	 * Colour and corner controls shared by every widget. They set the design tokens on the widget
	 * wrapper, so one widget can depart from the site palette without custom CSS.
	 */
	protected function register_appearance_controls(): void {
		$this->start_controls_section(
			'fd_appearance',
			array(
				'label' => esc_html__( 'Appearance', 'careframe' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$colors = array(
			'accent'      => esc_html__( 'Accent', 'careframe' ),
			'accent-ink'  => esc_html__( 'Text on accent', 'careframe' ),
			'accent-soft' => esc_html__( 'Soft accent', 'careframe' ),
			'surface'     => esc_html__( 'Card background', 'careframe' ),
			'ink'         => esc_html__( 'Text', 'careframe' ),
			'muted'       => esc_html__( 'Secondary text', 'careframe' ),
			'line'        => esc_html__( 'Borders', 'careframe' ),
		);
		foreach ( $colors as $token => $label ) {
			$this->add_control(
				'fd_color_' . str_replace( '-', '_', $token ),
				array(
					'label'     => $label,
					'type'      => Controls_Manager::COLOR,
					'selectors' => array(
						'{{WRAPPER}}' => '--fd-' . $token . ': {{VALUE}};',
					),
				)
			);
		}
		$this->add_control(
			'fd_radius',
			array(
				'label'      => esc_html__( 'Corner radius', 'careframe' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 28,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}}' => '--fd-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->end_controls_section();
	}

	protected function heading_control( string $default = '' ): void {
		$this->add_control(
			'heading',
			array(
				'label'       => esc_html__( 'Heading', 'careframe' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => $default,
				'label_block' => true,
			)
		);
	}

	/**
	 * Markup for this widget, from the same renderer its shortcode uses.
	 */
	abstract protected function output( array $settings ): string;

	protected function render() {
		$html = $this->output( (array) $this->get_settings_for_display() );
		if ( '' === $html && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$html = '<div class="fd fd-empty">' . esc_html( $this->get_title() ) . ': ' . esc_html__( 'nothing to show yet.', 'careframe' ) . '</div>';
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the renderers.
	}
}
