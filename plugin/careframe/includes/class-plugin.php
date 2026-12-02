<?php
/**
 * Wires the modules together.
 *
 * @package Careframe
 */

namespace Careframe;

defined( 'ABSPATH' ) || exit;

class Plugin {

	public static function boot(): void {
		add_action( 'init', array( __CLASS__, 'textdomain' ), 1 );
		add_action( 'init', array( 'Careframe\\Installer', 'maybe_upgrade' ), 2 );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );

		Assets::init();
		Directory\Post_Types::init();
		Directory\Module::init();
		Forms\Module::init();
		Booking\Module::init();
		Crm\Dispatcher::init();
		Presets\Presets::init();
		Shortcodes::init();
		Privacy::init();
		Elementor\Integration::init();

		if ( is_admin() ) {
			Admin\Admin::init();
		}
	}

	public static function textdomain(): void {
		load_plugin_textdomain( 'careframe', false, dirname( plugin_basename( CAREFRAME_FILE ) ) . '/languages' );
	}

	public static function cron_schedules( array $schedules ): array {
		$schedules['fdk_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every five minutes', 'careframe' ),
		);
		return $schedules;
	}
}
