<?php
/**
 * Directory search and filtering.
 *
 * @package Careframe
 */

namespace Careframe\Directory;

defined( 'ABSPATH' ) || exit;

class Query {

	/** Filter name in URLs and REST => taxonomy. */
	const FILTERS = array(
		'specialty' => 'fd_specialty',
		'coverage'  => 'fd_coverage',
		'area'      => 'fd_area',
		'audience'  => 'fd_audience',
	);

	/**
	 * Normalise raw input (query string or REST params) into a filter array.
	 *
	 * @param array  $raw    Raw values.
	 * @param string $prefix Key prefix ("fd_" for page URLs, "" for REST).
	 */
	public static function normalise( array $raw, string $prefix = '' ): array {
		$out = array(
			'search'    => '',
			'accepting' => false,
			'mode'      => '',
			'page'      => 1,
		);
		foreach ( array_keys( self::FILTERS ) as $name ) {
			$value        = $raw[ $prefix . $name ] ?? array();
			$value        = is_array( $value ) ? $value : explode( ',', (string) $value );
			$out[ $name ] = array_values( array_filter( array_map( 'sanitize_title', $value ) ) );
		}
		if ( isset( $raw[ $prefix . 'search' ] ) ) {
			$out['search'] = mb_substr( sanitize_text_field( wp_unslash( (string) $raw[ $prefix . 'search' ] ) ), 0, 80 );
		}
		if ( ! empty( $raw[ $prefix . 'accepting' ] ) ) {
			$out['accepting'] = true;
		}
		if ( isset( $raw[ $prefix . 'mode' ] ) && in_array( $raw[ $prefix . 'mode' ], array( 'online', 'in_person' ), true ) ) {
			$out['mode'] = $raw[ $prefix . 'mode' ];
		}
		if ( isset( $raw[ $prefix . 'page' ] ) ) {
			$out['page'] = max( 1, (int) $raw[ $prefix . 'page' ] );
		}
		return $out;
	}

	/**
	 * Run a directory query.
	 *
	 * @param array $filters  From normalise().
	 * @param int   $per_page Results per page; -1 for all.
	 * @param array $fixed    Taxonomy constraints set by the page author (filter name => slugs).
	 * @return array{posts:\WP_Post[],total:int,pages:int}
	 */
	public static function run( array $filters, int $per_page = 12, array $fixed = array() ): array {
		$tax_query = array();
		foreach ( self::FILTERS as $name => $taxonomy ) {
			foreach ( array( $filters[ $name ] ?? array(), $fixed[ $name ] ?? array() ) as $slugs ) {
				if ( $slugs ) {
					$tax_query[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => $slugs,
						'operator' => 'IN',
					);
				}
			}
		}

		$meta_query = array();
		if ( ! empty( $filters['accepting'] ) ) {
			$meta_query[] = array(
				'key'   => '_fd_accepting',
				'value' => 'yes',
			);
		}
		if ( ! empty( $filters['mode'] ) ) {
			$meta_query[] = array(
				'key'     => '_fd_modes',
				'value'   => $filters['mode'],
				'compare' => 'LIKE',
			);
		}

		$args = array(
			'post_type'           => Post_Types::PROVIDER,
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'paged'               => $filters['page'] ?? 1,
			'orderby'             => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'ignore_sticky_posts' => true,
			'tax_query'           => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_query'          => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery
		);

		if ( ! empty( $filters['search'] ) ) {
			$ids = self::search_ids( $filters['search'] );
			if ( ! $ids ) {
				return array(
					'posts' => array(),
					'total' => 0,
					'pages' => 0,
				);
			}
			$args['post__in'] = $ids;
		}

		$query = new \WP_Query( $args );
		return array(
			'posts' => $query->posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * A keyword matches a provider by name, bio, credentials, role, language, or the name of any
	 * term attached to them ("anxiety", "Maryland", "Aetna").
	 *
	 * @return int[]
	 */
	private static function search_ids( string $search ): array {
		$base = array(
			'post_type'              => Post_Types::PROVIDER,
			'post_status'            => 'publish',
			'posts_per_page'         => 500,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$ids = get_posts( array_merge( $base, array( 's' => $search ) ) );

		$meta = array( 'relation' => 'OR' );
		foreach ( array( '_fd_credentials', '_fd_role', '_fd_languages', '_fd_location' ) as $key ) {
			$meta[] = array(
				'key'     => $key,
				'value'   => $search,
				'compare' => 'LIKE',
			);
		}
		$ids = array_merge( $ids, get_posts( array_merge( $base, array( 'meta_query' => $meta ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery

		$terms = get_terms(
			array(
				'taxonomy'   => array_values( self::FILTERS ),
				'name__like' => $search,
				'hide_empty' => true,
				'number'     => 30,
			)
		);
		if ( ! is_wp_error( $terms ) && $terms ) {
			$tax = array( 'relation' => 'OR' );
			foreach ( $terms as $term ) {
				$tax[] = array(
					'taxonomy' => $term->taxonomy,
					'field'    => 'term_id',
					'terms'    => array( $term->term_id ),
				);
			}
			$ids = array_merge( $ids, get_posts( array_merge( $base, array( 'tax_query' => $tax ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Terms that have at least one published provider, for filter menus.
	 *
	 * @return \WP_Term[]
	 */
	public static function terms( string $filter ): array {
		if ( ! isset( self::FILTERS[ $filter ] ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => self::FILTERS[ $filter ],
				'hide_empty' => true,
				'orderby'    => 'name',
			)
		);
		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Providers who offer a service.
	 *
	 * @return \WP_Post[]
	 */
	public static function by_service( int $service_id, int $limit = 24 ): array {
		$all = get_posts(
			array(
				'post_type'      => Post_Types::PROVIDER,
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);
		$out = array();
		foreach ( $all as $post ) {
			$services = get_post_meta( $post->ID, '_fd_services', true );
			if ( is_array( $services ) && in_array( $service_id, array_map( 'intval', $services ), true ) ) {
				$out[] = $post;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return $out;
	}
}
