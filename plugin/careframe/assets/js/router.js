/*
 * Care Router: one question at a time. Without JavaScript every question shows at once and the
 * form submits as a normal GET request.
 */
( function () {
	'use strict';
	var C = window.Careframe;
	if ( ! C ) {
		return;
	}

	C.mount( '[data-fd-router]', function ( root ) {
		var form = root.querySelector( '.fd-router__form' );
		var steps = Array.prototype.slice.call( root.querySelectorAll( '[data-fd-step]' ) );
		var dots = root.querySelectorAll( '[data-fd-progress] li' );
		var back = root.querySelector( '[data-fd-back]' );
		var next = root.querySelector( '[data-fd-next]' );
		var result = root.querySelector( '[data-fd-result]' );
		var finalLabel = next.textContent;
		var current = 0;

		if ( ! steps.length ) {
			return;
		}
		root.classList.add( 'is-enhanced' );

		function show( index, focus ) {
			current = index;
			steps.forEach( function ( step, i ) {
				step.hidden = i !== index;
			} );
			Array.prototype.forEach.call( dots, function ( dot, i ) {
				dot.classList.toggle( 'is-done', i < index );
				dot.classList.toggle( 'is-current', i === index );
			} );
			back.hidden = index === 0;
			next.textContent = index === steps.length - 1 ? finalLabel : C.t( 'next' );
			if ( focus ) {
				var first = steps[ index ].querySelector( 'input:checked' ) || steps[ index ].querySelector( 'input' );
				if ( first ) {
					first.focus();
				}
			}
		}

		function answers() {
			var out = {};
			new FormData( form ).forEach( function ( value, key ) {
				if ( key.indexOf( 'fd_r_' ) === 0 ) {
					out[ key.slice( 5 ) ] = value;
				}
			} );
			return out;
		}

		back.addEventListener( 'click', function () {
			if ( current > 0 ) {
				show( current - 1, true );
			}
		} );

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			if ( current < steps.length - 1 ) {
				show( current + 1, true );
				return;
			}
			var body = answers();
			body.base = window.location.origin + window.location.pathname;
			next.classList.add( 'is-busy' );
			next.disabled = true;
			C.post( 'route', body )
				.then( function ( data ) {
					result.innerHTML = data.html;
				} )
				.catch( function () {
					result.textContent = C.t( 'error' );
				} )
				.then( function () {
					next.classList.remove( 'is-busy' );
					next.disabled = false;
					result.focus( { preventScroll: true } );
					result.scrollIntoView( { block: 'nearest', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
				} );
		} );

		show( 0, false );
	} );
} )();
