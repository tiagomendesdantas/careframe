<?php
/**
 * Care Router: a few questions that lead a visitor to the right booking link, form or providers.
 *
 * Configuration lives in the option `fdk_routes`:
 *   steps    => [ [ 'filter' => 'area', 'question' => 'Where do you live?', 'help' => '' ], … ]
 *   rules    => [ [ 'label' => '', 'when' => [ 'area' => [ 'maryland' ] ], 'then' => [ 'type' => 'url', 'url' => '', 'button' => '', 'message' => '', 'providers' => true ] ], … ]
 *   fallback => [ 'message' => '', 'button' => '', 'url' => '' ]
 *
 * @package Careframe
 */

namespace Careframe\Directory;

use Careframe\Assets;

defined( 'ABSPATH' ) || exit;

class Router {

	const OPTION = 'fdk_routes';

	public static function config(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'steps'    => isset( $stored['steps'] ) && is_array( $stored['steps'] ) ? array_values( $stored['steps'] ) : array(),
			'rules'    => isset( $stored['rules'] ) && is_array( $stored['rules'] ) ? array_values( $stored['rules'] ) : array(),
			'fallback' => isset( $stored['fallback'] ) && is_array( $stored['fallback'] ) ? $stored['fallback'] : array(),
		);
	}

	/**
	 * Pick the rule for a set of answers. Pure: no WordPress calls.
	 *
	 * A rule matches when every condition it lists contains the visitor's answer for that question.
	 * A skipped question ("not sure") never satisfies a condition. Among matching rules the one with
	 * the most conditions wins; ties go to the rule listed first.
	 *
	 * @param array $rules   Rules as stored.
	 * @param array $answers filter => slug ('' when skipped).
	 * @return array|null The winning rule.
	 */
	public static function match( array $rules, array $answers ): ?array {
		$best       = null;
		$best_score = -1;
		foreach ( $rules as $rule ) {
			$when  = isset( $rule['when'] ) && is_array( $rule['when'] ) ? $rule['when'] : array();
			$score = 0;
			$ok    = true;
			foreach ( $when as $filter => $allowed ) {
				$allowed = array_values( array_filter( (array) $allowed, 'strlen' ) );
				if ( ! $allowed ) {
					continue;
				}
				$answer = isset( $answers[ $filter ] ) ? (string) $answers[ $filter ] : '';
				if ( '' === $answer || ! in_array( $answer, $allowed, true ) ) {
					$ok = false;
					break;
				}
				++$score;
			}
			if ( $ok && $score > $best_score ) {
				$best       = $rule;
				$best_score = $score;
			}
		}
		return $best;
	}

	/**
	 * Read answers from raw input, keeping only filters the router asks about.
	 */
	public static function answers( array $raw, string $prefix = '' ): array {
		$answers = array();
		foreach ( self::config()['steps'] as $step ) {
			$filter = $step['filter'] ?? '';
			if ( isset( Query::FILTERS[ $filter ] ) ) {
				$answers[ $filter ] = isset( $raw[ $prefix . $filter ] ) ? sanitize_title( wp_unslash( (string) $raw[ $prefix . $filter ] ) ) : '';
			}
		}
		return $answers;
	}

	/**
	 * Result panel for a set of answers.
	 */
	public static function result_html( array $answers ): string {
		$config = self::config();
		$rule   = self::match( $config['rules'], $answers );
		$then   = $rule['then'] ?? array( 'type' => 'providers' );
		$type   = $then['type'] ?? 'providers';

		$filters = Query::normalise( array() );
		foreach ( $answers as $filter => $slug ) {
			if ( '' !== $slug ) {
				$filters[ $filter ] = array( $slug );
			}
		}

		$html = '';
		$show = 'providers' === $type || ! empty( $then['providers'] );
		$list = '';
		if ( $show ) {
			$found = Query::run( $filters, 6 );
			if ( $found['posts'] ) {
				$list  = '<h3 class="fd-router__subhead">' . esc_html(
					sprintf(
						/* translators: 1: number, 2: plural or singular name such as "providers". */
						__( '%1$s %2$s match your answers', 'careframe' ),
						number_format_i18n( $found['total'] ),
						mb_strtolower( 1 === $found['total'] ? careframe_term( 'provider_singular' ) : careframe_term( 'provider_plural' ) )
					)
				) . '</h3>';
				$list .= Renderer::cards(
					$found['posts'],
					array(
						'layout'        => 'list',
						'columns'       => 1,
						'heading_level' => 4,
					)
				);
				if ( $found['total'] > count( $found['posts'] ) ) {
					$args = array();
					foreach ( $answers as $filter => $slug ) {
						if ( '' !== $slug ) {
							$args[ 'fd_' . $filter ] = $slug;
						}
					}
					$list .= '<p><a class="fd-btn fd-btn--quiet" href="' . esc_url( add_query_arg( $args, Renderer::directory_url() ) ) . '">' . esc_html__( 'See all matches', 'careframe' ) . '</a></p>';
				}
			}
		}

		if ( 'providers' === $type && '' === $list ) {
			// Nothing matched: fall back to the owner's message, never a dead end.
			$then = array_merge(
				array(
					'message' => __( 'We could not find a match for those answers. Contact us and we will help you find the right next step.', 'careframe' ),
					'button'  => '',
					'url'     => '',
				),
				array_filter( $config['fallback'], 'strlen' )
			);
			$type = 'message';
		}

		$message = isset( $then['message'] ) ? trim( (string) $then['message'] ) : '';
		$url     = isset( $then['url'] ) ? trim( (string) $then['url'] ) : '';
		$button  = isset( $then['button'] ) ? trim( (string) $then['button'] ) : '';

		$html .= '<div class="fd-router__outcome">';
		if ( '' !== $message ) {
			$html .= '<p class="fd-router__message">' . esc_html( $message ) . '</p>';
		}
		if ( '' !== $url && in_array( $type, array( 'url', 'message' ), true ) ) {
			$external = self::is_external( $url );
			$html    .= sprintf(
				'<p><a class="fd-btn fd-btn--primary" href="%s"%s>%s%s</a></p>',
				esc_url( $url ),
				$external ? ' target="_blank" rel="noopener noreferrer"' : '',
				esc_html( '' !== $button ? $button : __( 'Continue', 'careframe' ) ),
				$external ? careframe_icon( 'external', 16 ) . '<span class="fd-visually-hidden"> ' . esc_html__( '(opens in a new tab)', 'careframe' ) . '</span>' : careframe_icon( 'arrow', 18 )
			);
		}
		$html .= '</div>' . $list;

		return $html;
	}

	private static function is_external( string $url ): bool {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $host && wp_parse_url( home_url(), PHP_URL_HOST ) !== $host;
	}

	/**
	 * The router component.
	 */
	public static function render( array $atts = array() ): string {
		$config = self::config();
		$steps  = array();
		foreach ( $config['steps'] as $step ) {
			$filter = $step['filter'] ?? '';
			if ( ! isset( Query::FILTERS[ $filter ] ) ) {
				continue;
			}
			$terms = Query::terms( $filter );
			if ( ! $terms ) {
				continue;
			}
			$steps[] = array(
				'filter'   => $filter,
				'question' => '' !== trim( (string) ( $step['question'] ?? '' ) ) ? $step['question'] : careframe_term( $filter . '_singular' ),
				'help'     => (string) ( $step['help'] ?? '' ),
				'terms'    => $terms,
			);
		}
		if ( ! $steps ) {
			return current_user_can( 'fd_manage_settings' )
				? '<div class="fd fd-empty">' . esc_html__( 'The router has no questions yet. Add them under Careframe → Routing.', 'careframe' ) . '</div>'
				: '';
		}

		Assets::enqueue( 'directory' );
		Assets::enqueue( 'router' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only.
		$submitted = isset( $_GET['fd_route'] );
		$answers   = self::answers( $_GET, 'fd_r_' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$heading   = trim( (string) ( $atts['heading'] ?? '' ) );
		$total     = count( $steps );

		ob_start();
		?>
		<section class="fd fd-router" data-fd-router>
			<?php if ( '' !== $heading ) : ?>
				<h2 class="fd-router__heading"><?php echo esc_html( $heading ); ?></h2>
			<?php endif; ?>
			<form class="fd-router__form" method="get" action="<?php echo esc_url( Renderer::current_url() ); ?>">
				<input type="hidden" name="fd_route" value="1">
				<ol class="fd-progress" aria-hidden="true" data-fd-progress>
					<?php for ( $i = 0; $i < $total; $i++ ) : ?>
						<li></li>
					<?php endfor; ?>
				</ol>
				<?php foreach ( $steps as $index => $step ) : ?>
					<fieldset class="fd-router__step" data-fd-step>
						<legend>
							<span class="fd-router__count"><?php /* translators: 1: current step number, 2: total steps. */ echo esc_html( sprintf( __( 'Step %1$s of %2$s', 'careframe' ), $index + 1, $total ) ); ?></span>
							<span class="fd-router__question"><?php echo esc_html( $step['question'] ); ?></span>
						</legend>
						<?php if ( '' !== $step['help'] ) : ?>
							<p class="fd-hint"><?php echo esc_html( $step['help'] ); ?></p>
						<?php endif; ?>
						<div class="fd-router__options">
							<?php foreach ( $step['terms'] as $term ) : ?>
								<label class="fd-option">
									<input type="radio" name="fd_r_<?php echo esc_attr( $step['filter'] ); ?>" value="<?php echo esc_attr( $term->slug ); ?>" <?php checked( $answers[ $step['filter'] ] ?? '', $term->slug ); ?>>
									<span><?php echo esc_html( $term->name ); ?></span>
								</label>
							<?php endforeach; ?>
							<label class="fd-option fd-option--skip">
								<input type="radio" name="fd_r_<?php echo esc_attr( $step['filter'] ); ?>" value="" <?php checked( $submitted && '' === ( $answers[ $step['filter'] ] ?? '' ) ); ?>>
								<span><?php esc_html_e( 'Not sure, or not listed', 'careframe' ); ?></span>
							</label>
						</div>
					</fieldset>
				<?php endforeach; ?>
				<div class="fd-router__nav">
					<button class="fd-btn fd-btn--quiet" type="button" data-fd-back hidden><?php esc_html_e( 'Back', 'careframe' ); ?></button>
					<button class="fd-btn fd-btn--primary" type="submit" data-fd-next><?php esc_html_e( 'See my options', 'careframe' ); ?></button>
				</div>
			</form>
			<div class="fd-router__result" data-fd-result tabindex="-1" role="region" aria-live="polite" aria-label="<?php esc_attr_e( 'Your options', 'careframe' ); ?>"><?php echo $submitted ? self::result_html( $answers ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?></div>
		</section>
		<?php
		return (string) ob_get_clean();
	}
}
