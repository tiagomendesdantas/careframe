#!/usr/bin/env node
/*
 * WCAG contrast check for the three built-in designs.
 * Reads the same file the theme reads (inc/designs.json), so the numbers checked are the numbers shipped.
 *
 *   node tests/theme/contrast.mjs
 *
 * Exits 1 when a text pair is under 4.5:1 or a non-text pair is under 3:1, and prints the nearest
 * passing colour for each failure. It never rewrites the file.
 */
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const designs = JSON.parse( readFileSync( join( here, '../../theme/careframe-theme/inc/designs.json' ), 'utf8' ) );

// Values the theme derives rather than reads from the design. Keep in sync with inc/design.php.
const DERIVED = { urgent: '#a61b12', ok: '#17603a', wait: '#7a4b00', focus: '#1a56db', white: '#ffffff' };

const rgb = ( hex ) => [ 1, 3, 5 ].map( ( i ) => parseInt( hex.slice( i, i + 2 ), 16 ) );
const hex = ( c ) => '#' + c.map( ( v ) => Math.round( v ).toString( 16 ).padStart( 2, '0' ) ).join( '' );
const channel = ( v ) => ( ( v /= 255 ) <= 0.04045 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4 );
const luminance = ( h ) => rgb( h ).reduce( ( sum, v, i ) => sum + channel( v ) * [ 0.2126, 0.7152, 0.0722 ][ i ], 0 );
const contrast = ( a, b ) => {
	const [ hi, lo ] = [ luminance( a ), luminance( b ) ].sort( ( x, y ) => y - x );
	return ( hi + 0.05 ) / ( lo + 0.05 );
};

/* Walk the foreground toward black or white (whichever raises contrast) until it passes. */
function nearestPassing( fg, bg, min ) {
	const target = luminance( bg ) > 0.5 ? [ 0, 0, 0 ] : [ 255, 255, 255 ];
	const start = rgb( fg );
	for ( let t = 0; t <= 1; t += 0.005 ) {
		const mixed = hex( start.map( ( v, i ) => v + ( target[ i ] - v ) * t ) );
		if ( contrast( mixed, bg ) >= min ) {
			return mixed;
		}
	}
	return hex( target );
}

// [ label, foreground token, background token, minimum ]
const TEXT = 4.5;
const UI = 3;
const PAIRS = [
	[ 'ink on bg', 'ink', 'bg', TEXT ],
	[ 'ink on surface', 'ink', 'surface', TEXT ],
	[ 'muted on bg', 'muted', 'bg', TEXT ],
	[ 'muted on surface', 'muted', 'surface', TEXT ],
	[ 'muted on accent_soft', 'muted', 'accent_soft', TEXT ],
	[ 'accent on bg', 'accent', 'bg', TEXT ],
	[ 'accent on surface', 'accent', 'surface', TEXT ],
	[ 'accent_ink on accent', 'accent_ink', 'accent', TEXT ],
	[ 'ink on highlight', 'ink', 'highlight', TEXT ],
	[ 'accent on accent_soft', 'accent', 'accent_soft', TEXT ],
	[ 'ink on accent_soft', 'ink', 'accent_soft', TEXT ],
	[ 'bg on ink (notice bar, dark footer)', 'bg', 'ink', TEXT ],
	[ 'white on accent (accent footer)', 'white', 'accent', TEXT ],
	[ 'highlight on ink (footer links)', 'highlight', 'ink', TEXT ],
	[ 'urgent on bg', 'urgent', 'bg', TEXT ],
	[ 'ok on bg', 'ok', 'bg', TEXT ],
	[ 'wait on bg', 'wait', 'bg', TEXT ],
	[ 'focus ring on bg (non-text)', 'focus', 'bg', UI ],
	[ 'focus ring on surface (non-text)', 'focus', 'surface', UI ],
];

let failures = 0;
for ( const [ slug, design ] of Object.entries( designs ) ) {
	const tokens = { ...DERIVED, ...design.tokens };
	console.log( `\n${ slug }` );
	for ( const [ label, fg, bg, min ] of PAIRS ) {
		const ratio = contrast( tokens[ fg ], tokens[ bg ] );
		const pass = ratio >= min;
		let line = `  ${ pass ? 'pass' : 'FAIL' }  ${ ratio.toFixed( 2 ).padStart( 5 ) }:1  (min ${ min })  ${ label }  ${ tokens[ fg ] } / ${ tokens[ bg ] }`;
		if ( ! pass ) {
			failures++;
			line += `  -> nearest passing ${ fg }: ${ nearestPassing( tokens[ fg ], tokens[ bg ], min ) }`;
		}
		console.log( line );
	}
}

console.log( failures ? `\n${ failures } pair(s) below the minimum.` : '\nAll pairs meet WCAG 2.2 AA.' );
process.exit( failures ? 1 : 0 );
