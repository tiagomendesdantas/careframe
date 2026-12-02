/*
 * Secure form: steps, conditional fields, inline validation, submit without leaving the page.
 */
( function () {
	'use strict';
	var C = window.Careframe;
	if ( ! C ) {
		return;
	}

	function fieldValue( form, key ) {
		var nodes = form.querySelectorAll( '[name="f[' + key + ']"], [name="f[' + key + '][]"]' );
		if ( ! nodes.length ) {
			return '';
		}
		var first = nodes[ 0 ];
		if ( first.type === 'radio' ) {
			var picked = Array.prototype.filter.call( nodes, function ( n ) {
				return n.checked;
			} )[ 0 ];
			return picked ? picked.value : '';
		}
		if ( first.type === 'checkbox' ) {
			var values = Array.prototype.filter
				.call( nodes, function ( n ) {
					return n.checked;
				} )
				.map( function ( n ) {
					return n.value;
				} );
			return nodes.length === 1 && first.name.slice( -2 ) !== '[]' ? ( values[ 0 ] || '' ) : values;
		}
		if ( first.type === 'file' ) {
			return first.files && first.files.length ? 'file' : '';
		}
		return first.value;
	}

	function matches( condition, actual ) {
		var wanted = String( condition.value );
		if ( condition.op === 'any' ) {
			return Array.isArray( actual ) ? actual.length > 0 : String( actual ).trim() !== '';
		}
		var hit = Array.isArray( actual ) ? actual.indexOf( wanted ) !== -1 : String( actual ) === wanted;
		if ( condition.op === 'is_not' ) {
			var answered = Array.isArray( actual ) ? actual.length > 0 : String( actual ).trim() !== '';
			return answered && ! hit;
		}
		return hit;
	}

	C.mount( '[data-fd-form]', function ( root ) {
		var form = root.querySelector( 'form' );
		var steps = Array.prototype.slice.call( root.querySelectorAll( '[data-fd-step]' ) );
		var dots = root.querySelectorAll( '[data-fd-progress] li' );
		var back = root.querySelector( '[data-fd-back]' );
		var submit = root.querySelector( '[data-fd-submit]' );
		var summary = root.querySelector( '[data-fd-errors]' );
		var last = root.querySelector( '[data-fd-last]' );
		var done = root.querySelector( '[data-fd-done]' );
		var formId = root.getAttribute( 'data-form' );
		var current = 0;
		var tokenRequest = null;

		function token() {
			if ( ! tokenRequest ) {
				tokenRequest = C.get( 'forms/' + formId + '/token' ).then( function ( data ) {
					form.elements.fd_token.value = data.token;
					return data.token;
				} );
				tokenRequest.catch( function () {
					tokenRequest = null;
				} );
			}
			return tokenRequest;
		}
		token();

		/* Conditional fields. A field hidden by its condition is disabled so it is never sent. */
		function applyConditions() {
			var visible = {};
			C.each( '[data-fd-field]', form, function ( wrap ) {
				var key = wrap.getAttribute( 'data-fd-field' );
				var raw = wrap.getAttribute( 'data-show-if' );
				var show = true;
				if ( raw ) {
					var condition = JSON.parse( raw );
					show = visible[ condition.field ] !== false && matches( condition, fieldValue( form, condition.field ) );
				}
				visible[ key ] = show;
				if ( raw ) {
					wrap.hidden = ! show;
					C.each( 'input, select, textarea', wrap, function ( control ) {
						control.disabled = ! show;
					} );
				}
			} );
		}

		function setError( wrap, message ) {
			var error = wrap.querySelector( '.fd-error' );
			var controls = wrap.querySelectorAll( 'input, select, textarea' );
			if ( error ) {
				error.textContent = message || '';
				error.hidden = ! message;
			}
			Array.prototype.forEach.call( controls, function ( control ) {
				if ( message ) {
					control.setAttribute( 'aria-invalid', 'true' );
				} else {
					control.removeAttribute( 'aria-invalid' );
				}
			} );
		}

		function checkField( wrap ) {
			if ( wrap.hidden ) {
				setError( wrap, '' );
				return true;
			}
			var controls = wrap.querySelectorAll( 'input, select, textarea' );
			if ( ! controls.length ) {
				return true;
			}
			var first = controls[ 0 ];
			var message = '';
			var required = wrap.querySelector( '[required], [aria-required="true"]' ) || wrap.querySelector( '.fd-required' );

			if ( first.type === 'radio' || ( first.type === 'checkbox' && controls.length > 1 ) ) {
				var any = Array.prototype.some.call( controls, function ( c ) {
					return c.checked;
				} );
				if ( required && ! any ) {
					message = C.t( 'required' );
				}
			} else if ( first.type === 'checkbox' ) {
				if ( required && ! first.checked ) {
					message = C.t( 'required' );
				}
			} else if ( first.type === 'file' ) {
				var max = Number( first.getAttribute( 'data-max-bytes' ) ) || 0;
				var maxFiles = Number( first.getAttribute( 'data-max-files' ) ) || 5;
				var files = first.files || [];
				if ( required && ! files.length ) {
					message = C.t( 'required' );
				} else if ( files.length > maxFiles ) {
					message = first.validationMessage || C.t( 'error' );
				}
				Array.prototype.forEach.call( files, function ( file ) {
					if ( max && file.size > max ) {
						message = file.name + ': ' + Math.round( max / 1048576 ) + ' MB max';
					}
				} );
			} else if ( ! first.checkValidity() ) {
				message = first.validity.valueMissing ? C.t( 'required' ) : first.validationMessage;
			}
			setError( wrap, message );
			return ! message;
		}

		function checkScope( scope ) {
			var firstBad = null;
			C.each( '[data-fd-field]', scope, function ( wrap ) {
				if ( ! checkField( wrap ) && ! firstBad ) {
					firstBad = wrap;
				}
			} );
			if ( firstBad ) {
				var control = firstBad.querySelector( 'input, select, textarea' );
				if ( control ) {
					control.focus();
				}
			}
			return ! firstBad;
		}

		function show( index, focus ) {
			current = index;
			steps.forEach( function ( step, i ) {
				step.hidden = i !== index;
			} );
			Array.prototype.forEach.call( dots, function ( dot, i ) {
				dot.classList.toggle( 'is-done', i < index );
				dot.classList.toggle( 'is-current', i === index );
			} );
			var isLast = index === steps.length - 1;
			if ( last ) {
				last.hidden = ! isLast;
			}
			back.hidden = index === 0;
			submit.textContent = isLast ? submit.getAttribute( 'data-label' ) : C.t( 'next' );
			if ( focus ) {
				var title = steps[ index ].querySelector( '.fd-form__step-title' ) || steps[ index ].querySelector( 'input, select, textarea' );
				if ( title ) {
					title.focus();
				}
				root.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
			}
		}

		function showSummary( message ) {
			summary.textContent = message;
			summary.hidden = ! message;
		}

		function applyServerErrors( errors ) {
			var firstStep = -1;
			Object.keys( errors ).forEach( function ( key ) {
				var wrap = form.querySelector( '[data-fd-field="' + key + '"]' );
				if ( ! wrap ) {
					return;
				}
				setError( wrap, errors[ key ] );
				var step = steps.indexOf( wrap.closest( '[data-fd-step]' ) );
				if ( step !== -1 && ( firstStep === -1 || step < firstStep ) ) {
					firstStep = step;
				}
			} );
			if ( firstStep !== -1 && firstStep !== current ) {
				show( firstStep, false );
			}
			var bad = form.querySelector( '[aria-invalid="true"]' );
			if ( bad ) {
				bad.focus();
			}
		}

		form.addEventListener( 'change', function ( event ) {
			applyConditions();
			var wrap = event.target.closest( '[data-fd-field]' );
			if ( wrap && wrap.querySelector( '[aria-invalid="true"]' ) ) {
				checkField( wrap );
			}
		} );
		form.addEventListener( 'focusout', function ( event ) {
			var wrap = event.target.closest && event.target.closest( '[data-fd-field]' );
			if ( wrap && event.target.value !== undefined && event.target.type !== 'radio' && event.target.type !== 'checkbox' && event.target.value !== '' ) {
				checkField( wrap );
			}
		} );

		back.addEventListener( 'click', function () {
			if ( current > 0 ) {
				showSummary( '' );
				show( current - 1, true );
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			showSummary( '' );
			applyConditions();

			if ( ! checkScope( steps[ current ] ) ) {
				return;
			}
			if ( current < steps.length - 1 ) {
				show( current + 1, true );
				return;
			}
			if ( last && ! checkScope( last ) ) {
				return;
			}

			submit.classList.add( 'is-busy' );
			submit.disabled = true;

			token()
				.then( function () {
					return C.post( 'forms/' + formId + '/submit', new FormData( form ) );
				} )
				.then( function ( data ) {
					form.hidden = true;
					done.querySelector( '[data-fd-done-title]' ).textContent = data.title || '';
					done.querySelector( '[data-fd-done-message]' ).textContent = data.message || '';
					done.hidden = false;
					done.focus();
					root.scrollIntoView( { block: 'center', behavior: 'auto' } );
				} )
				.catch( function ( error ) {
					var details = error.data && error.data.data && error.data.data.errors;
					showSummary( error.message || C.t( 'error' ) );
					if ( details && Object.keys( details ).length ) {
						applyServerErrors( details );
					} else {
						summary.focus();
					}
					if ( error.data && error.data.code === 'fd_token' ) {
						tokenRequest = null;
						token();
					}
				} )
				.then( function () {
					submit.classList.remove( 'is-busy' );
					submit.disabled = false;
				} );
		} );

		applyConditions();
		show( 0, false );
	} );
} )();
