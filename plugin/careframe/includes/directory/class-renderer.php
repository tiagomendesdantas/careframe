<?php
/**
 * Directory output: cards, the filterable directory, provider profiles, services, contact block.
 *
 * @package Careframe
 */

namespace Careframe\Directory;

use Careframe\Assets;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Renderer {

	const ALL_FILTERS = array( 'search', 'specialty', 'coverage', 'area', 'audience', 'accepting', 'mode' );

	/** @var int Unique suffix for ids when a page holds several components. */
	private static $instance = 0;

	/** @var string Page URL to build links against when rendering outside a page request (REST). */
	public static $base_url = '';

	/**
	 * Normalise shortcode / widget attributes for the directory.
	 */
	public static function directory_config( array $atts ): array {
		$filters = $atts['filters'] ?? self::ALL_FILTERS;
		$filters = is_array( $filters ) ? $filters : array_map( 'trim', explode( ',', (string) $filters ) );
		$fixed   = array();
		foreach ( array_keys( Query::FILTERS ) as $name ) {
			$value = $atts[ $name ] ?? ( $atts['fixed'][ $name ] ?? '' );
			$value = is_array( $value ) ? $value : explode( ',', (string) $value );
			$value = array_values( array_filter( array_map( 'sanitize_title', $value ) ) );
			if ( $value ) {
				$fixed[ $name ] = $value;
			}
		}
		return array(
			'filters'  => array_values( array_intersect( self::ALL_FILTERS, $filters ) ),
			'per_page' => max( 1, min( 48, (int) ( $atts['per_page'] ?? Settings::get( 'directory_per_page', 12 ) ) ) ),
			'columns'  => max( 1, min( 4, (int) ( $atts['columns'] ?? 3 ) ) ),
			'layout'   => 'list' === ( $atts['layout'] ?? 'grid' ) ? 'list' : 'grid',
			'fixed'    => $fixed,
		);
	}

	/**
	 * The filterable directory.
	 */
	public static function directory( array $atts = array() ): string {
		Assets::enqueue( 'directory' );
		$config  = self::directory_config( $atts );
		$filters = Query::normalise( $_GET, 'fd_' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only filters.
		$results = self::results( $filters, $config );
		$uid     = 'fd-dir-' . ( ++self::$instance );
		$base    = self::current_url();
		$heading = isset( $atts['heading'] ) ? trim( (string) $atts['heading'] ) : '';

		ob_start();
		?>
		<section class="fd fd-directory" data-fd-directory data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="fd-directory__heading"><?php echo esc_html( $heading ); ?></h2>
			<?php endif; ?>
			<?php if ( $config['filters'] ) : ?>
				<form class="fd-directory__filters" method="get" action="<?php echo esc_url( $base ); ?>" role="search" aria-label="<?php /* translators: %s: plural name, for example "providers". */ echo esc_attr( sprintf( __( 'Find %s', 'careframe' ), mb_strtolower( careframe_term( 'provider_plural' ) ) ) ); ?>">
					<?php if ( in_array( 'search', $config['filters'], true ) ) : ?>
						<div class="fd-field fd-directory__search">
							<label class="fd-label" for="<?php echo esc_attr( $uid ); ?>-search"><?php esc_html_e( 'Search', 'careframe' ); ?></label>
							<input class="fd-input" type="search" id="<?php echo esc_attr( $uid ); ?>-search" name="fd_search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php echo esc_attr( careframe_term( 'search_placeholder' ) ); ?>" autocomplete="off">
						</div>
					<?php endif; ?>
					<?php
					foreach ( array_keys( Query::FILTERS ) as $name ) :
						if ( ! in_array( $name, $config['filters'], true ) || isset( $config['fixed'][ $name ] ) ) {
							continue;
						}
						$terms = Query::terms( $name );
						if ( ! $terms ) {
							continue;
						}
						$current = $filters[ $name ][0] ?? '';
						?>
						<div class="fd-field">
							<label class="fd-label" for="<?php echo esc_attr( $uid . '-' . $name ); ?>"><?php echo esc_html( careframe_term( $name . '_singular' ) ); ?></label>
							<select class="fd-select" id="<?php echo esc_attr( $uid . '-' . $name ); ?>" name="fd_<?php echo esc_attr( $name ); ?>">
								<option value=""><?php esc_html_e( 'All', 'careframe' ); ?></option>
								<?php foreach ( $terms as $term ) : ?>
									<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $current, $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					<?php endforeach; ?>
					<?php if ( in_array( 'mode', $config['filters'], true ) ) : ?>
						<div class="fd-field">
							<label class="fd-label" for="<?php echo esc_attr( $uid ); ?>-mode"><?php esc_html_e( 'Visit type', 'careframe' ); ?></label>
							<select class="fd-select" id="<?php echo esc_attr( $uid ); ?>-mode" name="fd_mode">
								<option value=""><?php esc_html_e( 'All', 'careframe' ); ?></option>
								<option value="online" <?php selected( $filters['mode'], 'online' ); ?>><?php esc_html_e( 'Online', 'careframe' ); ?></option>
								<option value="in_person" <?php selected( $filters['mode'], 'in_person' ); ?>><?php esc_html_e( 'In person', 'careframe' ); ?></option>
							</select>
						</div>
					<?php endif; ?>
					<?php if ( in_array( 'accepting', $config['filters'], true ) ) : ?>
						<label class="fd-check fd-directory__accepting">
							<input type="checkbox" name="fd_accepting" value="1" <?php checked( $filters['accepting'] ); ?>>
							<span><?php echo esc_html( careframe_term( 'accepting_filter' ) ); ?></span>
						</label>
					<?php endif; ?>
					<div class="fd-directory__buttons">
						<button class="fd-btn fd-btn--primary" type="submit"><?php echo careframe_icon( 'search', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php esc_html_e( 'Search', 'careframe' ); ?></button>
						<a class="fd-btn fd-btn--quiet" href="<?php echo esc_url( $base ); ?>" data-fd-reset><?php esc_html_e( 'Clear', 'careframe' ); ?></a>
					</div>
				</form>
			<?php endif; ?>
			<p class="fd-directory__summary" role="status" aria-live="polite" data-fd-summary><?php echo esc_html( $results['summary'] ); ?></p>
			<div class="fd-directory__results" data-fd-results tabindex="-1">
				<?php echo $results['html']; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Result list for a set of filters. Shared by the first page render and the REST endpoint.
	 *
	 * @return array{html:string,total:int,pages:int,summary:string}
	 */
	public static function results( array $filters, array $config ): array {
		$found = Query::run( $filters, $config['per_page'], $config['fixed'] );
		$noun  = 1 === $found['total'] ? careframe_term( 'provider_singular' ) : careframe_term( 'provider_plural' );

		if ( ! $found['posts'] ) {
			$html = '<div class="fd-empty"><p>' . esc_html(
				sprintf(
					/* translators: %s: plural name, for example "providers". */
					__( 'No %s match these filters. Try removing one.', 'careframe' ),
					mb_strtolower( careframe_term( 'provider_plural' ) )
				)
			) . '</p></div>';
			return array(
				'html'    => $html,
				'total'   => 0,
				'pages'   => 0,
				'summary' => sprintf( '0 %s', mb_strtolower( careframe_term( 'provider_plural' ) ) ),
			);
		}

		$html  = self::cards( $found['posts'], $config );
		$html .= self::pagination( (int) $filters['page'], $found['pages'], $filters );

		return array(
			'html'    => $html,
			'total'   => $found['total'],
			'pages'   => $found['pages'],
			'summary' => sprintf( '%s %s', number_format_i18n( $found['total'] ), mb_strtolower( $noun ) ),
		);
	}

	/**
	 * @param \WP_Post[] $posts  Providers.
	 * @param array      $config Layout config.
	 */
	public static function cards( array $posts, array $config = array() ): string {
		$layout  = $config['layout'] ?? 'grid';
		$columns = (int) ( $config['columns'] ?? 3 );
		$html    = sprintf( '<ul class="fd-cards fd-cards--%s fd-cols-%d">', esc_attr( $layout ), $columns );
		foreach ( $posts as $post ) {
			$html .= self::card( $post, $config );
		}
		return $html . '</ul>';
	}

	public static function card( \WP_Post $post, array $config = array() ): string {
		$meta  = Post_Types::provider_meta( $post->ID );
		$url   = get_permalink( $post );
		$name  = get_the_title( $post );
		$level = isset( $config['heading_level'] ) ? max( 2, min( 4, (int) $config['heading_level'] ) ) : 3;

		$specialties = wp_get_post_terms( $post->ID, 'fd_specialty', array( 'fields' => 'names' ) );
		$specialties = is_wp_error( $specialties ) ? array() : $specialties;
		$areas       = wp_get_post_terms( $post->ID, 'fd_area', array( 'fields' => 'names' ) );
		$areas       = is_wp_error( $areas ) ? array() : $areas;

		ob_start();
		?>
		<li class="fd-pcard">
			<div class="fd-pcard__photo"><?php echo self::photo( $post, 96 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<div class="fd-pcard__body">
				<<?php echo 'h' . (int) $level; ?> class="fd-pcard__name">
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?><?php if ( '' !== $meta['credentials'] ) : ?><span class="fd-pcard__cred">, <?php echo esc_html( $meta['credentials'] ); ?></span><?php endif; ?></a>
				</<?php echo 'h' . (int) $level; ?>>
				<?php if ( '' !== $meta['role'] ) : ?>
					<p class="fd-pcard__role"><?php echo esc_html( $meta['role'] ); ?></p>
				<?php endif; ?>
				<?php if ( $specialties ) : ?>
					<ul class="fd-chips" aria-label="<?php echo esc_attr( careframe_term( 'specialty_plural' ) ); ?>">
						<?php foreach ( array_slice( $specialties, 0, 3 ) as $label ) : ?>
							<li class="fd-chip"><?php echo esc_html( $label ); ?></li>
						<?php endforeach; ?>
						<?php if ( count( $specialties ) > 3 ) : ?>
							<li class="fd-chip fd-chip--more"><?php /* translators: %d: number of additional items. */ echo esc_html( sprintf( __( '+%d more', 'careframe' ), count( $specialties ) - 3 ) ); ?></li>
						<?php endif; ?>
					</ul>
				<?php endif; ?>
				<?php echo self::facts( $meta, $areas, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<p class="fd-badge fd-badge--<?php echo esc_attr( $meta['accepting'] ); ?>"><?php echo esc_html( careframe_term( 'accepting_' . $meta['accepting'] ) ); ?></p>
			</div>
			<div class="fd-pcard__actions">
				<?php echo self::booking_action( $post, $meta, true ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<a class="fd-btn fd-btn--quiet fd-btn--sm" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( careframe_term( 'profile_cta' ) . ': ' . $name ); ?>"><?php echo esc_html( careframe_term( 'profile_cta' ) ); ?></a>
			</div>
		</li>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Featured image, or a monogram when there is none.
	 */
	public static function photo( \WP_Post $post, int $size ): string {
		if ( has_post_thumbnail( $post ) ) {
			return get_the_post_thumbnail(
				$post,
				$size > 150 ? 'medium' : 'thumbnail',
				array(
					'class'   => 'fd-photo',
					'alt'     => get_the_title( $post ),
					'loading' => 'lazy',
					'style'   => sprintf( 'width:%1$dpx;height:%1$dpx', $size ),
				)
			);
		}
		return careframe_monogram( get_the_title( $post ), $size );
	}

	/**
	 * Location, visit type, languages, phone.
	 */
	private static function facts( array $meta, array $areas, bool $compact ): string {
		$items = array();
		$place = '' !== $meta['location'] ? $meta['location'] : implode( ', ', array_slice( $areas, 0, $compact ? 3 : 20 ) );
		if ( $compact && '' === $meta['location'] && count( $areas ) > 3 ) {
			/* translators: %d: number of additional items. */
			$place .= ' ' . sprintf( __( '+%d more', 'careframe' ), count( $areas ) - 3 );
		}
		if ( '' !== $place ) {
			$items[] = careframe_icon( 'pin', 16 ) . '<span>' . esc_html( $place ) . '</span>';
		}
		$modes = array();
		if ( in_array( 'online', $meta['modes'], true ) ) {
			$modes[] = __( 'Online', 'careframe' );
		}
		if ( in_array( 'in_person', $meta['modes'], true ) ) {
			$modes[] = __( 'In person', 'careframe' );
		}
		if ( $modes ) {
			$items[] = careframe_icon( in_array( 'online', $meta['modes'], true ) ? 'video' : 'user', 16 ) . '<span>' . esc_html( implode( ' · ', $modes ) ) . '</span>';
		}
		if ( ! $compact && '' !== $meta['languages'] ) {
			$items[] = careframe_icon( 'chat', 16 ) . '<span>' . esc_html( $meta['languages'] ) . '</span>';
		}
		if ( ! $compact && '' !== $meta['phone'] ) {
			$items[] = careframe_icon( 'phone', 16 ) . '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $meta['phone'] ) ) . '">' . esc_html( $meta['phone'] ) . '</a>';
		}
		if ( ! $items ) {
			return '';
		}
		return '<ul class="fd-facts"><li>' . implode( '</li><li>', $items ) . '</li></ul>';
	}

	/**
	 * The primary action for a provider, depending on how they take bookings.
	 */
	public static function booking_action( \WP_Post $post, array $meta, bool $compact = false ): string {
		if ( 'no' === $meta['accepting'] ) {
			return '';
		}
		$name  = get_the_title( $post );
		$class = 'fd-btn fd-btn--primary' . ( $compact ? ' fd-btn--sm' : '' );

		switch ( $meta['booking_mode'] ) {
			case 'internal':
				return sprintf(
					'<a class="%s" href="%s" aria-label="%s">%s%s</a>',
					esc_attr( $class ),
					esc_url( get_permalink( $post ) . '#book' ),
					/* translators: %s: provider name. */
					esc_attr( sprintf( __( 'Book with %s', 'careframe' ), $name ) ),
					careframe_icon( 'calendar', 18 ),
					esc_html( $compact ? __( 'Book', 'careframe' ) : careframe_term( 'book_cta' ) )
				);
			case 'external':
				if ( '' === $meta['booking_url'] ) {
					return '';
				}
				return sprintf(
					'<a class="%s" href="%s" target="_blank" rel="noopener noreferrer" aria-label="%s">%s%s</a>',
					esc_attr( $class ),
					esc_url( $meta['booking_url'] ),
					/* translators: %s: provider name. */
					esc_attr( sprintf( __( 'Book with %s (opens in a new tab)', 'careframe' ), $name ) ),
					esc_html( $compact ? __( 'Book', 'careframe' ) : careframe_term( 'book_cta' ) ),
					careframe_icon( 'external', 16 )
				);
			case 'request':
				return sprintf(
					'<a class="%s" href="%s" aria-label="%s">%s</a>',
					esc_attr( $class ),
					esc_url( get_permalink( $post ) . '#request' ),
					/* translators: %s: provider name. */
					esc_attr( sprintf( __( 'Request an appointment with %s', 'careframe' ), $name ) ),
					esc_html( $compact ? __( 'Request', 'careframe' ) : careframe_term( 'request_cta' ) )
				);
		}
		return '';
	}

	private static function pagination( int $page, int $pages, array $filters ): string {
		if ( $pages < 2 ) {
			return '';
		}
		$args = array();
		foreach ( array_keys( Query::FILTERS ) as $name ) {
			if ( ! empty( $filters[ $name ] ) ) {
				$args[ 'fd_' . $name ] = implode( ',', $filters[ $name ] );
			}
		}
		if ( '' !== $filters['search'] ) {
			$args['fd_search'] = $filters['search'];
		}
		if ( $filters['accepting'] ) {
			$args['fd_accepting'] = 1;
		}
		if ( '' !== $filters['mode'] ) {
			$args['fd_mode'] = $filters['mode'];
		}
		$base = self::current_url();
		$link = static function ( int $target, string $label, string $rel = '' ) use ( $args, $base, $page ) {
			$url = add_query_arg( array_merge( $args, $target > 1 ? array( 'fd_page' => $target ) : array() ), $base );
			if ( $target === $page ) {
				return sprintf( '<li><span class="fd-page is-current" aria-current="page">%s</span></li>', esc_html( $label ) );
			}
			return sprintf( '<li><a class="fd-page" href="%s" data-fd-page="%d"%s>%s</a></li>', esc_url( $url ), $target, $rel ? ' rel="' . esc_attr( $rel ) . '"' : '', esc_html( $label ) );
		};

		$html = '<nav class="fd-pagination" aria-label="' . esc_attr__( 'Results pages', 'careframe' ) . '"><ul>';
		if ( $page > 1 ) {
			$html .= $link( $page - 1, __( 'Previous', 'careframe' ), 'prev' );
		}
		for ( $i = 1; $i <= $pages; $i++ ) {
			if ( $pages > 7 && $i > 2 && $i < $pages - 1 && abs( $i - $page ) > 1 ) {
				if ( 3 === $i || $i === $pages - 2 ) {
					$html .= '<li aria-hidden="true">…</li>';
				}
				continue;
			}
			$html .= $link( $i, (string) $i );
		}
		if ( $page < $pages ) {
			$html .= $link( $page + 1, __( 'Next', 'careframe' ), 'next' );
		}
		return $html . '</ul></nav>';
	}

	/**
	 * A fixed row of provider cards (featured, or the first N).
	 */
	public static function providers( array $atts = array() ): string {
		Assets::enqueue( 'directory' );
		$config = self::directory_config( $atts );
		$count  = max( 1, min( 24, (int) ( $atts['count'] ?? 4 ) ) );
		$ids    = array_filter( array_map( 'intval', is_array( $atts['ids'] ?? '' ) ? $atts['ids'] : explode( ',', (string) ( $atts['ids'] ?? '' ) ) ) );

		if ( $ids ) {
			$posts = get_posts(
				array(
					'post_type'      => Post_Types::PROVIDER,
					'post_status'    => 'publish',
					'post__in'       => $ids,
					'orderby'        => 'post__in',
					'posts_per_page' => count( $ids ),
				)
			);
		} else {
			$found = Query::run( Query::normalise( array() ), $count, $config['fixed'] );
			$posts = $found['posts'];
		}
		if ( ! $posts ) {
			return '';
		}
		$config['columns'] = max( 1, min( 4, (int) ( $atts['columns'] ?? min( 4, count( $posts ) ) ) ) );
		return '<div class="fd fd-providers">' . self::cards( $posts, $config ) . '</div>';
	}

	/**
	 * Full provider profile.
	 */
	public static function profile( \WP_Post $post ): string {
		Assets::enqueue( 'directory' );
		Assets::enqueue( 'profile' );
		$meta = Post_Types::provider_meta( $post->ID );
		$name = get_the_title( $post );

		$groups = array();
		foreach ( Post_Types::TAXONOMIES as $taxonomy => $key ) {
			$terms = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $terms ) && $terms ) {
				$groups[ $key ] = $terms;
			}
		}

		$services = array();
		foreach ( $meta['services'] as $service_id ) {
			$service = get_post( $service_id );
			if ( $service && 'publish' === $service->post_status ) {
				$services[] = $service;
			}
		}

		$content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.

		ob_start();
		?>
		<article class="fd fd-profile">
			<header class="fd-profile__head">
				<div class="fd-profile__photo"><?php echo self::photo( $post, 168 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
				<div class="fd-profile__intro">
					<?php if ( '' !== $meta['role'] ) : ?>
						<p class="fd-eyebrow"><?php echo esc_html( $meta['role'] ); ?></p>
					<?php endif; ?>
					<h1 class="fd-profile__name"><?php echo esc_html( $name ); ?><?php if ( '' !== $meta['credentials'] ) : ?><span class="fd-profile__cred">, <?php echo esc_html( $meta['credentials'] ); ?></span><?php endif; ?></h1>
					<p class="fd-badge fd-badge--<?php echo esc_attr( $meta['accepting'] ); ?>"><?php echo esc_html( careframe_term( 'accepting_' . $meta['accepting'] ) ); ?></p>
					<?php echo self::facts( $meta, $groups['area'] ?? array(), false ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				</div>
			</header>
			<div class="fd-profile__layout">
				<div class="fd-profile__main">
					<?php if ( '' !== trim( wp_strip_all_tags( $content ) ) ) : ?>
						<div class="fd-prose"><?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered post content. ?></div>
					<?php endif; ?>
					<?php foreach ( $groups as $key => $terms ) : ?>
						<section class="fd-profile__group">
							<h2><?php echo esc_html( careframe_term( $key . '_plural' ) ); ?></h2>
							<ul class="fd-chips">
								<?php foreach ( $terms as $label ) : ?>
									<li class="fd-chip"><?php echo esc_html( $label ); ?></li>
								<?php endforeach; ?>
							</ul>
						</section>
					<?php endforeach; ?>
					<?php if ( $services ) : ?>
						<section class="fd-profile__group">
							<h2><?php echo esc_html( careframe_term( 'service_plural' ) ); ?></h2>
							<ul class="fd-profile__services">
								<?php foreach ( $services as $service ) : ?>
									<?php $smeta = Post_Types::service_meta( $service->ID ); ?>
									<li>
										<a href="<?php echo esc_url( get_permalink( $service ) ); ?>"><?php echo esc_html( get_the_title( $service ) ); ?></a>
										<span class="fd-muted">
											<?php
											$bits = array();
											if ( $smeta['bookable'] ) {
												/* translators: %d: minutes. */
												$bits[] = sprintf( __( '%d min', 'careframe' ), $smeta['duration'] );
											}
											if ( '' !== $smeta['price_note'] ) {
												$bits[] = $smeta['price_note'];
											}
											echo esc_html( implode( ' · ', $bits ) );
											?>
										</span>
									</li>
								<?php endforeach; ?>
							</ul>
						</section>
					<?php endif; ?>
				</div>
				<?php echo self::profile_aside( $post, $meta ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>
			<p class="fd-profile__back"><a href="<?php echo esc_url( self::directory_url() ); ?>">&larr; <?php /* translators: %s: plural name, for example "providers". */ echo esc_html( sprintf( __( 'All %s', 'careframe' ), mb_strtolower( careframe_term( 'provider_plural' ) ) ) ); ?></a></p>
			<?php echo self::json_ld( $post, $meta, $groups ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		</article>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The side panel of a profile: booking calendar, external booking link or request form.
	 */
	private static function profile_aside( \WP_Post $post, array $meta ): string {
		$name = get_the_title( $post );
		$html = '';

		if ( 'no' === $meta['accepting'] ) {
			$html = '<div class="fd-card"><p>' . esc_html( careframe_term( 'accepting_no' ) ) . '.</p></div>';
		} elseif ( 'internal' === $meta['booking_mode'] ) {
			$html = '<div id="book" class="fd-profile__panel">' . \Careframe\Booking\Renderer::render(
				array(
					'provider' => $post->ID,
					'heading'  => careframe_term( 'book_cta' ),
				)
			) . '</div>';
		} elseif ( 'external' === $meta['booking_mode'] && '' !== $meta['booking_url'] ) {
			$html  = '<div id="book" class="fd-card fd-profile__panel fd-stack">';
			$html .= '<h2>' . esc_html( careframe_term( 'book_cta' ) ) . '</h2>';
			/* translators: %s: provider name. */
			$html .= '<p class="fd-muted">' . esc_html( sprintf( __( 'Scheduling for %s opens in a secure booking page.', 'careframe' ), $name ) ) . '</p>';
			$html .= '<p>' . self::booking_action( $post, $meta ) . '</p>';
			$html .= '</div>';
		} elseif ( 'request' === $meta['booking_mode'] ) {
			$form = \Careframe\Forms\Renderer::render(
				array(
					'key'     => (string) apply_filters( 'careframe_request_form_key', 'appointment-request', $post ),
					'prefill' => array( 'provider' => $name ),
				)
			);
			if ( '' !== $form ) {
				$html = '<div id="request" class="fd-card fd-profile__panel fd-stack"><h2>' . esc_html( careframe_term( 'request_cta' ) ) . '</h2>' . $form . '</div>';
			}
		}

		return '' === $html ? '' : '<aside class="fd-profile__aside">' . $html . '</aside>';
	}

	private static function json_ld( \WP_Post $post, array $meta, array $groups ): string {
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Person',
			'name'     => get_the_title( $post ),
			'url'      => get_permalink( $post ),
			'worksFor' => array(
				'@type' => 'Organization',
				'name'  => (string) Settings::get( 'business_name', get_bloginfo( 'name' ) ),
				'url'   => home_url( '/' ),
			),
		);
		if ( '' !== $meta['role'] ) {
			$data['jobTitle'] = $meta['role'];
		}
		if ( '' !== $meta['credentials'] ) {
			$data['honorificSuffix'] = $meta['credentials'];
		}
		if ( ! empty( $groups['specialty'] ) ) {
			$data['knowsAbout'] = array_values( $groups['specialty'] );
		}
		if ( '' !== $meta['languages'] ) {
			$data['knowsLanguage'] = array_map( 'trim', explode( ',', $meta['languages'] ) );
		}
		if ( has_post_thumbnail( $post ) ) {
			$data['image'] = get_the_post_thumbnail_url( $post, 'medium' );
		}
		$data = apply_filters( 'careframe_provider_schema', $data, $post );
		return $data ? '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' : '';
	}

	/**
	 * Services as a grid or list.
	 */
	public static function services( array $atts = array() ): string {
		Assets::enqueue( 'services' );
		$count   = max( 1, min( 48, (int) ( $atts['count'] ?? 12 ) ) );
		$columns = max( 1, min( 4, (int) ( $atts['columns'] ?? 3 ) ) );
		$posts   = get_posts(
			array(
				'post_type'      => Post_Types::SERVICE,
				'post_status'    => 'publish',
				'posts_per_page' => $count,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			)
		);
		if ( ! $posts ) {
			return '';
		}
		$show_meta = ! isset( $atts['show_meta'] ) || ! in_array( $atts['show_meta'], array( '0', 0, false, 'no' ), true );

		$html = sprintf( '<div class="fd fd-services"><ul class="fd-services__list fd-cols-%d">', $columns );
		foreach ( $posts as $post ) {
			$meta  = Post_Types::service_meta( $post->ID );
			$bits  = array();
			$text  = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 24 );
			if ( $show_meta && $meta['bookable'] ) {
				/* translators: %d: minutes. */
				$bits[] = sprintf( __( '%d min', 'careframe' ), $meta['duration'] );
			}
			if ( $show_meta && '' !== $meta['price_note'] ) {
				$bits[] = $meta['price_note'];
			}
			$html .= '<li class="fd-service">';
			$html .= '<span class="fd-service__icon">' . careframe_icon( $meta['icon'], 24 ) . '</span>';
			$html .= '<h3 class="fd-service__name"><a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></h3>';
			if ( '' !== $text ) {
				$html .= '<p class="fd-service__text">' . esc_html( $text ) . '</p>';
			}
			if ( $bits ) {
				$html .= '<p class="fd-service__meta fd-muted">' . esc_html( implode( ' · ', $bits ) ) . '</p>';
			}
			$html .= '</li>';
		}
		return $html . '</ul></div>';
	}

	/**
	 * Organisation contact details and opening hours.
	 */
	public static function info( array $atts = array() ): string {
		Assets::enqueue( 'info' );
		$show    = array_map( 'trim', explode( ',', (string) ( $atts['show'] ?? 'phone,email,address,hours' ) ) );
		$phone   = (string) Settings::get( 'phone', '' );
		$email   = (string) Settings::get( 'email', '' );
		$address = (string) Settings::get( 'address', '' );
		$hours   = Settings::hours();

		$html = '<div class="fd fd-info">';
		if ( ! empty( $atts['heading'] ) ) {
			$html .= '<h2 class="fd-info__heading">' . esc_html( $atts['heading'] ) . '</h2>';
		}
		$html .= '<ul class="fd-info__list">';
		if ( in_array( 'phone', $show, true ) && '' !== $phone ) {
			$html .= '<li>' . careframe_icon( 'phone' ) . '<div><strong>' . esc_html__( 'Phone', 'careframe' ) . '</strong><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a></div></li>';
		}
		if ( in_array( 'email', $show, true ) && '' !== $email ) {
			$html .= '<li>' . careframe_icon( 'mail' ) . '<div><strong>' . esc_html__( 'Email', 'careframe' ) . '</strong><a href="mailto:' . esc_attr( antispambot( $email ) ) . '">' . esc_html( antispambot( $email ) ) . '</a></div></li>';
		}
		if ( in_array( 'address', $show, true ) && '' !== $address ) {
			$html .= '<li>' . careframe_icon( 'pin' ) . '<div><strong>' . esc_html__( 'Address', 'careframe' ) . '</strong><span>' . nl2br( esc_html( $address ) ) . '</span></div></li>';
		}
		$html .= '</ul>';

		if ( in_array( 'hours', $show, true ) && array_filter( $hours ) ) {
			$html .= '<table class="fd-info__hours"><caption>' . esc_html__( 'Hours', 'careframe' ) . '</caption><tbody>';
			foreach ( careframe_weekdays() as $day ) {
				$ranges = array();
				foreach ( (array) ( $hours[ $day ] ?? array() ) as $range ) {
					if ( is_array( $range ) && 2 === count( $range ) ) {
						$ranges[] = self::clock( $range[0] ) . ' – ' . self::clock( $range[1] );
					}
				}
				$html .= '<tr><th scope="row">' . esc_html( careframe_weekday_label( $day ) ) . '</th><td>' . esc_html( $ranges ? implode( ', ', $ranges ) : __( 'Closed', 'careframe' ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		return $html . '</div>';
	}

	/**
	 * Format "13:30" in the site's time format.
	 */
	public static function clock( string $hhmm ): string {
		$time = \DateTimeImmutable::createFromFormat( '!H:i', $hhmm, new \DateTimeZone( 'UTC' ) );
		return $time ? wp_date( get_option( 'time_format' ), $time->getTimestamp(), new \DateTimeZone( 'UTC' ) ) : $hhmm;
	}

	/**
	 * Informational or urgent banner.
	 */
	public static function notice( array $atts = array() ): string {
		Assets::enqueue( 'base' );
		$tone  = in_array( $atts['tone'] ?? 'info', array( 'info', 'urgent', 'ok' ), true ) ? $atts['tone'] ?? 'info' : 'info';
		$title = trim( (string) ( $atts['title'] ?? '' ) );
		$text  = trim( (string) ( $atts['text'] ?? '' ) );
		if ( '' === $title && '' === $text ) {
			return '';
		}
		$icon = 'urgent' === $tone ? 'alert' : ( 'ok' === $tone ? 'check' : 'info' );
		$html = '<div class="fd fd-notice fd-notice--' . esc_attr( $tone ) . '"' . ( 'urgent' === $tone ? ' role="note"' : '' ) . '>' . careframe_icon( $icon, 22 ) . '<div>';
		if ( '' !== $title ) {
			$html .= '<strong>' . esc_html( $title ) . '</strong>';
		}
		if ( '' !== $text ) {
			$html .= '<span>' . wp_kses( $text, array( 'a' => array( 'href' => true ), 'strong' => array(), 'em' => array(), 'br' => array() ) ) . '</span>';
		}
		if ( ! empty( $atts['link_url'] ) && ! empty( $atts['link_label'] ) ) {
			$html .= ' <a href="' . esc_url( $atts['link_url'] ) . '">' . esc_html( $atts['link_label'] ) . '</a>';
		}
		return $html . '</div></div>';
	}

	/**
	 * The page that holds the directory, used for "back" links.
	 */
	public static function directory_url(): string {
		$page_id = (int) Settings::get( 'directory_page_id', 0 );
		if ( $page_id && 'publish' === get_post_status( $page_id ) ) {
			return (string) get_permalink( $page_id );
		}
		return home_url( '/' . sanitize_title( careframe_term( 'directory_slug' ) ) . '/' );
	}

	/**
	 * Current page URL without Careframe's own query parameters.
	 */
	public static function current_url(): string {
		if ( '' !== self::$base_url ) {
			return self::$base_url;
		}
		$id = get_queried_object_id();
		if ( $id && is_singular() ) {
			return (string) get_permalink( $id );
		}
		global $wp;
		return home_url( isset( $wp->request ) && '' !== $wp->request ? trailingslashit( $wp->request ) : '/' );
	}
}
