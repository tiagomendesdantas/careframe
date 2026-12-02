<?php
/**
 * Admin menu, assets and shared helpers for the admin pages.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

defined( 'ABSPATH' ) || exit;

class Admin {

	const SLUG = 'careframe';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_to_setup' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CAREFRAME_FILE ), array( __CLASS__, 'action_links' ) );

		Settings_Page::init();
		Routing_Page::init();
		Setup_Page::init();
		Appointments_Page::init();
		Crm_Page::init();
	}

	public static function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M3 2h14a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1Zm1 2v12h12V4H4Zm6 2.200c1.300-1.500 4-.700 4 1.600 0 2.400-2.600 4.300-4 5.400-1.400-1.100-4-3-4-5.400 0-2.300 2.700-3.100 4-1.600Z"/></svg>' );

		add_menu_page( 'Careframe', 'Careframe', 'fd_view_submissions', self::SLUG, array( 'Careframe\\Admin\\Dashboard_Page', 'render' ), $icon, 25 );
		add_submenu_page( self::SLUG, __( 'Overview', 'careframe' ), __( 'Overview', 'careframe' ), 'fd_view_submissions', self::SLUG, array( 'Careframe\\Admin\\Dashboard_Page', 'render' ) );
		add_submenu_page( self::SLUG, __( 'Inbox', 'careframe' ), __( 'Inbox', 'careframe' ) . self::bubble(), 'fd_view_submissions', 'careframe-inbox', array( 'Careframe\\Admin\\Inbox_Page', 'render' ) );
		add_submenu_page( self::SLUG, __( 'Appointments', 'careframe' ), __( 'Appointments', 'careframe' ), 'fd_view_appointments', 'careframe-appointments', array( 'Careframe\\Admin\\Appointments_Page', 'render' ) );
		add_submenu_page( self::SLUG, __( 'Routing', 'careframe' ), __( 'Routing', 'careframe' ), 'fd_manage_settings', 'careframe-routing', array( 'Careframe\\Admin\\Routing_Page', 'render' ) );
		add_submenu_page( self::SLUG, __( 'CRM', 'careframe' ), __( 'CRM', 'careframe' ), 'fd_manage_settings', 'careframe-crm', array( 'Careframe\\Admin\\Crm_Page', 'render' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'careframe' ), __( 'Settings', 'careframe' ), 'fd_manage_settings', 'careframe-settings', array( 'Careframe\\Admin\\Settings_Page', 'render' ) );
		add_submenu_page( self::SLUG, __( 'Setup', 'careframe' ), __( 'Setup', 'careframe' ), 'fd_manage_settings', 'careframe-setup', array( 'Careframe\\Admin\\Setup_Page', 'render' ) );
	}

	/**
	 * Count of submissions in their form's first status, for the menu.
	 */
	private static function bubble(): string {
		if ( ! current_user_can( 'fd_view_submissions' ) ) {
			return '';
		}
		$counts = \Careframe\Forms\Submissions::counts();
		$new    = (int) ( $counts['new'] ?? 0 );
		return $new > 0 ? ' <span class="awaiting-mod"><span class="pending-count">' . number_format_i18n( $new ) . '</span></span>' : '';
	}

	public static function is_our_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return false !== strpos( (string) $screen->id, 'careframe' ) || in_array( $screen->post_type, array( 'fd_provider', 'fd_service', 'fd_form' ), true );
	}

	public static function assets(): void {
		if ( ! self::is_our_screen() ) {
			return;
		}
		wp_enqueue_style( 'careframe-admin', CAREFRAME_URL . 'assets/css/admin.css', array(), CAREFRAME_VERSION );
	}

	public static function maybe_redirect_to_setup(): void {
		if ( ! get_transient( 'fdk_redirect_to_setup' ) ) {
			return;
		}
		delete_transient( 'fdk_redirect_to_setup' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core's own bulk-activation flag.
		if ( get_option( 'fdk_setup_done' ) || wp_doing_ajax() || isset( $_GET['activate-multi'] ) || ! current_user_can( 'fd_manage_settings' ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=careframe-setup' ) );
		exit;
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=careframe-setup' ) ) . '">' . esc_html__( 'Setup', 'careframe' ) . '</a>' );
		return $links;
	}

	/**
	 * Page wrapper start.
	 */
	public static function open( string $title, string $intro = '' ): void {
		echo '<div class="wrap fd-admin"><h1 class="wp-heading-inline">' . esc_html( $title ) . '</h1><hr class="wp-header-end">';
		if ( '' !== $intro ) {
			echo '<p class="fd-admin__intro">' . esc_html( $intro ) . '</p>';
		}
		self::flash();
	}

	public static function close(): void {
		echo '</div>';
	}

	/**
	 * One-time message carried across a redirect.
	 */
	public static function set_flash( string $message, string $type = 'success' ): void {
		set_transient(
			'fdk_flash_' . get_current_user_id(),
			array(
				'message' => $message,
				'type'    => $type,
			),
			60
		);
	}

	private static function flash(): void {
		$key   = 'fdk_flash_' . get_current_user_id();
		$flash = get_transient( $key );
		if ( is_array( $flash ) && ! empty( $flash['message'] ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( 'error' === $flash['type'] ? 'error' : ( 'warning' === $flash['type'] ? 'warning' : 'success' ) ), esc_html( $flash['message'] ) );
		}
	}

	/**
	 * Stop unless the current user holds the capability.
	 */
	public static function require_cap( string $cap ): void {
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'careframe' ), 403 );
		}
	}

	public static function redirect( string $page, array $args = array() ): void {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * A UTC datetime shown in the site timezone.
	 */
	public static function local_time( string $utc, bool $with_time = true ): string {
		$ts = strtotime( $utc . ' UTC' );
		if ( ! $ts ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' ), $ts );
	}
}
