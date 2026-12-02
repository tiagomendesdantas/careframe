/*
 * Careframe theme: the header menu. No dependencies.
 *
 * - The "Menu" button opens and closes the panel on small screens.
 * - Each submenu has its own button; nothing opens on hover alone.
 * - Escape closes whatever is open and returns focus to the button that opened it.
 */
( function () {
	'use strict';

	var header = document.querySelector( '.cf-header' );
	if ( ! header ) {
		return;
	}

	var toggle = header.querySelector( '.cf-menu-toggle' );
	var panel = header.querySelector( '.cf-header__panel' );
	var wide = window.matchMedia( '(min-width: 62.5em)' );

	function setPanel( open ) {
		if ( ! toggle ) {
			return;
		}
		header.classList.toggle( 'is-open', open );
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	}

	function closeSubmenus( except ) {
		var closed = null;
		Array.prototype.forEach.call( header.querySelectorAll( '.cf-subtoggle[aria-expanded="true"]' ), function ( button ) {
			if ( button === except ) {
				return;
			}
			button.setAttribute( 'aria-expanded', 'false' );
			button.parentNode.classList.remove( 'is-open' );
			closed = button;
		} );
		return closed;
	}

	if ( toggle && panel ) {
		toggle.addEventListener( 'click', function () {
			setPanel( toggle.getAttribute( 'aria-expanded' ) !== 'true' );
		} );
	}

	header.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.cf-subtoggle' ) : null;
		if ( ! button ) {
			return;
		}
		var open = button.getAttribute( 'aria-expanded' ) !== 'true';
		closeSubmenus( button );
		button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		button.parentNode.classList.toggle( 'is-open', open );
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( event.key !== 'Escape' ) {
			return;
		}
		var submenu = closeSubmenus();
		if ( submenu ) {
			submenu.focus();
			return;
		}
		if ( header.classList.contains( 'is-open' ) ) {
			setPanel( false );
			toggle.focus();
		}
	} );

	// A click or a tab that lands outside the header closes what was open.
	document.addEventListener( 'click', function ( event ) {
		if ( ! header.contains( event.target ) ) {
			closeSubmenus();
			if ( ! wide.matches ) {
				setPanel( false );
			}
		}
	} );

	header.addEventListener( 'focusout', function ( event ) {
		if ( event.relatedTarget && ! header.contains( event.relatedTarget ) ) {
			closeSubmenus();
			if ( ! wide.matches ) {
				setPanel( false );
			}
		}
	} );

	// On wide screens, if the menu has wrapped onto a second line or the site name onto a third,
	// drop the header phone number (it is still in the footer) to give them room.
	var menu = header.querySelector( '.cf-menu' );
	var name = header.querySelector( '.cf-brand__name' );
	var fitQueued = false;

	function fit() {
		fitQueued = false;
		header.classList.remove( 'is-tight' );
		if ( ! wide.matches ) {
			return;
		}
		var menuWraps = menu && menu.firstElementChild && menu.offsetHeight > menu.firstElementChild.offsetHeight * 1.6;
		var nameWraps = name && name.scrollHeight > parseFloat( window.getComputedStyle( name ).lineHeight ) * 2.5;
		if ( menuWraps || nameWraps ) {
			header.classList.add( 'is-tight' );
		}
	}

	function queueFit() {
		if ( fitQueued ) {
			return;
		}
		fitQueued = true;
		window.requestAnimationFrame( fit );
	}

	// Measured once the web fonts are in: the fallback font is wider and would give a false alarm.
	if ( document.fonts && document.fonts.ready ) {
		document.fonts.ready.then( queueFit );
	}
	window.addEventListener( 'load', queueFit );
	window.addEventListener( 'resize', queueFit );

	// Leaving the small-screen layout resets it, so the panel is never stuck open on a wide screen.
	var onChange = function () {
		setPanel( false );
		closeSubmenus();
		queueFit();
	};
	if ( wide.addEventListener ) {
		wide.addEventListener( 'change', onChange );
	} else if ( wide.addListener ) {
		wide.addListener( onChange );
	}
} )();
