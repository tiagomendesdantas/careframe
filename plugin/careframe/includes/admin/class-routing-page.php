<?php
/**
 * Care Router configuration: the questions, and where each combination of answers leads.
 *
 * @package Careframe
 */

namespace Careframe\Admin;

use Careframe\Directory\Query;
use Careframe\Directory\Router;

defined( 'ABSPATH' ) || exit;

class Routing_Page {

	const SLUG        = 'careframe-routing';
	const BLANK_STEPS = 1;
	const BLANK_RULES = 2;

	public static function init(): void {
		add_action( 'admin_post_fd_save_routing', array( __CLASS__, 'handle_save' ) );
	}

	private static function filter_select( string $name, string $current ): string {
		$html = '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html__( '— none —', 'careframe' ) . '</option>';
		foreach ( array_keys( Query::FILTERS ) as $filter ) {
			$html .= '<option value="' . esc_attr( $filter ) . '" ' . selected( $current, $filter, false ) . '>' . esc_html( careframe_term( $filter . '_singular' ) ) . '</option>';
		}
		return $html . '</select>';
	}

	public static function render(): void {
		Admin::require_cap( 'fd_manage_settings' );
		$config = Router::config();
		$steps  = array_merge( $config['steps'], array_fill( 0, self::BLANK_STEPS, array() ) );
		$rules  = array_merge( $config['rules'], array_fill( 0, self::BLANK_RULES, array() ) );
		$terms  = array();
		foreach ( Query::FILTERS as $filter => $taxonomy ) {
			$list             = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'name',
				)
			);
			$terms[ $filter ] = is_wp_error( $list ) ? array() : $list;
		}

		Admin::open( __( 'Routing', 'careframe' ), __( 'The Care Router asks a few questions and sends each visitor to the right next step: a scheduling link, a page, or the people who match.', 'careframe' ) );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'fd_save_routing' ); ?>
			<input type="hidden" name="action" value="fd_save_routing">

			<h2><?php esc_html_e( 'Questions', 'careframe' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Asked in this order. The choices offered for each question are the terms in use in your directory. To remove a question, set it to "none".', 'careframe' ); ?></p>
			<table class="widefat striped fd-table fd-routing">
				<thead><tr><th scope="col" style="width:16rem"><?php esc_html_e( 'Ask about', 'careframe' ); ?></th><th scope="col"><?php esc_html_e( 'Question', 'careframe' ); ?></th><th scope="col"><?php esc_html_e( 'Help text (optional)', 'careframe' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $steps as $i => $step ) : ?>
					<tr>
						<td><?php echo self::filter_select( "steps[$i][filter]", (string) ( $step['filter'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td><input type="text" class="large-text" name="steps[<?php echo (int) $i; ?>][question]" value="<?php echo esc_attr( (string) ( $step['question'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Question', 'careframe' ); ?>"></td>
						<td><input type="text" class="large-text" name="steps[<?php echo (int) $i; ?>][help]" value="<?php echo esc_attr( (string) ( $step['help'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Help text', 'careframe' ); ?>"></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Rules', 'careframe' ); ?></h2>
			<p class="description"><?php esc_html_e( 'A rule applies when the visitor\'s answer is one of the ticked choices for every question the rule uses. Leave a question with nothing ticked to ignore it. When several rules apply, the most specific one wins. To delete a rule, clear its name.', 'careframe' ); ?></p>
			<?php foreach ( $rules as $i => $rule ) : ?>
				<?php
				$then = isset( $rule['then'] ) && is_array( $rule['then'] ) ? $rule['then'] : array();
				$when = isset( $rule['when'] ) && is_array( $rule['when'] ) ? $rule['when'] : array();
				$new  = ! $rule;
				?>
				<fieldset class="fd-panel fd-rule">
					<legend><?php echo $new ? esc_html__( 'New rule', 'careframe' ) : esc_html( (string) ( $rule['label'] ?? '' ) ); ?></legend>
					<p>
						<label><strong><?php esc_html_e( 'Rule name', 'careframe' ); ?></strong><br>
						<input type="text" class="regular-text" name="rules[<?php echo (int) $i; ?>][label]" value="<?php echo esc_attr( (string) ( $rule['label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'For example: Maryland, in-network plans', 'careframe' ); ?>"></label>
					</p>
					<div class="fd-rule__when">
						<?php foreach ( $terms as $filter => $list ) : ?>
							<?php
							if ( ! $list ) {
								continue;
							}
							?>
							<fieldset>
								<legend><?php echo esc_html( careframe_term( $filter . '_singular' ) ); ?></legend>
								<div class="fd-rule__terms">
								<?php foreach ( $list as $term ) : ?>
									<label><input type="checkbox" name="rules[<?php echo (int) $i; ?>][when][<?php echo esc_attr( $filter ); ?>][]" value="<?php echo esc_attr( $term->slug ); ?>" <?php checked( in_array( $term->slug, (array) ( $when[ $filter ] ?? array() ), true ) ); ?>> <?php echo esc_html( $term->name ); ?></label>
								<?php endforeach; ?>
								</div>
							</fieldset>
						<?php endforeach; ?>
					</div>
					<table class="form-table" role="presentation"><tbody>
						<tr><th scope="row"><label for="fd-rule-type-<?php echo (int) $i; ?>"><?php esc_html_e( 'Then', 'careframe' ); ?></label></th><td>
							<select id="fd-rule-type-<?php echo (int) $i; ?>" name="rules[<?php echo (int) $i; ?>][then][type]">
								<option value="providers" <?php selected( $then['type'] ?? 'providers', 'providers' ); ?>><?php esc_html_e( 'Show the people who match', 'careframe' ); ?></option>
								<option value="url" <?php selected( $then['type'] ?? '', 'url' ); ?>><?php esc_html_e( 'Send to a link (scheduling page, form, any URL)', 'careframe' ); ?></option>
								<option value="message" <?php selected( $then['type'] ?? '', 'message' ); ?>><?php esc_html_e( 'Show a message only', 'careframe' ); ?></option>
							</select>
						</td></tr>
						<tr><th scope="row"><label for="fd-rule-msg-<?php echo (int) $i; ?>"><?php esc_html_e( 'Message', 'careframe' ); ?></label></th><td><textarea id="fd-rule-msg-<?php echo (int) $i; ?>" class="large-text" rows="2" name="rules[<?php echo (int) $i; ?>][then][message]"><?php echo esc_textarea( (string) ( $then['message'] ?? '' ) ); ?></textarea></td></tr>
						<tr><th scope="row"><label for="fd-rule-url-<?php echo (int) $i; ?>"><?php esc_html_e( 'Link', 'careframe' ); ?></label></th><td><input type="url" id="fd-rule-url-<?php echo (int) $i; ?>" class="large-text" name="rules[<?php echo (int) $i; ?>][then][url]" value="<?php echo esc_attr( (string) ( $then['url'] ?? '' ) ); ?>" placeholder="https://"></td></tr>
						<tr><th scope="row"><label for="fd-rule-btn-<?php echo (int) $i; ?>"><?php esc_html_e( 'Button label', 'careframe' ); ?></label></th><td><input type="text" id="fd-rule-btn-<?php echo (int) $i; ?>" class="regular-text" name="rules[<?php echo (int) $i; ?>][then][button]" value="<?php echo esc_attr( (string) ( $then['button'] ?? '' ) ); ?>"></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Also', 'careframe' ); ?></th><td><label><input type="checkbox" name="rules[<?php echo (int) $i; ?>][then][providers]" value="1" <?php checked( ! empty( $then['providers'] ) ); ?>> <?php esc_html_e( 'List the people who match below the button', 'careframe' ); ?></label></td></tr>
					</tbody></table>
				</fieldset>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'When nothing matches', 'careframe' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<tr><th scope="row"><label for="fd-fallback-msg"><?php esc_html_e( 'Message', 'careframe' ); ?></label></th><td><textarea id="fd-fallback-msg" class="large-text" rows="2" name="fallback[message]"><?php echo esc_textarea( (string) ( $config['fallback']['message'] ?? '' ) ); ?></textarea></td></tr>
				<tr><th scope="row"><label for="fd-fallback-url"><?php esc_html_e( 'Link', 'careframe' ); ?></label></th><td><input type="url" id="fd-fallback-url" class="large-text" name="fallback[url]" value="<?php echo esc_attr( (string) ( $config['fallback']['url'] ?? '' ) ); ?>"></td></tr>
				<tr><th scope="row"><label for="fd-fallback-btn"><?php esc_html_e( 'Button label', 'careframe' ); ?></label></th><td><input type="text" id="fd-fallback-btn" class="regular-text" name="fallback[button]" value="<?php echo esc_attr( (string) ( $config['fallback']['button'] ?? '' ) ); ?>"></td></tr>
			</tbody></table>

			<?php submit_button(); ?>
		</form>
		<?php
		Admin::close();
	}

	/**
	 * Clean router configuration from a raw array (the admin form or a preset).
	 */
	public static function sanitise( array $raw ): array {
		$steps = array();
		foreach ( (array) ( $raw['steps'] ?? array() ) as $step ) {
			$filter = isset( $step['filter'] ) ? sanitize_key( $step['filter'] ) : '';
			if ( ! isset( Query::FILTERS[ $filter ] ) ) {
				continue;
			}
			$steps[] = array(
				'filter'   => $filter,
				'question' => sanitize_text_field( (string) ( $step['question'] ?? '' ) ),
				'help'     => sanitize_text_field( (string) ( $step['help'] ?? '' ) ),
			);
		}

		$rules = array();
		foreach ( (array) ( $raw['rules'] ?? array() ) as $rule ) {
			$label = sanitize_text_field( (string) ( $rule['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$when = array();
			foreach ( array_keys( Query::FILTERS ) as $filter ) {
				$slugs = array_values( array_filter( array_map( 'sanitize_title', (array) ( $rule['when'][ $filter ] ?? array() ) ) ) );
				if ( $slugs ) {
					$when[ $filter ] = $slugs;
				}
			}
			$type    = isset( $rule['then']['type'] ) && in_array( $rule['then']['type'], array( 'providers', 'url', 'message' ), true ) ? $rule['then']['type'] : 'providers';
			$rules[] = array(
				'label' => $label,
				'when'  => $when,
				'then'  => array(
					'type'      => $type,
					'message'   => sanitize_textarea_field( (string) ( $rule['then']['message'] ?? '' ) ),
					'url'       => esc_url_raw( (string) ( $rule['then']['url'] ?? '' ) ),
					'button'    => sanitize_text_field( (string) ( $rule['then']['button'] ?? '' ) ),
					'providers' => ! empty( $rule['then']['providers'] ),
				),
			);
		}

		return array(
			'steps'    => $steps,
			'rules'    => $rules,
			'fallback' => array(
				'message' => sanitize_textarea_field( (string) ( $raw['fallback']['message'] ?? '' ) ),
				'url'     => esc_url_raw( (string) ( $raw['fallback']['url'] ?? '' ) ),
				'button'  => sanitize_text_field( (string) ( $raw['fallback']['button'] ?? '' ) ),
			),
		);
	}

	public static function handle_save(): void {
		Admin::require_cap( 'fd_manage_settings' );
		check_admin_referer( 'fd_save_routing' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in sanitise().
		$raw = array(
			'steps'    => isset( $_POST['steps'] ) ? (array) wp_unslash( $_POST['steps'] ) : array(),
			'rules'    => isset( $_POST['rules'] ) ? (array) wp_unslash( $_POST['rules'] ) : array(),
			'fallback' => isset( $_POST['fallback'] ) ? (array) wp_unslash( $_POST['fallback'] ) : array(),
		);
		// phpcs:enable
		update_option( Router::OPTION, self::sanitise( $raw ), false );
		Admin::set_flash( __( 'Routing saved.', 'careframe' ) );
		Admin::redirect( self::SLUG );
	}
}
