<?php
/**
 * Lookup of stored forms.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

use Careframe\Directory\Post_Types;

defined( 'ABSPATH' ) || exit;

class Forms {

	/** @var array<int,array> */
	private static $cache = array();

	/**
	 * Find a published form by ID or key (its slug).
	 */
	public static function find( $id_or_key ): ?\WP_Post {
		if ( is_numeric( $id_or_key ) && (int) $id_or_key > 0 ) {
			$post = get_post( (int) $id_or_key );
			return ( $post && Post_Types::FORM === $post->post_type && 'publish' === $post->post_status ) ? $post : null;
		}
		$key = sanitize_title( (string) $id_or_key );
		if ( '' === $key ) {
			return null;
		}
		$posts = get_posts(
			array(
				'post_type'      => Post_Types::FORM,
				'post_status'    => 'publish',
				'name'           => $key,
				'posts_per_page' => 1,
			)
		);
		return $posts ? $posts[0] : null;
	}

	/**
	 * Normalised schema of a form.
	 */
	public static function schema( int $form_id ): array {
		if ( ! isset( self::$cache[ $form_id ] ) ) {
			self::$cache[ $form_id ] = Schema::normalise( get_post_meta( $form_id, '_fd_schema', true ) );
		}
		return self::$cache[ $form_id ];
	}

	public static function save_schema( int $form_id, $schema ): array {
		$clean = Schema::normalise( $schema );
		update_post_meta( $form_id, '_fd_schema', wp_slash( $clean ) );
		self::$cache[ $form_id ] = $clean;
		return $clean;
	}

	/**
	 * All forms, for menus.
	 *
	 * @return \WP_Post[]
	 */
	public static function all(): array {
		return get_posts(
			array(
				'post_type'      => Post_Types::FORM,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Signed timestamp proving when the form was loaded. Works behind full-page caches because the
	 * browser fetches it, and it carries no session.
	 */
	public static function token( int $form_id, ?int $now = null ): string {
		$ts = $now ?? time();
		return $ts . '.' . \Careframe\Crypto::hmac( 'form|' . $form_id . '|' . $ts, 'form-token' );
	}

	/**
	 * Seconds since the token was issued, or -1 when it is forged or malformed.
	 */
	public static function token_age( int $form_id, string $token, ?int $now = null ): int {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return -1;
		}
		$expected = \Careframe\Crypto::hmac( 'form|' . $form_id . '|' . $parts[0], 'form-token' );
		if ( ! hash_equals( $expected, $parts[1] ) ) {
			return -1;
		}
		$age = ( $now ?? time() ) - (int) $parts[0];
		return $age < 0 ? -1 : $age;
	}
}
