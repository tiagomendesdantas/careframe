<?php
/**
 * Form schema: normalisation, conditional logic and server-side validation.
 *
 * Pure logic: the only WordPress functions used are sanitisers and __(), so it runs under unit tests.
 *
 * @package Careframe
 */

namespace Careframe\Forms;

defined( 'ABSPATH' ) || exit;

class Schema {

	const INPUT_TYPES  = array( 'text', 'email', 'tel', 'textarea', 'select', 'radio', 'checkbox', 'checkboxes', 'date', 'number', 'file' );
	const LAYOUT_TYPES = array( 'heading', 'note', 'step' );
	const CHOICE_TYPES = array( 'select', 'radio', 'checkboxes' );
	const ROLES        = array( '', 'name', 'email', 'phone' );
	const OPERATORS    = array( 'is', 'is_not', 'any' );

	const MAX_TEXT     = 300;
	const MAX_TEXTAREA = 6000;
	const MAX_FIELDS   = 120;

	public static function default_statuses(): array {
		return array(
			'new'       => __( 'New', 'careframe' ),
			'in-review' => __( 'Under review', 'careframe' ),
			'need-info' => __( 'More information needed', 'careframe' ),
			'contacted' => __( 'Contacted', 'careframe' ),
			'accepted'  => __( 'Accepted', 'careframe' ),
			'closed'    => __( 'Closed', 'careframe' ),
		);
	}

	public static function default_settings(): array {
		return array(
			'submit_label'    => __( 'Send', 'careframe' ),
			'success_title'   => __( 'Thank you', 'careframe' ),
			'success_message' => __( 'We received your message and will be in touch.', 'careframe' ),
			'notify_emails'   => '',
			'confirmation'    => false,
			'consent_text'    => '',
			'retention_days'  => 0,
			'statuses'        => array(),
			'crm'             => false,
		);
	}

	/**
	 * Clean a schema coming from the editor or a preset. Unknown types and malformed fields are
	 * dropped; keys are made unique; conditions pointing at missing or later fields are removed.
	 */
	public static function normalise( $raw ): array {
		$raw      = is_array( $raw ) ? $raw : array();
		$fields   = array();
		$seen     = array();
		$settings = self::default_settings();

		foreach ( array_slice( isset( $raw['fields'] ) && is_array( $raw['fields'] ) ? $raw['fields'] : array(), 0, self::MAX_FIELDS ) as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = isset( $field['type'] ) ? (string) $field['type'] : '';
			if ( ! in_array( $type, self::INPUT_TYPES, true ) && ! in_array( $type, self::LAYOUT_TYPES, true ) ) {
				continue;
			}
			$label = isset( $field['label'] ) ? sanitize_text_field( (string) $field['label'] ) : '';
			$key   = isset( $field['key'] ) ? self::key( (string) $field['key'] ) : '';
			if ( '' === $key ) {
				$key = self::key( $label );
			}
			if ( '' === $key ) {
				$key = $type;
			}
			$base = $key;
			$n    = 2;
			while ( isset( $seen[ $key ] ) ) {
				$key = $base . '_' . $n++;
			}
			$seen[ $key ] = true;

			$clean = array(
				'key'   => $key,
				'type'  => $type,
				'label' => $label,
				'help'  => isset( $field['help'] ) ? sanitize_textarea_field( (string) $field['help'] ) : '',
			);

			if ( in_array( $type, self::INPUT_TYPES, true ) ) {
				$clean['required']  = ! empty( $field['required'] );
				$clean['sensitive'] = ! isset( $field['sensitive'] ) || ! empty( $field['sensitive'] );
				$clean['width']     = isset( $field['width'] ) && 'half' === $field['width'] ? 'half' : 'full';
				$clean['role']      = isset( $field['role'] ) && in_array( $field['role'], self::ROLES, true ) ? $field['role'] : '';
				$clean['crm']       = ! empty( $field['crm'] );
				$clean['hubspot']   = isset( $field['hubspot'] ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $field['hubspot'] ) ) : '';
				$clean['options']   = array();
				if ( in_array( $type, self::CHOICE_TYPES, true ) ) {
					$options = isset( $field['options'] ) ? $field['options'] : array();
					$options = is_array( $options ) ? $options : preg_split( '/\r\n|\r|\n/', (string) $options );
					foreach ( $options as $option ) {
						$option = sanitize_text_field( (string) $option );
						if ( '' !== $option && ! in_array( $option, $clean['options'], true ) ) {
							$clean['options'][] = $option;
						}
					}
				}
			}

			$condition = isset( $field['show_if'] ) && is_array( $field['show_if'] ) ? $field['show_if'] : array();
			$target    = isset( $condition['field'] ) ? self::key( (string) $condition['field'] ) : '';
			if ( '' !== $target && isset( $seen[ $target ] ) && $target !== $key ) {
				$clean['show_if'] = array(
					'field' => $target,
					'op'    => isset( $condition['op'] ) && in_array( $condition['op'], self::OPERATORS, true ) ? $condition['op'] : 'is',
					'value' => isset( $condition['value'] ) ? sanitize_text_field( (string) $condition['value'] ) : '',
				);
			}

			$fields[] = $clean;
		}

		$given = isset( $raw['settings'] ) && is_array( $raw['settings'] ) ? $raw['settings'] : array();
		foreach ( array( 'submit_label', 'success_title' ) as $name ) {
			if ( isset( $given[ $name ] ) && '' !== trim( (string) $given[ $name ] ) ) {
				$settings[ $name ] = sanitize_text_field( (string) $given[ $name ] );
			}
		}
		if ( isset( $given['success_message'] ) && '' !== trim( (string) $given['success_message'] ) ) {
			$settings['success_message'] = sanitize_textarea_field( (string) $given['success_message'] );
		}
		$settings['consent_text']   = isset( $given['consent_text'] ) ? sanitize_textarea_field( (string) $given['consent_text'] ) : '';
		$settings['notify_emails']  = isset( $given['notify_emails'] ) ? sanitize_text_field( (string) $given['notify_emails'] ) : '';
		$settings['confirmation']   = ! empty( $given['confirmation'] );
		$settings['crm']            = ! empty( $given['crm'] );
		$settings['retention_days'] = isset( $given['retention_days'] ) ? max( 0, min( 3650, (int) $given['retention_days'] ) ) : 0;

		$statuses = isset( $given['statuses'] ) ? $given['statuses'] : array();
		$statuses = is_array( $statuses ) ? $statuses : preg_split( '/\r\n|\r|\n/', (string) $statuses );
		foreach ( $statuses as $maybe_key => $label ) {
			$label = sanitize_text_field( (string) $label );
			if ( '' === $label ) {
				continue;
			}
			$status_key = is_string( $maybe_key ) && '' !== self::status_key( $maybe_key ) ? self::status_key( $maybe_key ) : self::status_key( $label );
			if ( '' !== $status_key ) {
				$settings['statuses'][ $status_key ] = $label;
			}
		}

		return array(
			'fields'   => $fields,
			'settings' => $settings,
		);
	}

	public static function key( string $text ): string {
		$key = strtolower( trim( preg_replace( '/[^a-zA-Z0-9]+/', '_', $text ), '_' ) );
		return substr( $key, 0, 48 );
	}

	private static function status_key( string $text ): string {
		return substr( trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $text ) ), '-' ), 0, 32 );
	}

	/**
	 * Status key => label for a form.
	 */
	public static function statuses( array $schema ): array {
		return ! empty( $schema['settings']['statuses'] ) ? $schema['settings']['statuses'] : self::default_statuses();
	}

	/**
	 * Is a field shown, given the answers so far? A field whose controlling field is hidden is hidden too.
	 *
	 * @param array $field   Normalised field.
	 * @param array $values  key => submitted value (string or string[]).
	 * @param array $visible key => bool for the fields already evaluated.
	 */
	public static function is_visible( array $field, array $values, array $visible ): bool {
		if ( empty( $field['show_if'] ) ) {
			return true;
		}
		$target = $field['show_if']['field'];
		if ( empty( $visible[ $target ] ) ) {
			return false;
		}
		$actual = isset( $values[ $target ] ) ? $values[ $target ] : '';
		$wanted = (string) $field['show_if']['value'];

		switch ( $field['show_if']['op'] ) {
			case 'any':
				return is_array( $actual ) ? (bool) array_filter( $actual, 'strlen' ) : '' !== trim( (string) $actual );
			case 'is_not':
				// No answer yet is not an answer: keep the field hidden until one is given.
				if ( is_array( $actual ) ? ! array_filter( $actual, 'strlen' ) : '' === trim( (string) $actual ) ) {
					return false;
				}
				return is_array( $actual ) ? ! in_array( $wanted, $actual, true ) : (string) $actual !== $wanted;
			default:
				return is_array( $actual ) ? in_array( $wanted, $actual, true ) : (string) $actual === $wanted;
		}
	}

	/**
	 * Validate a submission against the schema.
	 *
	 * @param array $schema Normalised schema.
	 * @param array $input  key => raw value.
	 * @param array $files  key => list of [ 'name' => , 'size' => , 'error' => ] already normalised per field.
	 * @param array $limits [ 'max_bytes' => int, 'extensions' => string[], 'max_files' => int ].
	 * @return array{values:array,errors:array,visible:array}
	 */
	public static function validate( array $schema, array $input, array $files = array(), array $limits = array() ): array {
		$limits = array_merge(
			array(
				'max_bytes'  => 10 * 1024 * 1024,
				'extensions' => array( 'pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx' ),
				'max_files'  => 5,
			),
			$limits
		);

		$values  = array();
		$errors  = array();
		$visible = array();
		$clean   = array();

		foreach ( $schema['fields'] as $field ) {
			$key  = $field['key'];
			$type = $field['type'];

			$visible[ $key ] = self::is_visible( $field, $clean, $visible );
			if ( ! in_array( $type, self::INPUT_TYPES, true ) || ! $visible[ $key ] ) {
				continue;
			}

			$raw      = isset( $input[ $key ] ) ? $input[ $key ] : '';
			$required = ! empty( $field['required'] );
			$value    = '';

			switch ( $type ) {
				case 'checkboxes':
					$value = array();
					foreach ( (array) $raw as $item ) {
						$item = sanitize_text_field( (string) $item );
						if ( in_array( $item, $field['options'], true ) && ! in_array( $item, $value, true ) ) {
							$value[] = $item;
						}
					}
					if ( $required && ! $value ) {
						$errors[ $key ] = __( 'Choose at least one option.', 'careframe' );
					}
					break;

				case 'select':
				case 'radio':
					$value = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
					if ( '' !== $value && ! in_array( $value, $field['options'], true ) ) {
						$value          = '';
						$errors[ $key ] = __( 'Choose one of the listed options.', 'careframe' );
					} elseif ( $required && '' === $value ) {
						$errors[ $key ] = __( 'Choose an option.', 'careframe' );
					}
					break;

				case 'checkbox':
					$value = ! empty( $raw ) && is_scalar( $raw ) ? '1' : '';
					if ( $required && '' === $value ) {
						$errors[ $key ] = __( 'This box must be ticked to continue.', 'careframe' );
					}
					break;

				case 'email':
					$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					if ( '' !== $value && ( strlen( $value ) > 254 || ! is_email( $value ) ) ) {
						$errors[ $key ] = __( 'Enter a valid email address.', 'careframe' );
						$value          = '';
					} elseif ( $required && '' === $value ) {
						$errors[ $key ] = __( 'Enter an email address.', 'careframe' );
					}
					break;

				case 'tel':
					$value = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
					if ( '' !== $value && ( ! preg_match( '/^[0-9+().\-\s]{6,30}$/', $value ) || strlen( preg_replace( '/\D/', '', $value ) ) < 6 ) ) {
						$errors[ $key ] = __( 'Enter a valid phone number.', 'careframe' );
						$value          = '';
					} elseif ( $required && '' === $value ) {
						$errors[ $key ] = __( 'Enter a phone number.', 'careframe' );
					}
					break;

				case 'date':
					$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					if ( '' !== $value ) {
						$parts = explode( '-', $value );
						if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
							$errors[ $key ] = __( 'Enter a valid date.', 'careframe' );
							$value          = '';
						}
					} elseif ( $required ) {
						$errors[ $key ] = __( 'Enter a date.', 'careframe' );
					}
					break;

				case 'number':
					$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					if ( '' !== $value && ! is_numeric( $value ) ) {
						$errors[ $key ] = __( 'Enter a number.', 'careframe' );
						$value          = '';
					} elseif ( $required && '' === $value ) {
						$errors[ $key ] = __( 'Enter a number.', 'careframe' );
					}
					break;

				case 'file':
					$value = array();
					$list  = isset( $files[ $key ] ) && is_array( $files[ $key ] ) ? $files[ $key ] : array();
					foreach ( $list as $index => $file ) {
						$error = isset( $file['error'] ) ? (int) $file['error'] : 0;
						if ( 4 === $error ) { // UPLOAD_ERR_NO_FILE.
							continue;
						}
						$name = isset( $file['name'] ) ? (string) $file['name'] : '';
						$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
						if ( 0 !== $error ) {
							$errors[ $key ] = __( 'A file could not be uploaded. Try again.', 'careframe' );
						} elseif ( ! in_array( $ext, $limits['extensions'], true ) ) {
							/* translators: %s: list of file extensions. */
							$errors[ $key ] = sprintf( __( 'That file type is not accepted. Allowed: %s.', 'careframe' ), implode( ', ', $limits['extensions'] ) );
						} elseif ( (int) ( $file['size'] ?? 0 ) > $limits['max_bytes'] ) {
							/* translators: %d: megabytes. */
							$errors[ $key ] = sprintf( __( 'Each file must be %d MB or smaller.', 'careframe' ), (int) floor( $limits['max_bytes'] / 1048576 ) );
						} else {
							$value[] = $index;
						}
					}
					if ( count( $value ) > $limits['max_files'] ) {
						/* translators: %d: number of files. */
						$errors[ $key ] = sprintf( __( 'Attach at most %d files.', 'careframe' ), $limits['max_files'] );
					}
					if ( $required && ! $value && ! isset( $errors[ $key ] ) ) {
						$errors[ $key ] = __( 'Attach a file.', 'careframe' );
					}
					break;

				case 'textarea':
					$value = is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
					if ( self::length( $value ) > self::MAX_TEXTAREA ) {
						/* translators: %d: number of characters. */
						$errors[ $key ] = sprintf( __( 'Keep this under %d characters.', 'careframe' ), self::MAX_TEXTAREA );
					} elseif ( $required && '' === $value ) {
						$errors[ $key ] = __( 'This field is required.', 'careframe' );
					}
					break;

				default:
					$value = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
					if ( self::length( $value ) > self::MAX_TEXT ) {
						/* translators: %d: number of characters. */
						$errors[ $key ] = sprintf( __( 'Keep this under %d characters.', 'careframe' ), self::MAX_TEXT );
					} elseif ( $required && '' === $value ) {
						$errors[ $key ] = __( 'This field is required.', 'careframe' );
					}
			}

			$clean[ $key ] = $value;
			if ( 'file' !== $type ) {
				$values[ $key ] = $value;
			} else {
				$values[ $key ] = $value; // Indexes of the accepted files for this field.
			}
		}

		return array(
			'values'  => $values,
			'errors'  => $errors,
			'visible' => $visible,
		);
	}

	private static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	/**
	 * Turn validated values into stored entries, separated by sensitivity.
	 * Each entry keeps the label it was answered under, so later edits to the form do not orphan it.
	 *
	 * @return array{public:array,sealed:array}
	 */
	public static function entries( array $schema, array $values ): array {
		$public = array();
		$sealed = array();
		foreach ( $schema['fields'] as $field ) {
			$key = $field['key'];
			if ( ! in_array( $field['type'], self::INPUT_TYPES, true ) || 'file' === $field['type'] || ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$value = $values[ $key ];
			if ( 'checkbox' === $field['type'] ) {
				$value = '1' === $value ? __( 'Yes', 'careframe' ) : '';
			}
			if ( '' === $value || array() === $value ) {
				continue;
			}
			$entry = array(
				'label' => $field['label'],
				'value' => $value,
			);
			if ( ! empty( $field['sensitive'] ) ) {
				$sealed[ $key ] = $entry;
			} else {
				$public[ $key ] = $entry;
			}
		}
		return array(
			'public' => $public,
			'sealed' => $sealed,
		);
	}

	/**
	 * The value of the first visible field carrying a role (name, email, phone).
	 */
	public static function role_value( array $schema, array $values, string $role ): string {
		foreach ( $schema['fields'] as $field ) {
			if ( isset( $field['role'] ) && $field['role'] === $role && isset( $values[ $field['key'] ] ) && is_string( $values[ $field['key'] ] ) && '' !== $values[ $field['key'] ] ) {
				return $values[ $field['key'] ];
			}
		}
		return '';
	}

	/**
	 * What may leave the site for a CRM: only fields the form owner ticked "send to CRM".
	 *
	 * @return array{contact:array,fields:array,hubspot:array}
	 */
	public static function crm_payload( array $schema, array $values ): array {
		$contact = array(
			'email' => '',
			'name'  => '',
			'phone' => '',
		);
		$fields  = array();
		$hubspot = array();
		foreach ( $schema['fields'] as $field ) {
			$key = $field['key'];
			if ( empty( $field['crm'] ) || ! isset( $values[ $key ] ) || 'file' === $field['type'] ) {
				continue;
			}
			$value = is_array( $values[ $key ] ) ? implode( ', ', $values[ $key ] ) : (string) $values[ $key ];
			if ( '' === $value ) {
				continue;
			}
			if ( ! empty( $field['role'] ) && '' === $contact[ $field['role'] ] ) {
				$contact[ $field['role'] ] = $value;
			} else {
				$fields[ $key ] = $value;
			}
			if ( ! empty( $field['hubspot'] ) ) {
				$hubspot[ $field['hubspot'] ] = $value;
			}
		}
		return array(
			'contact' => $contact,
			'fields'  => $fields,
			'hubspot' => $hubspot,
		);
	}

	public static function has_sensitive( array $schema ): bool {
		foreach ( $schema['fields'] as $field ) {
			if ( ! empty( $field['sensitive'] ) ) {
				return true;
			}
		}
		return false;
	}

	public static function has_files( array $schema ): bool {
		foreach ( $schema['fields'] as $field ) {
			if ( 'file' === $field['type'] ) {
				return true;
			}
		}
		return false;
	}
}
