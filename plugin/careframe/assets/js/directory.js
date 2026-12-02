/*
 * Directory: filter without a page reload, keep the URL shareable, announce the result count.
 * Without JavaScript the same form submits as a normal GET request.
 */
( function () {
	'use strict';
	var C = window.Careframe;
	if ( ! C ) {
		return;
	}

	C.mount( '[data-fd-directory]', function ( root ) {
		var form = root.querySelector( '.fd-directory__filters' );
		var results = root.querySelector( '[data-fd-results]' );
		var summary = root.querySelector( '[data-fd-summary]' );
		var config = {};
		var timer = null;
		var serial = 0;

		try {
			config = JSON.parse( root.getAttribute( 'data-config' ) || '{}' );
		} catch ( e ) {
			config = {};
		}

		function values() {
			var out = { page: 1 };
			if ( ! form ) {
				return out;
			}
			new FormData( form ).forEach( function ( value, key ) {
				if ( key.indexOf( 'fd_' ) === 0 && value !== '' ) {
					out[ key.slice( 3 ) ] = value;
				}
			} );
			return out;
		}

		function pageUrl( state ) {
			var url = new URL( window.location.href );
			Array.from( url.searchParams.keys() ).forEach( function ( key ) {
				if ( key.indexOf( 'fd_' ) === 0 ) {
					url.searchParams.delete( key );
				}
			} );
			Object.keys( state ).forEach( function ( key ) {
				if ( key === 'page' && Number( state.page ) < 2 ) {
					return;
				}
				url.searchParams.set( 'fd_' + key, state[ key ] );
			} );
			return url;
		}

		function load( state, options ) {
			options = options || {};
			var mine = ++serial;
			var params = Object.assign( {}, state, {
				per_page: config.per_page,
				columns: config.columns,
				layout: config.layout,
				base: window.location.origin + window.location.pathname,
			} );
			Object.keys( config.fixed || {} ).forEach( function ( name ) {
				params[ 'fixed_' + name ] = config.fixed[ name ];
			} );
			root.setAttribute( 'aria-busy', 'true' );

			C.get( 'providers', params )
				.then( function ( data ) {
					if ( mine !== serial ) {
						return;
					}
					results.innerHTML = data.html;
					summary.textContent = data.summary;
					if ( options.push !== false ) {
						window.history.pushState( { fdDirectory: state }, '', pageUrl( state ) );
					}
					if ( options.focus ) {
						results.focus( { preventScroll: true } );
						root.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
					}
				} )
				.catch( function () {
					if ( mine === serial ) {
						summary.textContent = C.t( 'error' );
					}
				} )
				.then( function () {
					if ( mine === serial ) {
						root.removeAttribute( 'aria-busy' );
					}
				} );
		}

		if ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				load( values() );
			} );
			form.addEventListener( 'change', function ( event ) {
				if ( event.target.type !== 'search' ) {
					load( values() );
				}
			} );
			form.addEventListener( 'input', function ( event ) {
				if ( event.target.type === 'search' ) {
					window.clearTimeout( timer );
					timer = window.setTimeout( function () {
						load( values() );
					}, 350 );
				}
			} );
			var reset = form.querySelector( '[data-fd-reset]' );
			if ( reset ) {
				reset.addEventListener( 'click', function ( event ) {
					event.preventDefault();
					form.reset();
					C.each( 'select', form, function ( select ) {
						select.selectedIndex = 0;
					} );
					C.each( 'input[type="search"]', form, function ( input ) {
						input.value = '';
					} );
					C.each( 'input[type="checkbox"]', form, function ( input ) {
						input.checked = false;
					} );
					load( { page: 1 } );
				} );
			}
		}

		results.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '[data-fd-page]' );
			if ( ! link ) {
				return;
			}
			event.preventDefault();
			var state = values();
			state.page = Number( link.getAttribute( 'data-fd-page' ) ) || 1;
			load( state, { focus: true } );
		} );

		window.addEventListener( 'popstate', function () {
			var params = new URLSearchParams( window.location.search );
			var state = { page: 1 };
			params.forEach( function ( value, key ) {
				if ( key.indexOf( 'fd_' ) === 0 ) {
					state[ key.slice( 3 ) ] = value;
				}
			} );
			if ( form ) {
				C.each( '[name]', form, function ( field ) {
					var key = field.name.slice( 3 );
					if ( field.type === 'checkbox' ) {
						field.checked = !! state[ key ];
					} else {
						field.value = state[ key ] || '';
					}
				} );
			}
			load( state, { push: false } );
		} );
	} );
} )();
