<?php
/**
 * Test fixture for the Careframe theme (never shipped).
 *
 * - `?cf_design=clinic|human-services|local-services` makes the request behave as if the Careframe
 *   plugin had applied that preset: it supplies the `fdk_design` option, a site name, a notice bar
 *   and organisation details. Without the parameter nothing is overridden, which exercises the
 *   theme's own default.
 * - Seeds a page of ordinary content, an Elementor page, a few posts and two menus, once.
 * - `?cf_elementor_fonts=1` leaves Elementor's Google Fonts loading at its default, to measure it.
 */

defined( 'ABSPATH' ) || exit;

function cf_test_design(): string {
	$design = isset( $_GET['cf_design'] ) ? sanitize_key( $_GET['cf_design'] ) : '';
	return in_array( $design, array( 'clinic', 'human-services', 'local-services' ), true ) ? $design : '';
}

function cf_test_fixture(): array {
	$fixtures = array(
		'clinic'         => array(
			'name'    => 'Harbor Psychiatry & Wellness',
			'notice'  => 'In crisis? Call or text <a href="tel:988">988</a>, any time. This site is not monitored for emergencies.',
			'cta'     => array( 'label' => 'Book a visit', 'url' => '/?page_id=2' ),
			'phone'   => '(410) 555-0142',
			'address' => "214 Quay Street, Suite 300\nBaltimore, MD 21202",
			'hours'   => array( 'mon' => array( array( '08:00', '18:00' ) ), 'tue' => array( array( '08:00', '18:00' ) ), 'wed' => array( array( '08:00', '18:00' ) ), 'thu' => array( array( '08:00', '18:00' ) ), 'fri' => array( array( '08:00', '16:00' ) ), 'sat' => array( array( '09:00', '13:00' ) ), 'sun' => array() ),
		),
		'human-services' => array(
			'name'    => 'Northfield Community Supports',
			'notice'  => 'Our Westminster office is closed Friday for staff training. <a href="#">Referrals stay open online.</a>',
			'cta'     => array( 'label' => 'Submit a referral', 'url' => '/?page_id=2' ),
			'phone'   => '(443) 555-0188',
			'address' => "1180 Old Mill Road\nWestminster, MD 21157",
			'hours'   => array( 'mon' => array( array( '09:00', '17:00' ) ), 'tue' => array( array( '09:00', '17:00' ) ), 'wed' => array( array( '09:00', '17:00' ) ), 'thu' => array( array( '09:00', '17:00' ) ), 'fri' => array( array( '09:00', '17:00' ) ), 'sat' => array(), 'sun' => array() ),
		),
		'local-services' => array(
			'name'    => 'Brightside Appliance Repair',
			'notice'  => 'Same-day visits on calls before 11 am, Monday to Saturday.',
			'cta'     => array( 'label' => 'Get a quote', 'url' => '/?page_id=2' ),
			'phone'   => '(512) 555-0117',
			'address' => "4402 Burnet Lane\nAustin, TX 78756",
			'hours'   => array( 'mon' => array( array( '07:00', '19:00' ) ), 'tue' => array( array( '07:00', '19:00' ) ), 'wed' => array( array( '07:00', '19:00' ) ), 'thu' => array( array( '07:00', '19:00' ) ), 'fri' => array( array( '07:00', '19:00' ) ), 'sat' => array( array( '08:00', '14:00' ) ), 'sun' => array() ),
		),
	);
	return $fixtures[ cf_test_design() ] ?? array();
}

add_filter(
	'pre_option_fdk_design',
	static function ( $pre ) {
		$slug = cf_test_design();
		if ( '' === $slug ) {
			return $pre;
		}
		$rows                 = json_decode( (string) file_get_contents( get_template_directory() . '/inc/designs.json' ), true );
		$design               = $rows[ $slug ];
		$design['header_cta'] = cf_test_fixture()['cta'];
		unset( $design['label'] );
		return $design;
	}
);

add_filter(
	'pre_option_blogname',
	static function ( $pre ) {
		$fixture = cf_test_fixture();
		return $fixture ? $fixture['name'] : $pre;
	}
);

add_filter(
	'theme_mod_careframe_notice',
	static function ( $value ) {
		$fixture = cf_test_fixture();
		return $fixture ? $fixture['notice'] : $value;
	}
);

/* Keep the chosen design while clicking around. */
add_filter(
	'page_link',
	static function ( $url ) {
		return '' !== cf_test_design() ? add_query_arg( 'cf_design', cf_test_design(), $url ) : $url;
	}
);

/* Stand-in for the plugin's settings class, so the footer and header phone have data. */
if ( '' !== cf_test_design() ) {
	require __DIR__ . '/careframe-theme-test/settings-stub.php';
}

/* What the Careframe plugin sets when a preset is applied. */
add_filter( 'pre_option_elementor_disable_color_schemes', static fn() => 'yes' );
add_filter( 'pre_option_elementor_disable_typography_schemes', static fn() => 'yes' );
add_filter( 'pre_option_elementor_experiment-container', static fn() => 'active' );
if ( empty( $_GET['cf_elementor_fonts'] ) ) {
	add_filter( 'pre_option_elementor_google_font', static fn() => '0' );
}

/* /?cf_seed=1 creates the content once and reports the page IDs. */
add_action(
	'init',
	static function () {
		if ( empty( $_GET['cf_seed'] ) ) {
			return;
		}
		require __DIR__ . '/careframe-theme-test/seed.php';
		if ( ! get_option( 'cf_theme_test_seeded' ) ) {
			update_option( 'cf_theme_test_seeded', 1 );
			cf_test_seed_base();
		}
		if ( defined( 'ELEMENTOR_VERSION' ) && ! get_option( 'cf_theme_test_elementor_page' ) ) {
			cf_test_seed_elementor();
		}
		wp_send_json(
			array(
				'theme'     => get_stylesheet(),
				'pages'     => get_option( 'cf_theme_test_pages' ),
				'elementor' => (int) get_option( 'cf_theme_test_elementor_page' ),
				'post'      => (int) ( get_posts( array( 'numberposts' => 1, 'fields' => 'ids' ) )[0] ?? 0 ),
			)
		);
	},
	99
);
