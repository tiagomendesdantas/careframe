<?php
/**
 * Forms module wiring.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

defined( 'ABSPATH' ) || exit;

class Module {

	public static function init(): void {
		add_action( 'rest_api_init', array( 'Careframe\\Forms\\Handler', 'routes' ) );
		add_action( 'fdk_hourly', array( 'Careframe\\Forms\\Submissions', 'purge_expired' ) );
		Uploads::init();
		if ( is_admin() ) {
			Editor::init();
			\Careframe\Admin\Inbox_Page::init();
		}
	}
}
