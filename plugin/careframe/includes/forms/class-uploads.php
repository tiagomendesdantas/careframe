<?php
/**
 * Uploaded documents: encrypted on disk, never reachable by URL, served only to signed-in staff.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

use Careframe\Audit;
use Careframe\Crypto;
use Careframe\Installer;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Uploads {

	const MIMES = array(
		'pdf'  => 'application/pdf',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'gif'  => 'image/gif',
		'webp' => 'image/webp',
		'heic' => 'image/heic',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xls'  => 'application/vnd.ms-excel',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'txt'  => 'text/plain',
		'rtf'  => 'application/rtf',
		'odt'  => 'application/vnd.oasis.opendocument.text',
	);

	public static function init(): void {
		add_action( 'admin_post_fd_download_file', array( __CLASS__, 'download' ) );
	}

	/**
	 * Extensions the owner allows, limited to types Careframe knows how to label.
	 *
	 * @return string[]
	 */
	public static function allowed_extensions(): array {
		$wanted = array_filter( array_map( 'trim', explode( ',', strtolower( (string) Settings::get( 'upload_types', '' ) ) ) ) );
		return array_values( array_intersect( $wanted, array_keys( self::MIMES ) ) );
	}

	public static function limits(): array {
		return array(
			'max_bytes'  => max( 1, (int) Settings::get( 'upload_max_mb', 10 ) ) * 1048576,
			'extensions' => self::allowed_extensions(),
			'max_files'  => 5,
		);
	}

	/**
	 * The private directory, created and locked down on first use.
	 */
	public static function dir(): string {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'careframe-private';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( is_dir( $dir ) && ! file_exists( $dir . '/.htaccess' ) ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n" );
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			// phpcs:enable
		}
		return $dir;
	}

	/**
	 * Encrypt and keep one uploaded file.
	 *
	 * @param array  $file          One PHP upload entry (tmp_name, name, size).
	 * @param int    $submission_id Owner.
	 * @param string $field_key     Field it was attached to.
	 */
	public static function store( array $file, int $submission_id, string $field_key ): bool {
		global $wpdb;
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			/** Tests and trusted integrations may hand over a plain path. */
			if ( ! apply_filters( 'careframe_trust_upload_path', false, $tmp ) || ! is_readable( $tmp ) ) {
				return false;
			}
		}

		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, self::allowed_extensions(), true ) ) {
			return false;
		}

		// The real content must agree with the extension; a renamed script is refused.
		$check = wp_check_filetype_and_ext( $tmp, $name, array( $ext => self::MIMES[ $ext ] ) );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return false;
		}

		$stored = bin2hex( random_bytes( 20 ) ) . '.enc';
		$path   = self::dir() . '/' . $stored;
		if ( ! Crypto::encrypt_file( $tmp, $path ) ) {
			return false;
		}
		@chmod( $path, 0600 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			Installer::table( 'files' ),
			array(
				'submission_id' => $submission_id,
				'field_key'     => $field_key,
				'stored_name'   => $stored,
				'name_sealed'   => Crypto::seal( $name ),
				'mime'          => self::MIMES[ $ext ],
				'size'          => (int) filesize( $tmp ),
				'created_at'    => careframe_now(),
			)
		);
		if ( ! $ok ) {
			wp_delete_file( $path );
			return false;
		}
		return true;
	}

	/**
	 * Files attached to a submission, with original names readable.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_submission( int $submission_id ): array {
		global $wpdb;
		$table = Installer::table( 'files' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE submission_id = %d ORDER BY id ASC", $submission_id ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['name'] = (string) ( Crypto::open( $row['name_sealed'] ) ?? __( 'file', 'careframe' ) );
			unset( $row['name_sealed'] );
		}
		return $rows;
	}

	public static function delete_for_submission( int $submission_id ): void {
		global $wpdb;
		$table = Installer::table( 'files' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT stored_name FROM $table WHERE submission_id = %d", $submission_id ) );
		foreach ( $names as $stored ) {
			$path = self::dir() . '/' . basename( $stored );
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $table, array( 'submission_id' => $submission_id ), array( '%d' ) );
	}

	public static function download_url( int $file_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=fd_download_file&file=' . $file_id ), 'fd_download_file_' . $file_id );
	}

	/**
	 * Decrypt a file for a signed-in member of staff and record that they took it.
	 */
	public static function download(): void {
		global $wpdb;
		$file_id = isset( $_GET['file'] ) ? absint( $_GET['file'] ) : 0;
		if ( ! current_user_can( 'fd_view_submissions' ) ) {
			wp_die( esc_html__( 'You do not have permission to open this file.', 'careframe' ), 403 );
		}
		check_admin_referer( 'fd_download_file_' . $file_id );

		$table = Installer::table( 'files' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $file_id ), ARRAY_A );
		if ( ! $row ) {
			wp_die( esc_html__( 'File not found.', 'careframe' ), 404 );
		}
		$path = self::dir() . '/' . basename( $row['stored_name'] );
		$name = (string) ( Crypto::open( $row['name_sealed'] ) ?? 'file' );

		$body = '';
		$ok   = Crypto::decrypt_file(
			$path,
			static function ( $chunk ) use ( &$body ) {
				$body .= $chunk;
			}
		);
		if ( ! $ok ) {
			wp_die( esc_html__( 'This file could not be decrypted. It may have been stored under a different encryption key.', 'careframe' ), 500 );
		}

		Audit::log( 'submission', (int) $row['submission_id'], 'file_downloaded', $name );

		nocache_headers();
		header( 'Content-Type: ' . $row['mime'] );
		header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $name ) . '"' );
		header( 'Content-Length: ' . strlen( $body ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- binary file body.
		exit;
	}

	/**
	 * Remove the private directory entirely (uninstall with "delete data" on).
	 */
	public static function destroy_all(): void {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'careframe-private';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/{,.}[!.,!..]*', GLOB_BRACE ) as $path ) {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		@rmdir( $dir );
	}
}
