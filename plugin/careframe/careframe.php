<?php
/**
 * Plugin Name:       Careframe
 * Description:       Provider directory, secure intake forms, appointment booking and CRM sync for clinics, human services providers and local service businesses. Elementor widgets and shortcodes included.
 * Version:           1.0.0
 * Requires at least: 6.8
 * Requires PHP:      7.4
 * Author:            Careframe
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       careframe
 * Domain Path:       /languages
 *
 * @package Careframe
 */

defined( 'ABSPATH' ) || exit;

define( 'CAREFRAME_VERSION', '1.0.0' );
define( 'CAREFRAME_DB_VERSION', '1' );
define( 'CAREFRAME_FILE', __FILE__ );
define( 'CAREFRAME_DIR', plugin_dir_path( __FILE__ ) );
define( 'CAREFRAME_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoloader: Careframe\Forms\Handler -> includes/forms/class-handler.php
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Careframe\\' ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class, 10 ) );
		$name  = array_pop( $parts );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = CAREFRAME_DIR . 'includes/' . str_replace( '_', '-', $dir ) . 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

require CAREFRAME_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'Careframe\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Careframe\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Careframe\\Plugin', 'boot' ), 5 );
