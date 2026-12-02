#!/usr/bin/env node
/*
 * Looks at the theme in a real browser: screenshots of each design at 1440 and 390 px, plus checks
 * that a screenshot cannot show (requests to other hosts, horizontal overflow, target sizes,
 * keyboard behaviour of the menu, an axe scan).
 *
 * Start WordPress first (see tests/theme/README.md), then:
 *
 *   node tests/theme/shots.cjs
 *
 * CommonJS on purpose, so NODE_PATH can point at a Playwright installed elsewhere.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( 'playwright' );

const BASE = process.env.CF_BASE || 'http://127.0.0.1:9410';
const HOST = new URL( BASE ).host;
const OUT = path.join( __dirname, '../../docs/screenshots/theme' );
const DESIGNS = [ 'clinic', 'human-services', 'local-services' ];
const EXPECTED_FONTS = {
	clinic: [ 'Fraunces', 'Figtree' ],
	'human-services': [ 'Atkinson Hyperlegible Next' ],
	'local-services': [ 'Archivo', 'Work Sans' ],
};

let axeSource = '';
try {
	axeSource = fs.readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
} catch ( error ) {
	axeSource = '';
}

const problems = [];
const external = new Set();
const report = {};

function watch( page, label ) {
	page.on( 'request', ( request ) => {
		const url = request.url();
		if ( url.startsWith( 'data:' ) || url.startsWith( 'blob:' ) ) {
			return;
		}
		if ( new URL( url ).host !== HOST ) {
			external.add( `${ label }: ${ url }` );
		}
	} );
	page.on( 'response', ( response ) => {
		if ( response.status() >= 400 && ! response.url().includes( 'cf-missing' ) ) {
			problems.push( `${ label }: HTTP ${ response.status() } ${ response.url() }` );
		}
	} );
	page.on( 'pageerror', ( error ) => problems.push( `${ label }: script error ${ error.message }` ) );
	page.on( 'console', ( message ) => {
		if ( message.type() === 'error' && ! page.url().includes( 'cf-missing' ) ) {
			problems.push( `${ label }: console error ${ message.text() }` );
		}
	} );
}

async function settle( page ) {
	await page.waitForLoadState( 'load' );
	// A cold Playground worker can take a while; a quiet network is a bonus, not a requirement.
	await page.waitForLoadState( 'networkidle', { timeout: 15000 } ).catch( () => {} );
	await page.evaluate( () => document.fonts.ready );
	await page.waitForTimeout( 150 ); // the header re-measures itself one frame after the fonts arrive
}

async function overflow( page ) {
	return page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
}

( async () => {
	fs.mkdirSync( OUT, { recursive: true } );
	const seed = await ( await fetch( `${ BASE }/?cf_seed=1` ) ).json();
	if ( seed.theme !== 'careframe-theme' ) {
		throw new Error( `Active theme is ${ seed.theme }, expected careframe-theme` );
	}
	const browser = await chromium.launch();

	for ( const design of DESIGNS ) {
		report[ design ] = {};
		const q = `cf_design=${ design }`;

		// Desktop.
		let context = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
		let page = await context.newPage();
		watch( page, `${ design } 1440` );
		await page.goto( `${ BASE }/?page_id=${ seed.pages.sink }&${ q }` );
		await settle( page );

		const fonts = await page.evaluate( () => [ ...new Set( [ ...document.fonts ].filter( ( f ) => f.status === 'loaded' ).map( ( f ) => f.family.replace( /"/g, '' ) ) ) ] );
		report[ design ].fontsLoaded = fonts;
		for ( const family of EXPECTED_FONTS[ design ] ) {
			if ( ! fonts.includes( family ) ) {
				problems.push( `${ design }: font ${ family } did not load` );
			}
		}
		const declared = await page.evaluate( () => [ ...new Set( [ ...document.fonts ].map( ( f ) => f.family.replace( /"/g, '' ) ) ) ] );
		const extra = declared.filter( ( family ) => ! EXPECTED_FONTS[ design ].includes( family ) );
		if ( extra.length ) {
			problems.push( `${ design }: font families declared but not part of the design: ${ extra.join( ', ' ) }` );
		}

		if ( ( await overflow( page ) ) > 0 ) {
			problems.push( `${ design } 1440: horizontal overflow` );
		}
		await page.screenshot( { path: path.join( OUT, `${ design }-1440.png` ), fullPage: true } );

		// Keyboard: first Tab shows the skip link; the submenu opens from its button and Escape closes it.
		await page.keyboard.press( 'Tab' );
		const skip = await page.evaluate( () => {
			const el = document.activeElement;
			const box = el.getBoundingClientRect();
			return { cls: el.className, top: box.top, height: box.height };
		} );
		if ( skip.cls !== 'cf-skip' || skip.top < 0 || skip.height < 24 ) {
			problems.push( `${ design }: skip link is not the first focusable, visible element (${ JSON.stringify( skip ) })` );
		}
		const sub = page.locator( '.cf-subtoggle' ).first();
		await sub.focus();
		await page.keyboard.press( 'Enter' );
		const opened = await page.locator( '.cf-menu .sub-menu' ).first().isVisible();
		await page.waitForTimeout( 250 );
		await page.screenshot( { path: path.join( OUT, `${ design }-1440-submenu.png` ), clip: { x: 0, y: 0, width: 1440, height: 420 } } );
		await page.keyboard.press( 'Escape' );
		const closed = ! ( await page.locator( '.cf-menu .sub-menu' ).first().isVisible() );
		const focusBack = await page.evaluate( () => document.activeElement.classList.contains( 'cf-subtoggle' ) );
		if ( ! opened || ! closed || ! focusBack ) {
			problems.push( `${ design }: submenu keyboard behaviour (opened ${ opened }, closed on Escape ${ closed }, focus returned ${ focusBack })` );
		}

		// Header targets are at least 44 px tall.
		const small = await page.evaluate( () =>
			[ ...document.querySelectorAll( '.cf-header a, .cf-header button' ) ]
				.filter( ( el ) => el.offsetParent !== null )
				.map( ( el ) => ( { text: el.textContent.trim().slice( 0, 30 ), h: Math.round( el.getBoundingClientRect().height ) } ) )
				.filter( ( item ) => item.h < 44 )
		);
		if ( small.length ) {
			problems.push( `${ design } 1440: header targets under 44px: ${ JSON.stringify( small ) }` );
		}

		if ( axeSource ) {
			await page.evaluate( axeSource );
			const result = await page.evaluate( () => window.axe.run( document, { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) );
			report[ design ].axe = result.violations.map( ( v ) => `${ v.id } (${ v.nodes.length }): ${ v.nodes[ 0 ].target.join( ' ' ) }` );
			for ( const violation of report[ design ].axe ) {
				problems.push( `${ design } axe: ${ violation }` );
			}
		}

		// Other templates, desktop only.
		for ( const [ name, url ] of [
			[ 'news', `${ BASE }/?page_id=${ seed.pages.news }&${ q }` ],
			[ 'post', `${ BASE }/?p=${ seed.post }&${ q }` ],
			[ '404', `${ BASE }/?page_id=999999&cf-missing=1&${ q }` ],
			...( seed.elementor ? [ [ 'elementor', `${ BASE }/?page_id=${ seed.elementor }&${ q }` ] ] : [] ),
		] ) {
			await page.goto( url );
			await settle( page );
			if ( ( await overflow( page ) ) > 0 ) {
				problems.push( `${ design } ${ name } 1440: horizontal overflow` );
			}
			if ( axeSource ) {
				await page.evaluate( axeSource );
				const result = await page.evaluate( () => window.axe.run( document, { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa' ] } ) );
				for ( const v of result.violations ) {
					problems.push( `${ design } ${ name } axe: ${ v.id } (${ v.nodes.length }): ${ v.nodes[ 0 ].target.join( ' ' ) }` );
				}
			}
			if ( name === 'elementor' ) {
				// A default top-level container starts where the header's shell starts.
				const edges = await page.evaluate( () => ( {
					brand: Math.round( document.querySelector( '.cf-brand' ).getBoundingClientRect().left ),
					heading: Math.round( document.querySelector( '.elementor-widget-heading' ).getBoundingClientRect().left ),
				} ) );
				if ( Math.abs( edges.brand - edges.heading ) > 1 ) {
					problems.push( `${ design } elementor 1440: container not aligned with header (${ JSON.stringify( edges ) })` );
				}
			}
			await page.screenshot( { path: path.join( OUT, `${ design }-1440-${ name }.png` ), fullPage: true } );
		}
		await context.close();

		// Phone.
		context = await browser.newContext( { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true } );
		page = await context.newPage();
		watch( page, `${ design } 390` );
		await page.goto( `${ BASE }/?page_id=${ seed.pages.sink }&${ q }` );
		await settle( page );
		if ( ( await overflow( page ) ) > 0 ) {
			problems.push( `${ design } 390: horizontal overflow` );
		}
		await page.screenshot( { path: path.join( OUT, `${ design }-390.png` ), fullPage: true } );

		const toggle = page.locator( '.cf-menu-toggle' );
		await toggle.click();
		const expanded = await toggle.getAttribute( 'aria-expanded' );
		const panelVisible = await page.locator( '.cf-header__panel' ).isVisible();
		await page.locator( '.cf-subtoggle' ).first().click();
		await page.waitForTimeout( 350 ); // let the toggle and chevron transitions finish
		await page.screenshot( { path: path.join( OUT, `${ design }-390-menu.png` ) } );
		const smallMobile = await page.evaluate( () =>
			[ ...document.querySelectorAll( '.cf-header a, .cf-header button' ) ]
				.filter( ( el ) => el.offsetParent !== null )
				.map( ( el ) => ( { text: el.textContent.trim().slice( 0, 30 ), h: Math.round( el.getBoundingClientRect().height ) } ) )
				.filter( ( item ) => item.h < 44 )
		);
		if ( smallMobile.length ) {
			problems.push( `${ design } 390: header targets under 44px: ${ JSON.stringify( smallMobile ) }` );
		}
		await page.keyboard.press( 'Escape' ); // closes the submenu
		await page.keyboard.press( 'Escape' ); // closes the panel
		const afterEscape = await toggle.getAttribute( 'aria-expanded' );
		if ( expanded !== 'true' || ! panelVisible || afterEscape !== 'false' ) {
			problems.push( `${ design } 390: menu toggle (expanded ${ expanded }, panel visible ${ panelVisible }, after Escape ${ afterEscape })` );
		}
		if ( seed.elementor ) {
			await page.goto( `${ BASE }/?page_id=${ seed.elementor }&${ q }` );
			await settle( page );
			if ( ( await overflow( page ) ) > 0 ) {
				problems.push( `${ design } elementor 390: horizontal overflow` );
			}
			const mobileEdges = await page.evaluate( () => ( {
				brand: Math.round( document.querySelector( '.cf-brand' ).getBoundingClientRect().left ),
				heading: Math.round( document.querySelector( '.elementor-widget-heading' ).getBoundingClientRect().left ),
			} ) );
			if ( Math.abs( mobileEdges.brand - mobileEdges.heading ) > 1 ) {
				problems.push( `${ design } elementor 390: container not aligned with header (${ JSON.stringify( mobileEdges ) })` );
			}
			await page.screenshot( { path: path.join( OUT, `${ design }-390-elementor.png` ), fullPage: true } );
		}
		await context.close();

		// 320 px wide (WCAG reflow) and 720 px (a 1440 px window at 200% zoom).
		for ( const width of [ 320, 720 ] ) {
			context = await browser.newContext( { viewport: { width, height: 800 } } );
			page = await context.newPage();
			watch( page, `${ design } ${ width }` );
			await page.goto( `${ BASE }/?page_id=${ seed.pages.sink }&${ q }` );
			await settle( page );
			const extra = await overflow( page );
			if ( extra > 0 ) {
				problems.push( `${ design } ${ width }: horizontal overflow of ${ extra }px` );
			}
			if ( width === 320 ) {
				await page.screenshot( { path: path.join( OUT, `${ design }-320.png` ) } );
			}
			await context.close();
		}
	}

	// No preset and no parameter: the theme's own default, and no JavaScript.
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, javaScriptEnabled: false } );
	const page = await context.newPage();
	watch( page, 'default no-js' );
	await page.goto( `${ BASE }/?page_id=${ seed.pages.sink }` );
	await page.waitForLoadState( 'networkidle' );
	const noJs = await page.evaluate( () => ( {
		style: document.body.className.match( /careframe-style-[a-z-]+/ )[ 0 ],
		menuVisible: !! document.querySelector( '.cf-menu a' ).offsetParent,
		toggleVisible: !! document.querySelector( '.cf-menu-toggle' ).offsetParent,
	} ) );
	report.default = noJs;
	if ( noJs.style !== 'careframe-style-clinic' || ! noJs.menuVisible || noJs.toggleVisible ) {
		problems.push( `default/no-js: ${ JSON.stringify( noJs ) }` );
	}
	await page.screenshot( { path: path.join( OUT, 'default-390-no-js.png' ) } );
	await context.close();

	// The theme screenshot is a real render of the default design.
	if ( process.env.CF_THEME_SCREENSHOT ) {
		const shot = await browser.newContext( { viewport: { width: 1200, height: 900 } } );
		const shotPage = await shot.newPage();
		await shotPage.goto( `${ BASE }/?page_id=${ seed.pages.sink }&cf_design=clinic` );
		await settle( shotPage );
		await shotPage.screenshot( { path: path.join( __dirname, '../../theme/careframe-theme/screenshot.png' ) } );
		await shot.close();
	}

	await browser.close();

	report.elementor = seed.elementor ? 'active' : 'not active';
	report.requestsToOtherHosts = [ ...external ];
	report.problems = problems;
	console.log( JSON.stringify( report, null, 2 ) );
	process.exit( problems.length || external.size ? 1 : 0 );
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 2 );
} );
