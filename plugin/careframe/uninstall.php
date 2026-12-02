<?php
/**
 * Uninstall. Data is removed only when the owner ticked "delete data" in Settings; otherwise a
 * reinstall finds everything where it was.
 *
 * @package Careframe
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$careframe_settings = get_option( 'fdk_settings', array() );
if ( empty( $careframe_settings['delete_data_on_uninstall'] ) ) {
	return;
}

define( 'CAREFRAME_DIR', plugin_dir_path( __FILE__ ) );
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
require_once CAREFRAME_DIR . 'includes/functions.php';

Careframe\Installer::destroy();
