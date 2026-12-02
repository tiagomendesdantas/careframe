<?php
/**
 * Unit-test bootstrap: loads Careframe classes without WordPress, with the few WordPress
 * functions the pure-logic classes touch replaced by small stand-ins.
 */

define( 'CAREFRAME_TESTS', true );
define( 'ABSPATH', sys_get_temp_dir() . '/careframe-tests/' );
define( 'WP_CONTENT_DIR', ABSPATH . 'wp-content' );
define( 'CAREFRAME_DIR', dirname( __DIR__, 2 ) . '/plugin/careframe/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

@mkdir( WP_CONTENT_DIR, 0777, true );

$GLOBALS['careframe_test_options'] = array();
$GLOBALS['careframe_test_filters'] = array();

function get_option( $name, $default = false ) {
	return $GLOBALS['careframe_test_options'][ $name ] ?? $default;
}
function add_option( $name, $value ) {
	if ( isset( $GLOBALS['careframe_test_options'][ $name ] ) ) {
		return false;
	}
	$GLOBALS['careframe_test_options'][ $name ] = $value;
	return true;
}
function update_option( $name, $value ) {
	$GLOBALS['careframe_test_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['careframe_test_options'][ $name ] );
	return true;
}
function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}
function __( $text ) {
	return $text;
}
function _n( $single, $plural, $number ) {
	return 1 === (int) $number ? $single : $plural;
}
function esc_html__( $text ) {
	return $text;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
}
function wp_strip_all_tags( $text ) {
	return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) );
}
function sanitize_text_field( $text ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( $text ) ) );
}
function sanitize_textarea_field( $text ) {
	return trim( wp_strip_all_tags( $text ) );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function sanitize_title( $title ) {
	return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
}
function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}
function sanitize_email( $email ) {
	return is_email( trim( (string) $email ) ) ? trim( (string) $email ) : '';
}
function esc_url_raw( $url ) {
	return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
}
function absint( $value ) {
	return abs( (int) $value );
}
function add_filter( $tag, $callback ) {
	$GLOBALS['careframe_test_filters'][ $tag ][] = $callback;
}
function apply_filters( $tag, $value, ...$args ) {
	foreach ( $GLOBALS['careframe_test_filters'][ $tag ] ?? array() as $callback ) {
		$value = $callback( $value, ...$args );
	}
	return $value;
}
function do_action( $tag, ...$args ) {
}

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

Careframe\Crypto::use_key( str_repeat( "\x07", 32 ) );
