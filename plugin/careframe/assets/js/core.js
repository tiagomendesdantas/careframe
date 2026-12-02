/*
 * Careframe core: tiny helpers shared by the components. No dependencies.
 */
( function () {
	'use strict';

	var config = window.CareframeConfig || { rest: '/wp-json/careframe/v1/', i18n: {} };

	function url( path, params ) {
		var base = config.rest + path.replace( /^\//, '' );
		if ( ! params ) {
			return base;
		}
		var query = new URLSearchParams();
		Object.keys( params ).forEach( function ( key ) {
			var value = params[ key ];
			if ( value === undefined || value === null || value === '' || value === false ) {
				return;
			}
			if ( Array.isArray( value ) ) {
				if ( value.length ) {
					query.set( key, value.join( ',' ) );
				}
				return;
			}
			query.set( key, value === true ? '1' : String( value ) );
		} );
		var text = query.toString();
		// Plain permalinks put the REST route in ?rest_route=, so the separator may already be there.
		return text ? base + ( base.indexOf( '?' ) === -1 ? '?' : '&' ) + text : base;
	}

	function request( method, path, options ) {
		options = options || {};
		var init = { method: method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
		if ( options.body instanceof FormData ) {
			init.body = options.body;
		} else if ( options.body ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( options.body );
		}
		return fetch( url( path, options.params ), init ).then( function ( response ) {
			return response
				.json()
				.catch( function () {
					return {};
				} )
				.then( function ( data ) {
					if ( ! response.ok ) {
						var error = new Error( ( data && data.message ) || config.i18n.error );
						error.status = response.status;
						error.data = data;
						throw error;
					}
					return data;
				} );
		} );
	}

	function each( selector, root, fn ) {
		Array.prototype.forEach.call( ( root || document ).querySelectorAll( selector ), fn );
	}

	/*
	 * Run a component initialiser on every matching element, now and whenever Elementor
	 * re-renders a widget in its editor.
	 */
	function mount( selector, init ) {
		function scan( root ) {
			each( selector, root, function ( el ) {
				if ( el.fdMounted ) {
					return;
				}
				el.fdMounted = true;
				init( el );
			} );
		}
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', function () {
				scan( document );
			} );
		} else {
			scan( document );
		}
		window.addEventListener( 'elementor/frontend/init', function () {
			if ( window.elementorFrontend && window.elementorFrontend.hooks ) {
				window.elementorFrontend.hooks.addAction( 'frontend/element_ready/widget', function ( scope ) {
					scan( scope[ 0 ] || scope );
				} );
			}
		} );
	}

	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( template ).replace( /%(\d)\$s/g, function ( match, index ) {
			return args[ index - 1 ] !== undefined ? args[ index - 1 ] : match;
		} );
	}

	window.Careframe = {
		config: config,
		t: function ( key ) {
			return config.i18n[ key ] || key;
		},
		get: function ( path, params ) {
			return request( 'GET', path, { params: params } );
		},
		post: function ( path, body ) {
			return request( 'POST', path, { body: body } );
		},
		each: each,
		mount: mount,
		format: format,
	};
} )();
