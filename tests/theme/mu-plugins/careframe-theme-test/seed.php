<?php
/**
 * One-off content for looking at the theme. Called from /?cf_seed=1.
 */

defined( 'ABSPATH' ) || exit;

function cf_test_seed_base(): void {
	$content = <<<'HTML'
<p>We are a small group practice. Every new patient starts with a sixty-minute visit, and nobody is handed a prescription in the first ten minutes. If we are not the right fit, we say so and <a href="#">point you to someone who is</a>.</p>

<h2>What a first visit looks like</h2>
<p>You talk, we listen, and by the end you leave with a plan you helped write. <strong>Bring a list of current medications</strong> and anything you have tried before, including what did <em>not</em> help.</p>
<ul>
<li>A full history, at your pace</li>
<li>A plain-language explanation of the options</li>
<li>A written summary within two working days</li>
</ul>

<h3>Before you book</h3>
<ol>
<li>Check that we are licensed in your state.</li>
<li>Have your insurance card nearby, or ask about self-pay rates.</li>
<li>Pick a provider, or let us match you.</li>
</ol>

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">Find a provider</a></div>
<!-- /wp:button -->
<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#">See what we treat</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->

<blockquote><p>I expected a checklist. I got forty minutes of someone actually paying attention.</p><cite>Patient, 2026 feedback survey</cite></blockquote>

<h3>Fees at a glance</h3>
<table>
<thead><tr><th>Visit</th><th>Length</th><th>Self-pay</th></tr></thead>
<tbody>
<tr><td>New patient evaluation</td><td>60 min</td><td>$290</td></tr>
<tr><td>Follow-up</td><td>25 min</td><td>$140</td></tr>
<tr><td>Therapy session</td><td>50 min</td><td>$165</td></tr>
</tbody>
</table>

<hr>

<h4>Small print</h4>
<p>Cancel at least 24 hours ahead and there is no charge. Use the code <code>NEW-PATIENT</code> if the form asks for one.</p>
HTML;

	$sink = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'How we work',
			'post_name'    => 'how-we-work',
			'post_content' => $content,
		)
	);

	$pages = array( 'sink' => $sink );
	foreach ( array( 'Services', 'Medication management', 'Therapy', 'Providers', 'About', 'Contact', 'Privacy', 'Accessibility', 'Careers' ) as $title ) {
		$pages[ sanitize_title( $title ) ] = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '<p>Placeholder page for the menu.</p>',
			)
		);
	}

	$news = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'News',
		)
	);
	update_option( 'page_for_posts', $news );
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $sink );

	foreach (
		array(
			'Two new clinicians join in January' => 'Dr. Imani Okafor and Lucas Ferreira, PMHNP, start seeing patients on 12 January. Both take new patients in Maryland and Virginia.',
			'Holiday hours'                      => 'We close at noon on 24 December and reopen on 2 January. Refill requests sent before 20 December are filled before the break.',
			'We now accept CareFirst'            => 'From 1 December, visits with any of our providers are in network for CareFirst BlueCross BlueShield members.',
		) as $title => $text
	) {
		wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '<p>' . $text . '</p><p>Questions? Call the front desk during office hours and we will sort it out.</p>',
			)
		);
	}

	// Menus.
	$primary = wp_create_nav_menu( 'Primary' );
	$add     = static function ( int $menu, int $page, int $parent = 0 ): int {
		return (int) wp_update_nav_menu_item(
			$menu,
			0,
			array(
				'menu-item-object-id' => $page,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => $parent,
			)
		);
	};
	$add( $primary, $sink );
	$services = $add( $primary, $pages['services'] );
	$add( $primary, $pages['medication-management'], $services );
	$add( $primary, $pages['therapy'], $services );
	$add( $primary, $pages['providers'] );
	$add( $primary, $pages['about'] );
	$add( $primary, $news );
	$add( $primary, $pages['contact'] );

	$footer = wp_create_nav_menu( 'Footer' );
	foreach ( array( 'privacy', 'accessibility', 'careers', 'contact' ) as $slug ) {
		$add( $footer, $pages[ $slug ] );
	}
	set_theme_mod(
		'nav_menu_locations',
		array(
			'primary' => $primary,
			'footer'  => $footer,
		)
	);

	update_option( 'cf_theme_test_pages', array( 'sink' => $sink, 'news' => $news ) );
	update_option( 'permalink_structure', '' );
}

function cf_test_seed_elementor(): void {
	$upload = wp_upload_dir();
	wp_mkdir_p( $upload['basedir'] );
	file_put_contents(
		$upload['basedir'] . '/cf-test.svg',
		'<svg xmlns="http://www.w3.org/2000/svg" width="1140" height="420" viewBox="0 0 1140 420"><rect width="1140" height="420" fill="#cfd8d3"/><circle cx="900" cy="120" r="180" fill="#b4c4bc"/><rect x="80" y="240" width="420" height="24" fill="#93a89e"/><rect x="80" y="284" width="280" height="24" fill="#93a89e"/></svg>'
	);

	$widget = static function ( string $id, string $type, array $settings ): array {
		return array(
			'id'         => $id,
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	};
	$data = array(
		array(
			'id'       => 'cf00001',
			'elType'   => 'container',
			'isInner'  => false,
			'settings' => array(
				'content_width'  => 'boxed',
				'flex_direction' => 'column',
				'flex_gap'       => array( 'unit' => 'px', 'size' => 22, 'column' => '22', 'row' => '22' ),
				// No padding set: the theme's default side padding for top-level containers is under test.
			),
			'elements' => array(
				$widget( 'cf00010', 'spacer', array( 'space' => array( 'unit' => 'px', 'size' => 40 ) ) ),
				$widget( 'cf00002', 'heading', array( 'title' => 'Care that starts with listening', 'header_size' => 'h1' ) ),
				$widget( 'cf00003', 'text-editor', array( 'editor' => '<p>Psychiatry and therapy for adults and teens, in person in Baltimore and by video across four states. Most new patients are seen <a href="#">within two weeks</a>.</p>' ) ),
				$widget( 'cf00004', 'button', array( 'text' => 'Find a provider', 'link' => array( 'url' => '#' ) ) ),
				$widget( 'cf00005', 'divider', array() ),
				$widget( 'cf00006', 'heading', array( 'title' => 'What to expect', 'header_size' => 'h2' ) ),
				$widget(
					'cf00007',
					'icon-list',
					array(
						'icon_list' => array(
							array( '_id' => 'a000001', 'text' => 'A sixty-minute first visit', 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ) ),
							array( '_id' => 'a000002', 'text' => 'A written plan within two days', 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ) ),
							array( '_id' => 'a000003', 'text' => 'One clinician, start to finish', 'selected_icon' => array( 'value' => 'fas fa-check', 'library' => 'fa-solid' ) ),
						),
					)
				),
				$widget( 'cf00008', 'heading', array( 'title' => 'Our rooms', 'header_size' => 'h3' ) ),
				$widget( 'cf00009', 'image', array( 'image' => array( 'url' => $upload['baseurl'] . '/cf-test.svg', 'id' => '' ), 'caption_source' => 'custom', 'caption' => 'Placeholder image used by the theme test.' ) ),
				$widget( 'cf00011', 'spacer', array( 'space' => array( 'unit' => 'px', 'size' => 40 ) ) ),
			),
		),
	);

	$el = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Elementor widgets',
			'post_name'   => 'elementor-widgets',
		)
	);
	update_post_meta( $el, '_elementor_edit_mode', 'builder' );
	update_post_meta( $el, '_elementor_template_type', 'wp-page' );
	update_post_meta( $el, '_elementor_version', ELEMENTOR_VERSION );
	update_post_meta( $el, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	update_option( 'cf_theme_test_elementor_page', $el );
}
