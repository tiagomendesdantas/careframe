<?php
/**
 * Form output.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

use Careframe\Assets;
use Careframe\Settings;

defined( 'ABSPATH' ) || exit;

class Renderer {

	/** @var int */
	private static $instance = 0;

	/**
	 * @param array $atts id | key, heading, prefill (field key or role => value).
	 */
	public static function render( array $atts = array() ): string {
		$form = Forms::find( $atts['id'] ?? ( $atts['key'] ?? '' ) );
		if ( ! $form ) {
			return current_user_can( 'fd_manage_settings' )
				? '<div class="fd fd-empty">' . esc_html__( 'Form not found. Choose a form in the widget settings, or create one under Careframe → Forms.', 'careframe' ) . '</div>'
				: '';
		}
		$schema = Forms::schema( $form->ID );
		if ( ! $schema['fields'] ) {
			return '';
		}

		Assets::enqueue( 'form' );
		$site_key = (string) Settings::get( 'turnstile_site_key', '' );
		if ( '' !== $site_key && '' !== (string) Settings::get( 'turnstile_secret', '' ) ) {
			wp_enqueue_script( 'careframe-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		} else {
			$site_key = '';
		}

		$uid      = 'fd-form-' . ( ++self::$instance );
		$prefill  = isset( $atts['prefill'] ) && is_array( $atts['prefill'] ) ? $atts['prefill'] : array();
		$heading  = trim( (string) ( $atts['heading'] ?? '' ) );
		$settings = $schema['settings'];
		$steps    = self::steps( $schema['fields'] );
		$phone    = (string) Settings::get( 'phone', '' );

		ob_start();
		?>
		<div class="fd fd-form-wrap" data-fd-form data-form="<?php echo (int) $form->ID; ?>" data-min-seconds="<?php echo (int) Settings::get( 'min_fill_seconds', 3 ); ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="fd-form__heading"><?php echo esc_html( $heading ); ?></h2>
			<?php endif; ?>
			<noscript>
				<div class="fd-notice fd-notice--info"><div><?php
					echo esc_html__( 'This form needs JavaScript to protect it from spam.', 'careframe' );
					if ( '' !== $phone ) {
						/* translators: %s: phone number. */
						echo ' ' . esc_html( sprintf( __( 'You can also call us on %s.', 'careframe' ), $phone ) );
					}
				?></div></div>
			</noscript>
			<form class="fd-form" method="post" action="<?php echo esc_url( rest_url( 'careframe/v1/forms/' . $form->ID . '/submit' ) ); ?>" enctype="multipart/form-data" novalidate aria-labelledby="<?php echo esc_attr( $uid ); ?>-title">
				<p class="fd-visually-hidden" id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( '' !== $heading ? $heading : get_the_title( $form ) ); ?></p>
				<div class="fd-form__errors fd-notice fd-notice--urgent" role="alert" tabindex="-1" hidden data-fd-errors></div>
				<?php if ( count( $steps ) > 1 ) : ?>
					<ol class="fd-progress" aria-hidden="true" data-fd-progress>
						<?php foreach ( $steps as $step ) : ?>
							<li></li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
				<?php foreach ( $steps as $index => $step ) : ?>
					<div class="fd-form__step" data-fd-step>
						<?php if ( count( $steps ) > 1 ) : ?>
							<p class="fd-form__count"><?php /* translators: 1: current step number, 2: total steps. */ echo esc_html( sprintf( __( 'Step %1$s of %2$s', 'careframe' ), $index + 1, count( $steps ) ) ); ?></p>
							<?php if ( '' !== $step['title'] ) : ?>
								<h3 class="fd-form__step-title" tabindex="-1"><?php echo esc_html( $step['title'] ); ?></h3>
							<?php endif; ?>
						<?php endif; ?>
						<div class="fd-form__grid">
							<?php
							foreach ( $step['fields'] as $field ) {
								echo self::field( $field, $uid, $prefill ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in field().
							}
							?>
						</div>
					</div>
				<?php endforeach; ?>

				<div class="fd-form__last" data-fd-last>
					<?php if ( '' !== $settings['consent_text'] ) : ?>
						<div class="fd-field" data-fd-field="fd_consent">
							<label class="fd-check">
								<input type="checkbox" name="fd_consent" value="1" required aria-describedby="<?php echo esc_attr( $uid ); ?>-consent-error">
								<span><?php echo esc_html( $settings['consent_text'] ); ?><span class="fd-required" aria-hidden="true">*</span></span>
							</label>
							<span class="fd-error" id="<?php echo esc_attr( $uid ); ?>-consent-error" hidden></span>
						</div>
					<?php endif; ?>
					<?php if ( '' !== $site_key ) : ?>
						<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( $site_key ); ?>"></div>
					<?php endif; ?>
					<?php if ( Schema::has_sensitive( $schema ) ) : ?>
						<p class="fd-form__secure"><?php echo careframe_icon( 'lock', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php esc_html_e( 'Your answers are encrypted before they are stored, and are never sent by email.', 'careframe' ); ?></span></p>
					<?php endif; ?>
				</div>

				<div class="fd-hp" aria-hidden="true">
					<label><?php esc_html_e( 'Leave this field empty', 'careframe' ); ?> <input type="text" name="fd_website" value="" tabindex="-1" autocomplete="off"></label>
				</div>
				<input type="hidden" name="fd_token" value="">

				<div class="fd-form__nav">
					<button class="fd-btn fd-btn--quiet" type="button" data-fd-back hidden><?php esc_html_e( 'Back', 'careframe' ); ?></button>
					<button class="fd-btn fd-btn--primary" type="submit" data-fd-submit data-label="<?php echo esc_attr( $settings['submit_label'] ); ?>"><?php echo esc_html( $settings['submit_label'] ); ?></button>
				</div>
			</form>
			<div class="fd-form__done fd-notice fd-notice--ok" role="status" tabindex="-1" hidden data-fd-done>
				<?php echo careframe_icon( 'check', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<div><strong data-fd-done-title></strong><span data-fd-done-message></span></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Split fields into steps at each "step" marker.
	 *
	 * @return array<int,array{title:string,fields:array}>
	 */
	private static function steps( array $fields ): array {
		$steps   = array();
		$current = array(
			'title'  => '',
			'fields' => array(),
		);
		foreach ( $fields as $field ) {
			if ( 'step' === $field['type'] ) {
				if ( $current['fields'] ) {
					$steps[] = $current;
				}
				$current = array(
					'title'  => $field['label'],
					'fields' => array(),
				);
				continue;
			}
			$current['fields'][] = $field;
		}
		if ( $current['fields'] ) {
			$steps[] = $current;
		}
		return $steps ? $steps : array( $current );
	}

	private static function field( array $field, string $uid, array $prefill ): string {
		$key   = $field['key'];
		$type  = $field['type'];
		$id    = $uid . '-' . $key;
		$attrs = sprintf( ' data-fd-field="%s"', esc_attr( $key ) );
		if ( ! empty( $field['show_if'] ) ) {
			$attrs .= sprintf( ' data-show-if="%s" hidden', esc_attr( wp_json_encode( $field['show_if'] ) ) );
		}

		if ( 'heading' === $type ) {
			return '<div class="fd-form__section"' . $attrs . '><h3>' . esc_html( $field['label'] ) . '</h3>' . ( '' !== $field['help'] ? '<p class="fd-muted">' . esc_html( $field['help'] ) . '</p>' : '' ) . '</div>';
		}
		if ( 'note' === $type ) {
			return '<div class="fd-form__section fd-notice fd-notice--info"' . $attrs . '><div>' . ( '' !== $field['label'] ? '<strong>' . esc_html( $field['label'] ) . '</strong>' : '' ) . '<span>' . nl2br( esc_html( $field['help'] ) ) . '</span></div></div>';
		}

		$required = ! empty( $field['required'] );
		$name     = 'f[' . $key . ']';
		$value    = '';
		if ( isset( $prefill[ $key ] ) ) {
			$value = (string) $prefill[ $key ];
		} elseif ( ! empty( $field['role'] ) && isset( $prefill[ $field['role'] ] ) ) {
			$value = (string) $prefill[ $field['role'] ];
		}
		$describe = array( $id . '-error' );
		if ( '' !== $field['help'] ) {
			$describe[] = $id . '-hint';
		}
		$common = sprintf(
			' id="%s" name="%s" aria-describedby="%s"%s',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( implode( ' ', $describe ) ),
			$required ? ' required aria-required="true"' : ''
		);
		$star   = $required ? '<span class="fd-required" aria-hidden="true">*</span>' : '';
		$label  = '<label class="fd-label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . $star . '</label>';
		$hint   = '' !== $field['help'] ? '<span class="fd-hint" id="' . esc_attr( $id ) . '-hint">' . esc_html( $field['help'] ) . '</span>' : '';
		$error  = '<span class="fd-error" id="' . esc_attr( $id ) . '-error" hidden></span>';
		$class  = 'fd-field fd-field--' . $type . ( 'half' === $field['width'] ? ' fd-field--half' : '' );

		switch ( $type ) {
			case 'textarea':
				$control = $label . '<textarea class="fd-textarea" rows="4" maxlength="' . Schema::MAX_TEXTAREA . '"' . $common . '>' . esc_textarea( $value ) . '</textarea>';
				break;

			case 'select':
				$control = $label . '<select class="fd-select"' . $common . '><option value="">' . esc_html__( 'Choose…', 'careframe' ) . '</option>';
				foreach ( $field['options'] as $option ) {
					$control .= '<option value="' . esc_attr( $option ) . '"' . selected( $value, $option, false ) . '>' . esc_html( $option ) . '</option>';
				}
				$control .= '</select>';
				break;

			case 'radio':
			case 'checkboxes':
				$input   = 'radio' === $type ? 'radio' : 'checkbox';
				$control = '<fieldset class="fd-choices" aria-describedby="' . esc_attr( implode( ' ', $describe ) ) . '"><legend class="fd-label">' . esc_html( $field['label'] ) . $star . '</legend>';
				foreach ( $field['options'] as $index => $option ) {
					$control .= sprintf(
						'<label class="fd-check"><input type="%s" name="%s" value="%s"%s%s><span>%s</span></label>',
						$input,
						esc_attr( 'radio' === $type ? $name : $name . '[]' ),
						esc_attr( $option ),
						checked( $value, $option, false ),
						( $required && 'radio' === $type ) ? ' required' : '',
						esc_html( $option )
					);
				}
				$control .= '</fieldset>';
				break;

			case 'checkbox':
				$control = '<label class="fd-check"><input type="checkbox" value="1"' . $common . '><span>' . esc_html( $field['label'] ) . $star . '</span></label>';
				break;

			case 'file':
				$limits  = Uploads::limits();
				$accept  = '.' . implode( ',.', $limits['extensions'] );
				$control = $label . '<input class="fd-input fd-input--file" type="file" multiple accept="' . esc_attr( $accept ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[]' ) . '" aria-describedby="' . esc_attr( implode( ' ', array_merge( $describe, array( $id . '-limits' ) ) ) ) . '"' . ( $required ? ' required aria-required="true"' : '' ) . ' data-max-bytes="' . (int) $limits['max_bytes'] . '" data-max-files="' . (int) $limits['max_files'] . '">';
				$control .= '<span class="fd-hint" id="' . esc_attr( $id ) . '-limits">' . esc_html(
					sprintf(
						/* translators: 1: file types, 2: megabytes, 3: number of files. */
						__( '%1$s. Up to %2$d MB each, %3$d files at most. Files are stored encrypted.', 'careframe' ),
						strtoupper( implode( ', ', $limits['extensions'] ) ),
						(int) floor( $limits['max_bytes'] / 1048576 ),
						(int) $limits['max_files']
					)
				) . '</span>';
				break;

			default:
				$input_type   = in_array( $type, array( 'email', 'tel', 'date', 'number' ), true ) ? $type : 'text';
				$autocomplete = array(
					'name'  => 'name',
					'email' => 'email',
					'phone' => 'tel',
				);
				$extra        = ! empty( $field['role'] ) ? ' autocomplete="' . $autocomplete[ $field['role'] ] . '"' : '';
				$extra       .= 'text' === $input_type ? ' maxlength="' . Schema::MAX_TEXT . '"' : '';
				$extra       .= 'number' === $input_type ? ' inputmode="decimal" step="any"' : '';
				$control      = $label . '<input class="fd-input" type="' . $input_type . '" value="' . esc_attr( $value ) . '"' . $common . $extra . '>';
		}

		return '<div class="' . esc_attr( $class ) . '"' . $attrs . '>' . $control . $hint . $error . '</div>';
	}
}
