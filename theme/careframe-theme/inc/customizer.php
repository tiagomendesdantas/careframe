<?php
/**
 * Customizer: design choice, notice bar, header call to action, footer small print.
 * The logo uses WordPress's own Site Identity control.
 *
 * @package Careframe_Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notice bar text may carry a link and emphasis, nothing else.
 */
function careframe_theme_sanitize_notice( $value ): string {
	return wp_kses(
		(string) $value,
		array(
			'a'      => array( 'href' => array() ),
			'strong' => array(),
			'em'     => array(),
		)
	);
}

function careframe_theme_sanitize_design( $value ): string {
	return array_key_exists( $value, careframe_theme_designs() ) ? $value : 'clinic';
}

function careframe_theme_sanitize_checkbox( $value ): bool {
	return (bool) $value;
}

function careframe_theme_customize_register( WP_Customize_Manager $wp_customize ): void {
	$wp_customize->add_section(
		'careframe_theme',
		array(
			'title'    => __( 'Careframe', 'careframe-theme' ),
			'priority' => 30,
		)
	);

	$choices = array();
	foreach ( careframe_theme_designs() as $slug => $design ) {
		$choices[ $slug ] = $design['label'];
	}
	$wp_customize->add_setting(
		'careframe_design',
		array(
			'default'           => 'clinic',
			'sanitize_callback' => 'careframe_theme_sanitize_design',
		)
	);
	$wp_customize->add_control(
		'careframe_design',
		array(
			'label'       => __( 'Design', 'careframe-theme' ),
			'description' => is_array( get_option( 'fdk_design' ) ) && get_option( 'fdk_design' )
				? __( 'A Careframe preset is active and sets the design. This choice applies only when no preset is active.', 'careframe-theme' )
				: __( 'Colours, fonts and corner shapes for the whole site.', 'careframe-theme' ),
			'section'     => 'careframe_theme',
			'type'        => 'select',
			'choices'     => $choices,
		)
	);

	$wp_customize->add_setting(
		'careframe_notice',
		array(
			'default'           => '',
			'sanitize_callback' => 'careframe_theme_sanitize_notice',
		)
	);
	$wp_customize->add_control(
		'careframe_notice',
		array(
			'label'       => __( 'Notice bar', 'careframe-theme' ),
			'description' => __( 'One sentence shown above the header on every page, for example a crisis line. Leave empty to hide it. Links are allowed.', 'careframe-theme' ),
			'section'     => 'careframe_theme',
			'type'        => 'textarea',
		)
	);

	$wp_customize->add_setting(
		'careframe_cta_label',
		array(
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'careframe_cta_label',
		array(
			'label'       => __( 'Header button label', 'careframe-theme' ),
			'description' => __( 'Leave empty to use the active preset\'s button.', 'careframe-theme' ),
			'section'     => 'careframe_theme',
			'type'        => 'text',
		)
	);

	$wp_customize->add_setting(
		'careframe_cta_url',
		array(
			'default'           => '',
			'sanitize_callback' => 'esc_url_raw',
		)
	);
	$wp_customize->add_control(
		'careframe_cta_url',
		array(
			'label'   => __( 'Header button link', 'careframe-theme' ),
			'section' => 'careframe_theme',
			'type'    => 'url',
		)
	);

	$wp_customize->add_setting(
		'careframe_header_phone',
		array(
			'default'           => true,
			'sanitize_callback' => 'careframe_theme_sanitize_checkbox',
		)
	);
	$wp_customize->add_control(
		'careframe_header_phone',
		array(
			'label'       => __( 'Show the phone number in the header', 'careframe-theme' ),
			'description' => __( 'The number comes from Careframe → Settings.', 'careframe-theme' ),
			'section'     => 'careframe_theme',
			'type'        => 'checkbox',
		)
	);

	$wp_customize->add_setting(
		'careframe_small_print',
		array(
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		)
	);
	$wp_customize->add_control(
		'careframe_small_print',
		array(
			'label'       => __( 'Footer small print', 'careframe-theme' ),
			'description' => __( 'Use {year} and {name} to insert the current year and the organisation name.', 'careframe-theme' ),
			'section'     => 'careframe_theme',
			'type'        => 'text',
		)
	);
}
add_action( 'customize_register', 'careframe_theme_customize_register' );
