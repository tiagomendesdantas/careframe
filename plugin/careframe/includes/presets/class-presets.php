<?php
/**
 * Presets: one JSON file per kind of organisation. Applying one creates or updates the pages,
 * forms, directory, routing rules, wording and design for that segment.
 *
 * Everything a preset creates is tagged with `_fd_preset` (the preset) and `_fd_preset_key`
 * (the item), so applying again updates in place and never duplicates.
 *
 * @package Careframe
 */

namespace Careframe\Presets;

use Careframe\Admin\Routing_Page;
use Careframe\Audit;
use Careframe\Directory\Post_Types;
use Careframe\Directory\Query;
use Careframe\Directory\Router;
use Careframe\Forms\Forms;
use Careframe\Hours;
use Careframe\Installer;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Presets {

	const SETTINGS_KEYS = array( 'business_name', 'phone', 'email', 'address', 'booking_step', 'booking_min_notice_hours', 'booking_max_days', 'booking_reminder_hours', 'retention_days' );

	public static function init(): void {
		// Presets are applied from the Setup page; nothing runs on ordinary requests.
	}

	/**
	 * Directory holding preset files. A site can add its own with the filter.
	 *
	 * @return string[]
	 */
	private static function dirs(): array {
		return (array) apply_filters( 'careframe_preset_dirs', array( CAREFRAME_DIR . 'presets' ) );
	}

	/**
	 * Load one preset, preferring a file translated for the site language
	 * (clinic.pt_BR.json before clinic.json).
	 */
	public static function load( string $slug ): ?array {
		$slug = sanitize_key( $slug );
		if ( '' === $slug ) {
			return null;
		}
		foreach ( self::dirs() as $dir ) {
			foreach ( array( $slug . '.' . get_locale() . '.json', $slug . '.json' ) as $file ) {
				$path = trailingslashit( $dir ) . $file;
				if ( is_readable( $path ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
					$data = json_decode( (string) file_get_contents( $path ), true );
					if ( is_array( $data ) && ! empty( $data['meta']['name'] ) ) {
						return $data;
					}
				}
			}
		}
		return null;
	}

	/**
	 * slug => preset, ordered by the "order" value in each file.
	 */
	public static function available(): array {
		$out = array();
		foreach ( self::dirs() as $dir ) {
			foreach ( (array) glob( trailingslashit( $dir ) . '*.json' ) as $path ) {
				$slug = basename( $path, '.json' );
				if ( false !== strpos( $slug, '.' ) || isset( $out[ $slug ] ) ) {
					continue;
				}
				$preset = self::load( $slug );
				if ( $preset ) {
					$out[ $slug ] = $preset;
				}
			}
		}
		uasort(
			$out,
			static function ( $a, $b ) {
				return ( $a['meta']['order'] ?? 50 ) <=> ( $b['meta']['order'] ?? 50 );
			}
		);
		return $out;
	}

	/**
	 * Find the post a preset created for a key.
	 */
	private static function existing( string $post_type, string $key ): int {
		$ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_fd_preset_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Create or update a post owned by a preset.
	 */
	private static function upsert( string $post_type, string $key, string $preset, array $post ): int {
		$id   = self::existing( $post_type, $key );
		$post = array_merge(
			array(
				'post_type'   => $post_type,
				'post_status' => 'publish',
			),
			$post
		);
		if ( $id ) {
			$post['ID'] = $id;
			unset( $post['post_name'] ); // Keep the address the owner may have changed.
			$id = (int) wp_update_post( wp_slash( $post ) );
		} else {
			$id = (int) wp_insert_post( wp_slash( $post ) );
		}
		if ( $id ) {
			update_post_meta( $id, '_fd_preset_key', $key );
			update_post_meta( $id, '_fd_preset', $preset );
		}
		return $id;
	}

	/**
	 * Term names => slugs, creating missing terms.
	 *
	 * @return string[] slugs
	 */
	private static function terms( string $taxonomy, array $names ): array {
		$slugs = array();
		foreach ( $names as $name ) {
			$name = trim( (string) $name );
			if ( '' === $name ) {
				continue;
			}
			$term = term_exists( $name, $taxonomy );
			if ( ! $term ) {
				$term = wp_insert_term( $name, $taxonomy );
			}
			if ( is_wp_error( $term ) ) {
				continue;
			}
			$object = get_term( (int) $term['term_id'], $taxonomy );
			if ( $object && ! is_wp_error( $object ) ) {
				$slugs[] = $object->slug;
			}
		}
		return $slugs;
	}

	/**
	 * Replace { "page": "key" } references with real URLs, anywhere in a structure.
	 */
	private static function resolve( $value, array $page_ids ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( isset( $value['page'] ) && is_string( $value['page'] ) && isset( $page_ids[ $value['page'] ] ) ) {
			$value['url'] = get_permalink( $page_ids[ $value['page'] ] ) . ( isset( $value['hash'] ) ? '#' . ltrim( (string) $value['hash'], '#' ) : '' );
		}
		foreach ( $value as $key => $child ) {
			if ( is_array( $child ) ) {
				$value[ $key ] = self::resolve( $child, $page_ids );
			}
		}
		return $value;
	}

	/**
	 * Move the previous preset's sample content to the trash when switching presets, except
	 * anything the new preset reuses and any form that already has submissions.
	 */
	private static function retire( string $old, array $keep ): void {
		global $wpdb;
		foreach ( array( Post_Types::PROVIDER, Post_Types::SERVICE, Post_Types::FORM, 'page' ) as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
					'posts_per_page' => 500,
					'fields'         => 'ids',
					'meta_key'       => '_fd_preset', // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value'     => $old, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			foreach ( $ids as $id ) {
				$key = (string) get_post_meta( $id, '_fd_preset_key', true );
				if ( in_array( $type . ':' . $key, $keep, true ) ) {
					continue;
				}
				if ( Post_Types::FORM === $type ) {
					$table = Installer::table( 'submissions' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE form_id = %d", $id ) ) > 0 ) {
						continue;
					}
				}
				wp_trash_post( $id );
			}
		}
	}

	/**
	 * Apply a preset.
	 *
	 * @param string $slug Preset slug.
	 * @param array  $opts sample (bool): create sample providers and services; front (bool): set the front page.
	 * @return array|\WP_Error Counts of what is in place.
	 */
	public static function apply( string $slug, array $opts = array() ) {
		$preset = self::load( $slug );
		if ( ! $preset ) {
			return new \WP_Error( 'fd_preset', __( 'That preset could not be read.', 'careframe' ) );
		}
		$slug = sanitize_key( $slug );
		$opts = array_merge(
			array(
				'sample' => true,
				'front'  => true,
			),
			$opts
		);
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$previous = (string) get_option( 'fdk_preset', '' );
		if ( '' !== $previous && $previous !== $slug ) {
			$keep = array();
			foreach ( array( 'pages' => 'page', 'forms' => Post_Types::FORM, 'providers' => Post_Types::PROVIDER, 'services' => Post_Types::SERVICE ) as $group => $type ) {
				foreach ( (array) ( $preset[ $group ] ?? array() ) as $item ) {
					$keep[] = $type . ':' . ( $item['key'] ?? '' );
				}
			}
			self::retire( $previous, $keep );
		}

		// 1. Wording, then re-register so labels and addresses follow it.
		update_option( 'fdk_terminology', array_map( 'sanitize_text_field', (array) ( $preset['terminology'] ?? array() ) ), true );
		Settings::flush();
		Post_Types::register();

		// 2. Organisation details and defaults.
		$settings = array();
		foreach ( self::SETTINGS_KEYS as $key ) {
			if ( isset( $preset['settings'][ $key ] ) ) {
				$settings[ $key ] = is_int( $preset['settings'][ $key ] ) ? $preset['settings'][ $key ] : sanitize_textarea_field( (string) $preset['settings'][ $key ] );
			}
		}
		if ( isset( $preset['settings']['hours'] ) && is_array( $preset['settings']['hours'] ) ) {
			$settings['hours'] = Hours::parse_week( $preset['settings']['hours'] );
		}

		// 3. Terms.
		foreach ( Query::FILTERS as $filter => $taxonomy ) {
			self::terms( $taxonomy, (array) ( $preset['terms'][ $filter ] ?? array() ) );
		}

		// 4. Services and directory entries.
		$service_ids = array();
		$providers   = 0;
		if ( $opts['sample'] ) {
			foreach ( (array) ( $preset['services'] ?? array() ) as $order => $service ) {
				$id = self::upsert(
					Post_Types::SERVICE,
					(string) $service['key'],
					$slug,
					array(
						'post_title'   => (string) $service['title'],
						'post_name'    => (string) $service['key'],
						'post_excerpt' => (string) ( $service['excerpt'] ?? '' ),
						'post_content' => (string) ( $service['content'] ?? '' ),
						'menu_order'   => $order,
					)
				);
				if ( ! $id ) {
					continue;
				}
				update_post_meta( $id, '_fd_duration', (int) ( $service['duration'] ?? 30 ) );
				update_post_meta( $id, '_fd_buffer', (int) ( $service['buffer'] ?? 0 ) );
				update_post_meta( $id, '_fd_price_note', (string) ( $service['price_note'] ?? '' ) );
				update_post_meta( $id, '_fd_bookable', empty( $service['bookable'] ) ? '0' : '1' );
				update_post_meta( $id, '_fd_icon', sanitize_key( (string) ( $service['icon'] ?? 'spark' ) ) );
				$service_ids[ $service['key'] ] = $id;
			}

			foreach ( (array) ( $preset['providers'] ?? array() ) as $order => $provider ) {
				$id = self::upsert(
					Post_Types::PROVIDER,
					(string) $provider['key'],
					$slug,
					array(
						'post_title'   => (string) $provider['name'],
						'post_name'    => (string) $provider['key'],
						'post_excerpt' => (string) ( $provider['excerpt'] ?? '' ),
						'post_content' => (string) ( $provider['bio'] ?? '' ),
						'menu_order'   => $order,
					)
				);
				if ( ! $id ) {
					continue;
				}
				++$providers;
				foreach ( array( 'credentials', 'role', 'languages', 'location', 'phone', 'booking_url' ) as $key ) {
					update_post_meta( $id, '_fd_' . $key, (string) ( $provider[ $key ] ?? '' ) );
				}
				update_post_meta( $id, '_fd_modes', implode( ',', array_intersect( array( 'online', 'in_person' ), (array) ( $provider['modes'] ?? array() ) ) ) );
				update_post_meta( $id, '_fd_accepting', in_array( $provider['accepting'] ?? 'yes', array( 'yes', 'waitlist', 'no' ), true ) ? $provider['accepting'] ?? 'yes' : 'yes' );
				update_post_meta( $id, '_fd_booking_mode', in_array( $provider['booking_mode'] ?? 'none', array( 'none', 'internal', 'external', 'request' ), true ) ? $provider['booking_mode'] ?? 'none' : 'none' );
				update_post_meta( $id, '_fd_weekly_hours', Hours::parse_week( (array) ( $provider['hours'] ?? array() ) ) );
				update_post_meta( $id, '_fd_time_off', array() );
				$offered = array();
				foreach ( (array) ( $provider['services'] ?? array() ) as $service_key ) {
					if ( isset( $service_ids[ $service_key ] ) ) {
						$offered[] = $service_ids[ $service_key ];
					}
				}
				update_post_meta( $id, '_fd_services', $offered );
				foreach ( Query::FILTERS as $filter => $taxonomy ) {
					wp_set_object_terms( $id, self::terms( $taxonomy, (array) ( $provider['terms'][ $filter ] ?? array() ) ), $taxonomy );
				}
			}
		}

		// 5. Forms.
		$form_ids = array();
		foreach ( (array) ( $preset['forms'] ?? array() ) as $form ) {
			$id = self::upsert(
				Post_Types::FORM,
				(string) $form['key'],
				$slug,
				array(
					'post_title' => (string) $form['title'],
					'post_name'  => (string) $form['key'],
				)
			);
			if ( $id ) {
				Forms::save_schema( $id, (array) ( $form['schema'] ?? array() ) );
				$form_ids[ $form['key'] ] = $id;
			}
		}

		// 6. Pages: create them all first so links between them can be resolved.
		$page_ids = array();
		foreach ( (array) ( $preset['pages'] ?? array() ) as $order => $page ) {
			$id = self::upsert(
				'page',
				(string) $page['key'],
				$slug,
				array(
					'post_title' => (string) $page['title'],
					'post_name'  => (string) ( $page['slug'] ?? $page['key'] ),
					'menu_order' => $order,
				)
			);
			if ( $id ) {
				$page_ids[ $page['key'] ] = $id;
			}
		}
		$elementor_version = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '4.4.2';
		foreach ( (array) ( $preset['pages'] ?? array() ) as $page ) {
			if ( empty( $page_ids[ $page['key'] ] ) ) {
				continue;
			}
			$id       = $page_ids[ $page['key'] ];
			$sections = self::resolve( (array) ( $page['sections'] ?? array() ), $page_ids );
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => Page_Builder::html( $sections ),
					)
				)
			);
			update_post_meta( $id, '_elementor_data', wp_slash( (string) wp_json_encode( Page_Builder::elementor( (string) $page['key'], $sections, $form_ids ) ) ) );
			update_post_meta( $id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $id, '_elementor_template_type', 'wp-page' );
			update_post_meta( $id, '_elementor_version', $elementor_version );
			delete_post_meta( $id, '_wp_page_template' );
			delete_post_meta( $id, '_elementor_css' );
		}

		// 7. Menus.
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		$locations = is_array( $locations ) ? $locations : array();
		foreach ( (array) ( $preset['menus'] ?? array() ) as $location => $items ) {
			$name = 'Careframe ' . ucfirst( (string) $location );
			$menu = wp_get_nav_menu_object( $name );
			if ( $menu ) {
				foreach ( (array) wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'any' ) ) as $old ) {
					wp_delete_post( $old->ID, true );
				}
				$menu_id = (int) $menu->term_id;
			} else {
				$menu_id = wp_create_nav_menu( $name );
			}
			if ( is_wp_error( $menu_id ) || ! $menu_id ) {
				continue;
			}
			foreach ( (array) $items as $position => $item ) {
				if ( isset( $item['page'], $page_ids[ $item['page'] ] ) ) {
					wp_update_nav_menu_item(
						$menu_id,
						0,
						array(
							'menu-item-title'     => (string) ( $item['label'] ?? get_the_title( $page_ids[ $item['page'] ] ) ),
							'menu-item-object'    => 'page',
							'menu-item-object-id' => $page_ids[ $item['page'] ],
							'menu-item-type'      => 'post_type',
							'menu-item-status'    => 'publish',
							'menu-item-position'  => $position + 1,
						)
					);
				} elseif ( ! empty( $item['url'] ) ) {
					wp_update_nav_menu_item(
						$menu_id,
						0,
						array(
							'menu-item-title'    => (string) ( $item['label'] ?? '' ),
							'menu-item-url'      => esc_url_raw( (string) $item['url'] ),
							'menu-item-type'     => 'custom',
							'menu-item-status'   => 'publish',
							'menu-item-position' => $position + 1,
						)
					);
				}
			}
			$locations[ sanitize_key( (string) $location ) ] = $menu_id;
		}
		set_theme_mod( 'nav_menu_locations', $locations );

		// 8. Routing: term names become slugs, page references become URLs.
		$routes = self::resolve( (array) ( $preset['routes'] ?? array() ), $page_ids );
		foreach ( (array) ( $routes['rules'] ?? array() ) as $index => $rule ) {
			foreach ( (array) ( $rule['when'] ?? array() ) as $filter => $names ) {
				$routes['rules'][ $index ]['when'][ $filter ] = array_map( 'sanitize_title', (array) $names );
			}
		}
		if ( isset( $routes['fallback'] ) ) {
			$routes['fallback'] = self::resolve( (array) $routes['fallback'], $page_ids );
		}
		update_option( Router::OPTION, Routing_Page::sanitise( $routes ), false );

		// 9. Design.
		$design = (array) ( $preset['design'] ?? array() );
		if ( isset( $design['header_cta'] ) ) {
			$design['header_cta'] = self::resolve( (array) $design['header_cta'], $page_ids );
		}
		update_option( 'fdk_design', $design, true );
		if ( isset( $preset['notice'] ) ) {
			set_theme_mod( 'careframe_notice', wp_kses( (string) $preset['notice'], array( 'a' => array( 'href' => true ) ) ) );
		}

		// 10. Where things live.
		foreach ( array( 'directory' => 'directory_page_id', 'book' => 'booking_page_id', 'contact' => 'contact_page_id' ) as $key => $setting ) {
			$role_page = (string) ( $preset['roles'][ $key ] ?? $key );
			if ( isset( $page_ids[ $role_page ] ) ) {
				$settings[ $setting ] = $page_ids[ $role_page ];
			}
		}
		Settings::update( $settings );

		// The site title follows the organisation only while it is still a WordPress default.
		$title = trim( (string) get_option( 'blogname' ) );
		if ( ! empty( $settings['business_name'] ) && in_array( $title, array( '', 'My WordPress Website', 'My WordPress Site', 'My Blog', 'Careframe demo' ), true ) ) {
			try {
				update_option( 'blogname', $settings['business_name'] );
			} catch ( \Throwable $e ) {
				// Elementor copies the site name into its kit and refuses when no user is signed in
				// (WP-CLI, setup scripts). The option itself is already saved by then.
				unset( $e );
			}
		}

		if ( $opts['front'] && isset( $page_ids['home'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $page_ids['home'] );
		}

		self::prepare_elementor( $design );

		update_option( 'fdk_preset', $slug, false );
		update_option( 'fdk_setup_done', 1, false );
		delete_transient( 'fdk_redirect_to_setup' );
		flush_rewrite_rules();
		Audit::log( 'settings', 0, 'preset', $slug );

		return array(
			'pages'     => count( $page_ids ),
			'forms'     => count( $form_ids ),
			'providers' => $providers,
			'services'  => count( $service_ids ),
		);
	}

	/**
	 * Elementor settings the preset pages rely on: containers on, Elementor's own default colours
	 * and fonts off (so the theme's tokens apply), and the kit palette matched to the preset.
	 */
	private static function prepare_elementor( array $design ): void {
		update_option( 'elementor_experiment-container', 'active' );
		update_option( 'elementor_disable_color_schemes', 'yes' );
		update_option( 'elementor_disable_typography_schemes', 'yes' );

		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\\Elementor\\Plugin' ) ) {
			return;
		}
		$tokens = (array) ( $design['tokens'] ?? array() );
		try {
			$plugin = \Elementor\Plugin::$instance;
			$kit    = $plugin->kits_manager->get_active_kit();
			if ( $kit && $kit->get_id() && $tokens ) {
				$page_settings = get_post_meta( $kit->get_id(), '_elementor_page_settings', true );
				$page_settings = is_array( $page_settings ) ? $page_settings : array();
				$map           = array(
					'primary'   => $tokens['ink'] ?? '',
					'secondary' => $tokens['muted'] ?? '',
					'text'      => $tokens['ink'] ?? '',
					'accent'    => $tokens['accent'] ?? '',
				);
				$labels        = array(
					'primary'   => 'Primary',
					'secondary' => 'Secondary',
					'text'      => 'Text',
					'accent'    => 'Accent',
				);
				$system        = array();
				foreach ( $map as $id => $color ) {
					if ( '' !== $color ) {
						$system[] = array(
							'_id'   => $id,
							'title' => $labels[ $id ],
							'color' => $color,
						);
					}
				}
				$page_settings['system_colors']   = $system;

				// Fonts only when the Careframe theme is active: it ships the files, so Elementor
				// never has to fetch them from a font service.
				$families = array(
					'fraunces'  => 'Fraunces',
					'figtree'   => 'Figtree',
					'atkinson'  => 'Atkinson Hyperlegible Next',
					'archivo'   => 'Archivo',
					'work-sans' => 'Work Sans',
				);
				$display  = $families[ $design['fonts']['display'] ?? '' ] ?? '';
				$body     = $families[ $design['fonts']['body'] ?? '' ] ?? '';
				if ( 'careframe-theme' === get_template() && '' !== $display && '' !== $body ) {
					$type = array(
						'primary'   => array( 'Primary', $display, '600' ),
						'secondary' => array( 'Secondary', $display, '400' ),
						'text'      => array( 'Text', $body, '400' ),
						'accent'    => array( 'Accent', $body, '600' ),
					);
					$page_settings['system_typography'] = array();
					foreach ( $type as $id => $row ) {
						$page_settings['system_typography'][] = array(
							'_id'                    => $id,
							'title'                  => $row[0],
							'typography_typography'  => 'custom',
							'typography_font_family' => $row[1],
							'typography_font_weight' => $row[2],
						);
					}
				}
				$page_settings['container_width'] = array(
					'unit'  => 'px',
					'size'  => 1160,
					'sizes' => array(),
				);
				update_post_meta( $kit->get_id(), '_elementor_page_settings', $page_settings );
			}
			$plugin->files_manager->clear_cache();
		} catch ( \Throwable $e ) {
			// The pages still render; only the kit palette was not synchronised.
			unset( $e );
		}
	}
}
