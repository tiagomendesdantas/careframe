/*
 * Form builder. The form is kept as JSON in a textarea; this script edits that JSON through a UI.
 * No framework, no build step.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'fd-form-editor' );
	var store = document.getElementById( 'fd_schema_json' );
	var cfg = window.CareframeEditor;
	if ( ! root || ! store || ! cfg ) {
		return;
	}
	var t = cfg.i18n;
	var INPUTS = [ 'text', 'email', 'tel', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox', 'date', 'number', 'file' ];
	var LAYOUT = [ 'heading', 'note', 'step' ];
	var CHOICES = [ 'select', 'radio', 'checkboxes' ];

	var data;
	try {
		data = JSON.parse( store.value || '{}' );
	} catch ( e ) {
		data = {};
	}
	data.fields = Array.isArray( data.fields ) ? data.fields : [];
	data.settings = Object.assign( {}, cfg.defaults, data.settings || {} );
	var open = -1;

	store.hidden = true;

	function h( tag, attrs, children ) {
		var el = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( name ) {
			var value = attrs[ name ];
			if ( value === false || value === null || value === undefined ) {
				return;
			}
			if ( name === 'class' ) {
				el.className = value;
			} else if ( name === 'text' ) {
				el.textContent = value;
			} else if ( name.indexOf( 'on' ) === 0 ) {
				el.addEventListener( name.slice( 2 ), value );
			} else if ( name === 'checked' || name === 'selected' || name === 'disabled' ) {
				el[ name ] = !! value;
			} else if ( name === 'value' ) {
				el.value = value;
			} else {
				el.setAttribute( name, value === true ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				el.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return el;
	}

	function save() {
		store.value = JSON.stringify( data );
	}

	function slug( text ) {
		return String( text || '' )
			.toLowerCase()
			.replace( /[^a-z0-9]+/g, '_' )
			.replace( /^_+|_+$/g, '' )
			.slice( 0, 48 );
	}

	function uniqueKey( base, skip ) {
		var key = base || 'field';
		var n = 2;
		var taken = function ( k ) {
			return data.fields.some( function ( f, i ) {
				return i !== skip && f.key === k;
			} );
		};
		while ( taken( key ) ) {
			key = ( base || 'field' ) + '_' + n++;
		}
		return key;
	}

	function isInput( field ) {
		return INPUTS.indexOf( field.type ) !== -1;
	}

	function add( type ) {
		var field = { type: type, label: '', help: '', key: '' };
		if ( INPUTS.indexOf( type ) !== -1 ) {
			field.required = false;
			field.sensitive = true;
			field.width = 'full';
			field.role = type === 'email' ? 'email' : type === 'tel' ? 'phone' : '';
			field.crm = false;
			field.hubspot = '';
			field.options = [];
			field.autoKey = true;
		}
		field.key = uniqueKey( type, -1 );
		data.fields.push( field );
		open = data.fields.length - 1;
		render();
		var input = root.querySelector( '.fd-editor__field.is-open input[type="text"]' );
		if ( input ) {
			input.focus();
		}
	}

	function move( index, delta ) {
		var target = index + delta;
		if ( target < 0 || target >= data.fields.length ) {
			return;
		}
		var item = data.fields.splice( index, 1 )[ 0 ];
		data.fields.splice( target, 0, item );
		if ( open === index ) {
			open = target;
		} else if ( open === target ) {
			open = index;
		}
		// A condition may only point at a field above it.
		data.fields.forEach( function ( field, i ) {
			if ( field.show_if && field.show_if.field ) {
				var at = data.fields.findIndex( function ( f ) {
					return f.key === field.show_if.field;
				} );
				if ( at === -1 || at >= i ) {
					delete field.show_if;
				}
			}
		} );
		render();
		var button = root.querySelectorAll( '.fd-editor__field' )[ target ];
		if ( button ) {
			button = button.querySelector( delta < 0 ? '[data-move="up"]' : '[data-move="down"]' );
			if ( button && ! button.disabled ) {
				button.focus();
			}
		}
	}

	function remove( index ) {
		if ( ! window.confirm( t.confirmRemove ) ) {
			return;
		}
		var key = data.fields[ index ].key;
		data.fields.splice( index, 1 );
		data.fields.forEach( function ( field ) {
			if ( field.show_if && field.show_if.field === key ) {
				delete field.show_if;
			}
		} );
		open = -1;
		render();
	}

	function row( label, control, help ) {
		return h( 'div', { class: 'fd-editor__row' }, [ h( 'label', {}, [ h( 'span', { class: 'fd-editor__label', text: label } ), control ] ), help ? h( 'p', { class: 'description', text: help } ) : null ] );
	}

	function check( label, checked, onchange, help ) {
		return h( 'div', { class: 'fd-editor__row fd-editor__row--check' }, [
			h( 'label', {}, [ h( 'input', { type: 'checkbox', checked: checked, onchange: onchange } ), ' ' + label ] ),
			help ? h( 'p', { class: 'description', text: help } ) : null,
		] );
	}

	function fieldBody( field, index ) {
		var rows = [];
		var input = isInput( field );

		rows.push(
			row(
				field.type === 'step' ? t.stepTitle : t.label,
				h( 'input', {
					type: 'text',
					class: 'widefat',
					value: field.label || '',
					oninput: function ( e ) {
						field.label = e.target.value;
						if ( input && field.autoKey ) {
							field.key = uniqueKey( slug( field.label ) || field.type, index );
						}
						save();
						var title = root.querySelectorAll( '.fd-editor__title' )[ index ];
						if ( title ) {
							title.textContent = field.label || t.untitled;
						}
					},
				} )
			)
		);

		if ( field.type !== 'step' ) {
			rows.push(
				row(
					field.type === 'note' ? t.noteText : t.help,
					h( field.type === 'note' ? 'textarea' : 'input', {
						type: field.type === 'note' ? null : 'text',
						rows: field.type === 'note' ? 3 : null,
						class: 'widefat',
						value: field.help || '',
						oninput: function ( e ) {
							field.help = e.target.value;
							save();
						},
					} )
				)
			);
		}

		if ( input ) {
			if ( CHOICES.indexOf( field.type ) !== -1 ) {
				rows.push(
					row(
						t.options,
						h( 'textarea', {
							class: 'widefat',
							rows: 5,
							value: ( field.options || [] ).join( '\n' ),
							oninput: function ( e ) {
								field.options = e.target.value
									.split( /\r?\n/ )
									.map( function ( s ) {
										return s.trim();
									} )
									.filter( Boolean );
								save();
							},
						} )
					)
				);
			}

			rows.push(
				h( 'div', { class: 'fd-editor__checks' }, [
					check( t.required, !! field.required, function ( e ) {
						field.required = e.target.checked;
						save();
						render();
					} ),
					field.type !== 'file'
						? check( t.half, field.width === 'half', function ( e ) {
								field.width = e.target.checked ? 'half' : 'full';
								save();
						  } )
						: null,
				] )
			);

			rows.push(
				check(
					t.sensitive,
					field.sensitive !== false,
					function ( e ) {
						field.sensitive = e.target.checked;
						save();
						render();
					},
					t.sensitiveHelp
				)
			);

			if ( [ 'text', 'email', 'tel' ].indexOf( field.type ) !== -1 ) {
				rows.push(
					row(
						t.role,
						h(
							'select',
							{
								onchange: function ( e ) {
									field.role = e.target.value;
									save();
								},
							},
							[
								[ '', t.roleNone ],
								[ 'name', t.roleName ],
								[ 'email', t.roleEmail ],
								[ 'phone', t.rolePhone ],
							].map( function ( pair ) {
								return h( 'option', { value: pair[ 0 ], text: pair[ 1 ], selected: ( field.role || '' ) === pair[ 0 ] } );
							} )
						)
					)
				);
			}
		}

		/* Conditional display: only fields above this one can control it. */
		var controllers = data.fields.filter( function ( f, i ) {
			return i < index && isInput( f ) && f.type !== 'file';
		} );
		if ( controllers.length && field.type !== 'step' ) {
			var condition = field.show_if || { field: '', op: 'is', value: '' };
			var controller = controllers.filter( function ( f ) {
				return f.key === condition.field;
			} )[ 0 ];
			var valueControl;
			if ( controller && controller.options && controller.options.length ) {
				valueControl = h(
					'select',
					{
						onchange: function ( e ) {
							field.show_if.value = e.target.value;
							save();
						},
					},
					[ h( 'option', { value: '', text: '—' } ) ].concat(
						controller.options.map( function ( option ) {
							return h( 'option', { value: option, text: option, selected: condition.value === option } );
						} )
					)
				);
			} else {
				valueControl = h( 'input', {
					type: 'text',
					value: condition.value || '',
					placeholder: t.value,
					'aria-label': t.value,
					oninput: function ( e ) {
						field.show_if.value = e.target.value;
						save();
					},
				} );
			}
			rows.push(
				h( 'div', { class: 'fd-editor__row fd-editor__condition' }, [
					h( 'span', { class: 'fd-editor__label', text: t.showIf } ),
					h(
						'select',
						{
							'aria-label': t.showIf,
							onchange: function ( e ) {
								if ( e.target.value ) {
									field.show_if = { field: e.target.value, op: condition.op || 'is', value: '' };
								} else {
									delete field.show_if;
								}
								save();
								render();
							},
						},
						[ h( 'option', { value: '', text: t.always } ) ].concat(
							controllers.map( function ( f ) {
								return h( 'option', { value: f.key, text: f.label || f.key, selected: condition.field === f.key } );
							} )
						)
					),
					field.show_if
						? h(
								'select',
								{
									'aria-label': t.is,
									onchange: function ( e ) {
										field.show_if.op = e.target.value;
										save();
										render();
									},
								},
								[
									[ 'is', t.is ],
									[ 'is_not', t.isNot ],
									[ 'any', t.any ],
								].map( function ( pair ) {
									return h( 'option', { value: pair[ 0 ], text: pair[ 1 ], selected: condition.op === pair[ 0 ] } );
								} )
						  )
						: null,
					field.show_if && condition.op !== 'any' ? valueControl : null,
				] )
			);
		}

		if ( input && field.type !== 'file' ) {
			rows.push(
				h( 'details', { class: 'fd-editor__advanced' }, [
					h( 'summary', { text: 'CRM' } ),
					check(
						t.crm,
						!! field.crm,
						function ( e ) {
							field.crm = e.target.checked;
							save();
							render();
						},
						field.crm && field.sensitive !== false ? t.crmWarning : ''
					),
					row(
						t.hubspot,
						h( 'input', {
							type: 'text',
							class: 'regular-text code',
							value: field.hubspot || '',
							placeholder: 'company',
							oninput: function ( e ) {
								field.hubspot = e.target.value;
								save();
							},
						} )
					),
					row(
						t.key,
						h( 'input', {
							type: 'text',
							class: 'regular-text code',
							value: field.key || '',
							oninput: function ( e ) {
								field.autoKey = false;
								field.key = slug( e.target.value );
								save();
							},
						} )
					),
				] )
			);
		}

		return h( 'div', { class: 'fd-editor__body' }, rows );
	}

	function fieldCard( field, index ) {
		var isOpen = open === index;
		var badges = [];
		if ( isInput( field ) ) {
			if ( field.required ) {
				badges.push( h( 'span', { class: 'fd-editor__badge', text: t.required } ) );
			}
			if ( field.sensitive !== false ) {
				badges.push( h( 'span', { class: 'fd-editor__badge is-lock', text: t.encrypted } ) );
			}
			if ( field.crm ) {
				badges.push( h( 'span', { class: 'fd-editor__badge is-crm', text: 'CRM' } ) );
			}
		}
		return h( 'li', { class: 'fd-editor__field is-' + field.type + ( isOpen ? ' is-open' : '' ) + ( LAYOUT.indexOf( field.type ) !== -1 ? ' is-layout' : '' ) }, [
			h( 'div', { class: 'fd-editor__head' }, [
				h( 'span', { class: 'fd-editor__moves' }, [
					h( 'button', {
						type: 'button',
						class: 'button-link',
						'data-move': 'up',
						'aria-label': t.moveUp,
						disabled: index === 0,
						text: '↑',
						onclick: function () {
							move( index, -1 );
						},
					} ),
					h( 'button', {
						type: 'button',
						class: 'button-link',
						'data-move': 'down',
						'aria-label': t.moveDown,
						disabled: index === data.fields.length - 1,
						text: '↓',
						onclick: function () {
							move( index, 1 );
						},
					} ),
				] ),
				h( 'span', { class: 'fd-editor__type', text: t.types[ field.type ] || field.type } ),
				h( 'strong', { class: 'fd-editor__title', text: field.label || t.untitled } ),
				h( 'span', { class: 'fd-editor__badges' }, badges ),
				h( 'button', {
					type: 'button',
					class: 'button button-small',
					'aria-expanded': isOpen ? 'true' : 'false',
					text: isOpen ? t.done : t.edit,
					onclick: function () {
						open = isOpen ? -1 : index;
						render();
					},
				} ),
				h( 'button', {
					type: 'button',
					class: 'button-link button-link-delete',
					text: t.remove,
					onclick: function () {
						remove( index );
					},
				} ),
			] ),
			isOpen ? fieldBody( field, index ) : null,
		] );
	}

	function settingsPanel() {
		var s = data.settings;
		function text( key, label, multiline, type ) {
			return row(
				label,
				h( multiline ? 'textarea' : 'input', {
					type: multiline ? null : type || 'text',
					rows: multiline ? 3 : null,
					class: type === 'number' ? 'small-text' : 'widefat',
					min: type === 'number' ? 0 : null,
					value: s[ key ] === undefined || s[ key ] === null ? '' : s[ key ],
					oninput: function ( e ) {
						s[ key ] = e.target.value;
						save();
					},
				} )
			);
		}
		var statuses = Array.isArray( s.statuses ) ? s.statuses : Object.keys( s.statuses || {} ).map( function ( k ) {
			return s.statuses[ k ];
		} );
		return h( 'div', { class: 'fd-editor__settings' }, [
			h( 'h3', { text: t.settings } ),
			text( 'submit_label', t.submitLabel ),
			text( 'success_title', t.successTitle ),
			text( 'success_message', t.successMessage, true ),
			text( 'consent_text', t.consent, true ),
			text( 'notify_emails', t.notify ),
			check( t.confirmation, !! s.confirmation, function ( e ) {
				s.confirmation = e.target.checked;
				save();
			} ),
			check( t.crmEnable, !! s.crm, function ( e ) {
				s.crm = e.target.checked;
				save();
			} ),
			text( 'retention_days', t.retention, false, 'number' ),
			row(
				t.statuses,
				h( 'textarea', {
					class: 'widefat',
					rows: 6,
					value: ( statuses.length ? statuses : cfg.statuses ).join( '\n' ),
					oninput: function ( e ) {
						s.statuses = e.target.value
							.split( /\r?\n/ )
							.map( function ( line ) {
								return line.trim();
							} )
							.filter( Boolean );
						save();
					},
				} )
			),
		] );
	}

	function toolbar( label, types ) {
		return h( 'div', { class: 'fd-editor__toolbar' }, [ h( 'span', { class: 'fd-editor__label', text: label } ) ].concat(
			types.map( function ( type ) {
				return h( 'button', {
					type: 'button',
					class: 'button',
					text: t.types[ type ],
					onclick: function () {
						add( type );
					},
				} );
			} )
		) );
	}

	function render() {
		save();
		root.textContent = '';
		root.appendChild(
			data.fields.length
				? h( 'ol', { class: 'fd-editor__fields' }, data.fields.map( fieldCard ) )
				: h( 'p', { class: 'fd-editor__empty', text: t.empty } )
		);
		root.appendChild( toolbar( t.addField, INPUTS ) );
		root.appendChild( toolbar( t.addLayout, LAYOUT ) );
		root.appendChild( settingsPanel() );
	}

	render();
} )();
