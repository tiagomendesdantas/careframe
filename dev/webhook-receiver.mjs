#!/usr/bin/env node
/*
 * Local webhook receiver for testing Careframe's signed webhook.
 *
 *   node dev/webhook-receiver.mjs [port] --secret=cfwh_... [--fail-first=2] [--out=path.jsonl]
 *
 * - Verifies X-Careframe-Signature (t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">).
 * - 401 on a missing, stale or wrong signature.
 * - With --fail-first=N, answers 500 to the first N correctly signed requests, so the retry
 *   schedule can be exercised.
 * - Appends each accepted event as one JSON line to dev/.playground/webhook-events.jsonl.
 *
 * The secret can also come from the CAREFRAME_WEBHOOK_SECRET environment variable.
 */
import http from 'node:http';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const args = process.argv.slice( 2 );
const option = ( name, fallback ) => {
	const found = args.find( ( arg ) => arg.startsWith( `--${ name }=` ) );
	return found ? found.slice( name.length + 3 ) : fallback;
};

const port = Number( args.find( ( arg ) => /^\d+$/.test( arg ) ) || 9911 );
const secret = option( 'secret', process.env.CAREFRAME_WEBHOOK_SECRET || '' );
const failFirst = Number( option( 'fail-first', '0' ) ) || 0;
const tolerance = Number( option( 'tolerance', '300' ) ) || 300;
const here = path.dirname( fileURLToPath( import.meta.url ) );
const out = path.resolve( option( 'out', path.join( here, '.playground', 'webhook-events.jsonl' ) ) );
const maxBytes = 1024 * 1024;

if ( ! secret ) {
	console.error( 'A signing secret is required: --secret=… or CAREFRAME_WEBHOOK_SECRET.' );
	process.exit( 2 );
}

fs.mkdirSync( path.dirname( out ), { recursive: true } );

let failed = 0;

function verify( rawBody, header ) {
	const parts = {};
	for ( const piece of String( header || '' ).split( ',' ) ) {
		const index = piece.indexOf( '=' );
		if ( index > 0 ) {
			parts[ piece.slice( 0, index ).trim() ] = piece.slice( index + 1 ).trim();
		}
	}
	if ( ! /^\d{1,12}$/.test( parts.t || '' ) || ! /^[0-9a-f]{64}$/.test( parts.v1 || '' ) ) {
		return 'malformed signature header';
	}
	if ( Math.abs( Date.now() / 1000 - Number( parts.t ) ) > tolerance ) {
		return 'timestamp outside tolerance';
	}
	const expected = crypto.createHmac( 'sha256', secret ).update( `${ parts.t }.` ).update( rawBody ).digest( 'hex' );
	if ( ! crypto.timingSafeEqual( Buffer.from( parts.v1 ), Buffer.from( expected ) ) ) {
		return 'signature mismatch';
	}
	return '';
}

function reply( res, status, body ) {
	res.writeHead( status, { 'Content-Type': 'application/json' } );
	res.end( JSON.stringify( body ) );
}

const server = http.createServer( ( req, res ) => {
	if ( req.method === 'GET' && req.url === '/health' ) {
		return reply( res, 200, { ok: true, failed, failFirst } );
	}
	if ( req.method !== 'POST' ) {
		return reply( res, 405, { ok: false, error: 'POST only' } );
	}

	const chunks = [];
	let size = 0;
	req.on( 'data', ( chunk ) => {
		size += chunk.length;
		if ( size > maxBytes ) {
			reply( res, 413, { ok: false, error: 'body too large' } );
			req.destroy();
			return;
		}
		chunks.push( chunk );
	} );
	req.on( 'end', () => {
		if ( res.writableEnded ) {
			return;
		}
		const rawBody = Buffer.concat( chunks );
		const problem = verify( rawBody, req.headers[ 'x-careframe-signature' ] );
		if ( problem ) {
			console.log( `401 ${ problem }` );
			return reply( res, 401, { ok: false, error: problem } );
		}

		if ( failed < failFirst ) {
			failed += 1;
			console.log( `500 simulated failure ${ failed }/${ failFirst }` );
			return reply( res, 500, { ok: false, error: 'simulated failure' } );
		}

		let body;
		try {
			body = JSON.parse( rawBody.toString( 'utf8' ) );
		} catch ( error ) {
			console.log( '400 body is not JSON' );
			return reply( res, 400, { ok: false, error: 'body is not JSON' } );
		}

		const record = {
			received_at: new Date().toISOString(),
			delivery: req.headers[ 'x-careframe-delivery' ] || '',
			event: req.headers[ 'x-careframe-event' ] || '',
			user_agent: req.headers[ 'user-agent' ] || '',
			signature_valid: true,
			body,
		};
		fs.appendFileSync( out, JSON.stringify( record ) + '\n' );
		console.log( `200 ${ record.event } ${ record.delivery }` );
		reply( res, 200, { ok: true } );
	} );
} );

server.listen( port, '127.0.0.1', () => {
	console.log( `Careframe webhook receiver on http://127.0.0.1:${ port } (fail first: ${ failFirst }) -> ${ out }` );
} );

for ( const signal of [ 'SIGINT', 'SIGTERM' ] ) {
	process.on( signal, () => server.close( () => process.exit( 0 ) ) );
}
