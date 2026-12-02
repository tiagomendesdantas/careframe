<?php
/**
 * Form builder on the form edit screen.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

use Careframe\Directory\Post_Types;

defined( 'ABSPATH' ) || exit;

class Editor {

	public static function init(): void {
		add_action( 'add_meta_boxes_' . Post_Types::FORM, array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . Post_Types::FORM, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . Post_Types::FORM . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Post_Types::FORM . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	public static function boxes(): void {
		add_meta_box( 'fd-form-builder', __( 'Form', 'careframe' ), array( __CLASS__, 'builder' ), Post_Types::FORM, 'normal', 'high' );
		add_meta_box( 'fd-form-embed', __( 'Use this form', 'careframe' ), array( __CLASS__, 'embed' ), Post_Types::FORM, 'side', 'default' );
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || Post_Types::FORM !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'careframe-form-editor', CAREFRAME_URL . 'assets/js/admin-form-editor.js', array(), CAREFRAME_VERSION, true );
		wp_localize_script(
			'careframe-form-editor',
			'CareframeEditor',
			array(
				'defaults' => Schema::default_settings(),
				'statuses' => array_values( Schema::default_statuses() ),
				'i18n'     => array(
					'types'           => array(
						'text'       => __( 'Short text', 'careframe' ),
						'email'      => __( 'Email', 'careframe' ),
						'tel'        => __( 'Phone', 'careframe' ),
						'textarea'   => __( 'Long text', 'careframe' ),
						'select'     => __( 'Dropdown', 'careframe' ),
						'radio'      => __( 'Single choice', 'careframe' ),
						'checkboxes' => __( 'Multiple choice', 'careframe' ),
						'checkbox'   => __( 'Tick box', 'careframe' ),
						'date'       => __( 'Date', 'careframe' ),
						'number'     => __( 'Number', 'careframe' ),
						'file'       => __( 'File upload', 'careframe' ),
						'heading'    => __( 'Section heading', 'careframe' ),
						'note'       => __( 'Note', 'careframe' ),
						'step'       => __( 'New step', 'careframe' ),
					),
					'addField'        => __( 'Add a field', 'careframe' ),
					'addLayout'       => __( 'Add structure', 'careframe' ),
					'empty'           => __( 'This form has no fields yet. Add one below.', 'careframe' ),
					'edit'            => __( 'Edit', 'careframe' ),
					'done'            => __( 'Done', 'careframe' ),
					'remove'          => __( 'Remove', 'careframe' ),
					'confirmRemove'   => __( 'Remove this field?', 'careframe' ),
					'moveUp'          => __( 'Move up', 'careframe' ),
					'moveDown'        => __( 'Move down', 'careframe' ),
					'untitled'        => __( '(no label)', 'careframe' ),
					'label'           => __( 'Label', 'careframe' ),
					'stepTitle'       => __( 'Step title', 'careframe' ),
					'help'            => __( 'Help text', 'careframe' ),
					'noteText'        => __( 'Text', 'careframe' ),
					'required'        => __( 'Required', 'careframe' ),
					'sensitive'       => __( 'Sensitive: store encrypted', 'careframe' ),
					'sensitiveHelp'   => __( 'Encrypted answers are readable only in the inbox. They do not appear in list summaries and are left out of exports unless requested.', 'careframe' ),
					'encrypted'       => __( 'Encrypted', 'careframe' ),
					'half'            => __( 'Half width', 'careframe' ),
					'options'         => __( 'Choices, one per line', 'careframe' ),
					'role'            => __( 'This field is the person\'s', 'careframe' ),
					'roleNone'        => __( 'nothing special', 'careframe' ),
					'roleName'        => __( 'name', 'careframe' ),
					'roleEmail'       => __( 'email (used for the acknowledgement and privacy requests)', 'careframe' ),
					'rolePhone'       => __( 'phone', 'careframe' ),
					'showIf'          => __( 'Show only when', 'careframe' ),
					'always'          => __( 'always shown', 'careframe' ),
					'is'              => __( 'is', 'careframe' ),
					'isNot'           => __( 'is not', 'careframe' ),
					'any'             => __( 'has any answer', 'careframe' ),
					'value'           => __( 'Value', 'careframe' ),
					'crm'             => __( 'Send to CRM', 'careframe' ),
					'crmWarning'      => __( 'This field is marked sensitive. Ticking this sends the answer to your CRM.', 'careframe' ),
					'hubspot'         => __( 'HubSpot property (optional)', 'careframe' ),
					'key'             => __( 'Field key', 'careframe' ),
					'settings'        => __( 'Form settings', 'careframe' ),
					'submitLabel'     => __( 'Button label', 'careframe' ),
					'successTitle'    => __( 'Confirmation title', 'careframe' ),
					'successMessage'  => __( 'Confirmation message', 'careframe' ),
					'notify'          => __( 'Notify these addresses (leave empty for the site default)', 'careframe' ),
					'confirmation'    => __( 'Email an acknowledgement to the person (needs a field marked as their email)', 'careframe' ),
					'consent'         => __( 'Consent statement (shown as a required tick box; leave empty for none)', 'careframe' ),
					'retention'       => __( 'Delete submissions after this many days (0 uses the site setting)', 'careframe' ),
					'statuses'        => __( 'Tracking statuses, one per line (the first is given to new submissions)', 'careframe' ),
					'crmEnable'       => __( 'Send fields ticked "Send to CRM" to the connected CRM', 'careframe' ),
				),
			)
		);
	}

	public static function builder( \WP_Post $post ): void {
		$schema = Forms::schema( $post->ID );
		wp_nonce_field( 'fd_save_form', 'fd_form_nonce' );
		?>
		<div id="fd-form-editor" class="fd-editor"></div>
		<noscript><p><?php esc_html_e( 'The form builder needs JavaScript. The form definition is shown below as JSON.', 'careframe' ); ?></p></noscript>
		<textarea id="fd_schema_json" name="fd_schema_json" class="large-text code fd-editor__json" rows="12"><?php echo esc_textarea( (string) wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></textarea>
		<?php
	}

	public static function embed( \WP_Post $post ): void {
		if ( 'publish' !== $post->post_status ) {
			echo '<p>' . esc_html__( 'Publish the form to get its shortcode.', 'careframe' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'In Elementor, add the "Secure Form" widget and choose this form. Anywhere else, paste:', 'careframe' ) . '</p>';
		echo '<p><input type="text" class="widefat code" readonly value="' . esc_attr( '[careframe_form key="' . $post->post_name . '"]' ) . '" onfocus="this.select()" aria-label="' . esc_attr__( 'Shortcode', 'careframe' ) . '"></p>';
	}

	public static function save( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['fd_form_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['fd_form_nonce'] ) ), 'fd_save_form' ) ) {
			return;
		}
		if ( ! current_user_can( 'fd_manage_settings' ) || ! isset( $_POST['fd_schema_json'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every value is sanitised by Schema::normalise().
		$decoded = json_decode( wp_unslash( $_POST['fd_schema_json'] ), true );
		if ( is_array( $decoded ) ) {
			Forms::save_schema( $post_id, $decoded );
		}
	}

	public static function columns( array $columns ): array {
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['fd_fields']    = __( 'Fields', 'careframe' );
		$columns['fd_shortcode'] = __( 'Shortcode', 'careframe' );
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}

	public static function column( string $column, int $post_id ): void {
		if ( 'fd_shortcode' === $column ) {
			echo '<code>[careframe_form key="' . esc_html( get_post_field( 'post_name', $post_id ) ) . '"]</code>';
		}
		if ( 'fd_fields' === $column ) {
			$schema    = Forms::schema( $post_id );
			$inputs    = 0;
			$encrypted = 0;
			foreach ( $schema['fields'] as $field ) {
				if ( in_array( $field['type'], Schema::INPUT_TYPES, true ) ) {
					++$inputs;
					$encrypted += empty( $field['sensitive'] ) ? 0 : 1;
				}
			}
			/* translators: 1: number of fields, 2: number of encrypted fields. */
			echo esc_html( sprintf( __( '%1$d fields, %2$d encrypted', 'careframe' ), $inputs, $encrypted ) );
		}
	}
}
