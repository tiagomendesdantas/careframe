/*
 * End-to-end checks against the local demo (dev/serve.sh clinic), with the dev harness mounted.
 * Run: NODE_PATH=<dir with playwright> node tests/e2e/run.cjs
 *
 * What is checked is what a buyer is promised: answers are encrypted at rest, e-mail never carries
 * them, staff can read them, the honeypot and the timing check work, the router sends people to the
 * right place, a slot cannot be booked twice, CRM events arrive signed, and no page calls a third party.
 */
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const crypto = require( 'node:crypto' );
const { spawn } = require( 'node:child_process' );
const { chromium, request } = require( 'playwright' );

const BASE = process.env.CF_BASE || 'http://127.0.0.1:9420';
const HOOK_PORT = 9911;
const HOOK_SECRET = 'cfwh_' + crypto.randomBytes( 12 ).toString( 'hex' );
const ROOT = path.resolve( __dirname, '../..' );
const SENTINELS = [ 'SENTINEL-CONCERN', 'SENTINEL-MEMBER-123', 'Sam Testchild' ];

let failures = 0;
function check( ok, label, detail ) {
	console.log( ( ok ? '  pass  ' : '  FAIL  ' ) + label + ( ! ok && detail ? '  -> ' + detail : '' ) );
	if ( ! ok ) {
		failures++;
	}
}
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );

async function visitorContext( browser, external ) {
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 }, timezoneId: 'America/New_York' } );
	const page = await context.newPage();
	await page.goto( BASE + '/', { waitUntil: 'domcontentloaded' } );
	await context.clearCookies();
	await context.addCookies( [ { name: 'playground_auto_login_already_happened', value: '1', url: BASE } ] );
	page.on( 'request', ( r ) => {
		const u = new URL( r.url() );
		if ( u.protocol.startsWith( 'http' ) && ! [ '127.0.0.1', 'localhost' ].includes( u.hostname ) ) {
			external.add( u.origin + u.pathname );
		}
	} );
	return { context, page };
}

async function adminContext( browser ) {
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
	const page = await context.newPage();
	await page.goto( BASE + '/', { waitUntil: 'domcontentloaded' } ); // Playground signs the first visitor in.
	return { context, page };
}

async function state( page ) {
	const response = await page.request.get( BASE + '/?cf_dev=state' );
	return response.json();
}

( async () => {
	const browser = await chromium.launch();
	const external = new Set();
	const admin = await adminContext( browser );
	await admin.page.request.get( BASE + '/?cf_dev=reset_mail' );

	// CRM receiver
	const hookOut = path.join( ROOT, 'dev/.playground/webhook-events.jsonl' );
	fs.rmSync( hookOut, { force: true } );
	const receiver = spawn( 'node', [ path.join( ROOT, 'dev/webhook-receiver.mjs' ), String( HOOK_PORT ), '--secret=' + HOOK_SECRET, '--out=' + hookOut ], { stdio: 'ignore' } );
	process.on( 'exit', () => receiver.kill() );
	await sleep( 500 );
	await admin.page.request.get( BASE + '/?cf_dev=webhook&url=' + encodeURIComponent( 'http://127.0.0.1:' + HOOK_PORT + '/hook' ) + '&secret=' + HOOK_SECRET );

	const before = await state( admin.page );
	const submissionsBefore = before.tables.submissions.length;

	console.log( 'Secure form (new patient inquiry)' );
	const visitor = await visitorContext( browser, external );
	const { page } = visitor;
	const started = Date.now();
	await page.goto( BASE + '/new-patient/', { waitUntil: 'networkidle' } );
	const form = page.locator( '[data-fd-form]' ).first();
	check( await form.locator( '[data-fd-field="patient_name"]' ).isHidden(), 'conditional field hidden until "Who is this for?" is answered' );
	check( await form.locator( '[data-fd-back]' ).isHidden(), 'no Back button on the first step' );

	await form.getByLabel( 'My child', { exact: true } ).check();
	check( await form.locator( '[data-fd-field="patient_name"]' ).isVisible(), 'conditional field appears for "My child"' );

	await form.locator( '[data-fd-submit]' ).click();
	check( await form.locator( '[data-fd-field="name"] .fd-error' ).isVisible(), 'required field error shown on Next' );

	await form.getByRole( 'textbox', { name: 'Your name', exact: true } ).fill( 'Dana Visitor' );
	await form.getByRole( 'textbox', { name: "Patient's name", exact: true } ).fill( 'Sam Testchild' );
	await form.getByLabel( "Patient's date of birth" ).fill( '2015-04-02' );
	await form.getByRole( 'textbox', { name: 'Email', exact: true } ).fill( 'dana.visitor@example.org' );
	await form.getByRole( 'textbox', { name: 'Phone', exact: true } ).fill( '(410) 555-0100' );
	await form.getByLabel( 'State where the patient will be during visits' ).selectOption( 'Maryland' );
	await form.locator( '[data-fd-submit]' ).click();

	await form.getByLabel( 'Therapy', { exact: true } ).check();
	await form.getByLabel( 'In a few sentences, what would you like help with?' ).fill( 'SENTINEL-CONCERN panic at night' );
	await form.getByLabel( 'How do you plan to pay?' ).selectOption( 'Aetna' );
	await form.getByRole( 'textbox', { name: 'Member ID', exact: true } ).fill( 'SENTINEL-MEMBER-123' );
	const png = path.join( os.tmpdir(), 'card.png' );
	fs.writeFileSync( png, Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64' ) );
	await form.locator( 'input[type="file"]' ).setInputFiles( png );
	await form.locator( '[data-fd-submit]' ).click();

	await form.getByLabel( 'Phone call', { exact: true } ).check();
	await form.getByLabel( /does not create a provider-patient relationship/ ).check();
	const wait = 4000 - ( Date.now() - started );
	if ( wait > 0 ) {
		await sleep( wait );
	}
	await form.locator( '[data-fd-submit]' ).click();
	const done = form.locator( '[data-fd-done]' );
	await done.waitFor( { state: 'visible', timeout: 15000 } ).catch( () => {} );
	check( await done.isVisible(), 'submission accepted and confirmation shown', await form.locator( '[data-fd-errors]' ).textContent().catch( () => '' ) );

	const after = await state( admin.page );
	const row = after.tables.submissions[ 0 ];
	check( after.tables.submissions.length === submissionsBefore + 1, 'exactly one submission stored' );
	check( row && row.data_sealed.startsWith( 'fd1:' ), 'sensitive answers sealed (fd1: blob)' );
	const raw = JSON.stringify( after.tables.submissions ) + JSON.stringify( after.tables.files ) + JSON.stringify( after.tables.events );
	check( SENTINELS.every( ( s ) => ! raw.includes( s ) ), 'no sensitive answer appears in plain text in any table' );
	check( row && /"Maryland"/.test( row.data_public ), 'non-identifying answers kept readable for list views' );
	check( row && /^[0-9a-f]{64}$/.test( row.email_hash ) && ! raw.includes( 'dana.visitor@example.org' ) && ! raw.includes( 'Dana Visitor' ), 'identifiers sealed; e-mail kept only as a keyed hash for privacy requests' );
	check( row && !! row.consent_at, 'consent time recorded' );
	check( after.tables.files.length >= 1, 'uploaded file recorded' );
	const heads = Object.values( after.upload_head );
	check( heads.length >= 1 && heads.every( ( b64 ) => ! Buffer.from( b64, 'base64' ).includes( Buffer.from( [ 0x89, 0x50, 0x4e, 0x47 ] ) ) ), 'uploaded file encrypted on disk (no PNG signature)' );

	const mails = after.mails;
	const staff = mails.find( ( m ) => /New submission/.test( m.subject ) );
	const ack = mails.find( ( m ) => m.to.includes( 'dana.visitor@example.org' ) );
	check( !! staff, 'staff notice sent' );
	check( staff && /careframe-inbox/.test( staff.message ), 'staff notice links to the inbox' );
	check( !! ack, 'acknowledgement sent to the person' );
	check( mails.every( ( m ) => SENTINELS.every( ( s ) => ! m.message.includes( s ) && ! m.subject.includes( s ) ) ), 'no e-mail contains any answer' );

	console.log( 'Staff inbox' );
	await admin.page.goto( BASE + '/wp-admin/admin.php?page=careframe-inbox&submission=' + row.id );
	const body = await admin.page.textContent( 'body' );
	if ( ! body.includes( 'SENTINEL-CONCERN' ) ) {
		console.log( '        admin page: ' + admin.page.url() + ' | ' + ( await admin.page.title() ) );
	}
	check( body.includes( 'SENTINEL-CONCERN panic at night' ) && body.includes( 'Sam Testchild' ), 'staff can read the decrypted answers' );
	const link = await admin.page.locator( '.fd-files a' ).first().getAttribute( 'href' );
	const file = await admin.page.request.get( link );
	const bytes = await file.body();
	check( file.status() === 200 && bytes.subarray( 0, 4 ).equals( Buffer.from( [ 0x89, 0x50, 0x4e, 0x47 ] ) ), 'staff download returns the original file' );
	const anon = await request.newContext();
	const denied = await anon.get( link, { maxRedirects: 0 } );
	check( denied.status() !== 200 || ! ( await denied.body() ).subarray( 0, 4 ).equals( Buffer.from( [ 0x89, 0x50, 0x4e, 0x47 ] ) ), 'download refused without a staff session' );
	const audit = ( await state( admin.page ) ).tables.events.filter( ( e ) => String( e.object_id ) === String( row.id ) ).map( ( e ) => e.action );
	check( audit.includes( 'viewed' ) && audit.includes( 'file_downloaded' ), 'opening and downloading are recorded in the audit trail', audit.join( ',' ) );

	console.log( 'Spam checks' );
	const formId = await page.locator( '[data-fd-form]' ).first().getAttribute( 'data-form' );
	const api = await request.newContext( { baseURL: BASE } );
	const token = ( await ( await api.get( '/wp-json/careframe/v1/forms/' + formId + '/token' ) ).json() ).token;
	const fast = await api.post( '/wp-json/careframe/v1/forms/' + formId + '/submit', { multipart: { fd_token: token, 'f[name]': 'Bot' } } );
	check( fast.status() === 429, 'submission faster than the minimum time is refused', fast.status() );
	await sleep( 3500 );
	const countBefore = ( await state( admin.page ) ).tables.submissions.length;
	const trap = await api.post( '/wp-json/careframe/v1/forms/' + formId + '/submit', { multipart: { fd_token: token, fd_website: 'http://spam.example', 'f[name]': 'Bot' } } );
	check( trap.status() === 200 && ( await state( admin.page ) ).tables.submissions.length === countBefore, 'honeypot answers normally and stores nothing' );
	const forged = await api.post( '/wp-json/careframe/v1/forms/' + formId + '/submit', { multipart: { fd_token: '1700000000.deadbeef', 'f[name]': 'Bot' } } );
	check( forged.status() === 400, 'forged token refused', forged.status() );

	console.log( 'Care Router' );
	await page.goto( BASE + '/get-started/', { waitUntil: 'networkidle' } );
	const router = page.locator( '[data-fd-router]' ).first();
	await router.getByLabel( 'Maryland', { exact: true } ).check();
	await router.locator( '[data-fd-next]' ).click();
	await router.getByLabel( 'Aetna', { exact: true } ).check();
	await router.locator( '[data-fd-next]' ).click();
	await router.getByLabel( 'Adults (18–64)', { exact: true } ).check();
	await router.locator( '[data-fd-next]' ).click();
	const result = router.locator( '[data-fd-result]' );
	await result.locator( 'a' ).first().waitFor( { timeout: 10000 } ).catch( () => {} );
	check( ( await result.locator( 'a[href="https://example.com/schedule/in-network"]' ).count() ) === 1, 'Maryland + Aetna routes to the in-network scheduling page' );
	check( ( await result.locator( '.fd-pcard' ).count() ) > 0, 'matching providers listed under the button' );

	console.log( 'Directory' );
	await page.goto( BASE + '/providers/', { waitUntil: 'networkidle' } );
	await page.evaluate( () => ( window.__cfSamePage = true ) );
	await page.getByLabel( 'State', { exact: true } ).selectOption( 'pennsylvania' );
	await page.waitForFunction( () => /fd_area=pennsylvania/.test( location.search ), null, { timeout: 8000 } ).catch( () => {} );
	await sleep( 600 );
	const names = await page.locator( '.fd-pcard__name' ).allTextContents();
	check( page.url().includes( 'fd_area=pennsylvania' ) && ( await page.evaluate( () => window.__cfSamePage === true ) ), 'filter updates results and URL without a page load' );
	check( names.length === 4 && names.every( ( n ) => ! /Okafor|Carvalho|Feldman|Achebe/.test( n ) ), 'Pennsylvania shows exactly the 4 providers licensed there', names.join( ' | ' ) );

	console.log( 'Booking' );
	const options = await ( await api.get( '/wp-json/careframe/v1/booking/options' ) ).json();
	const maren = options.providers.find( ( p ) => /Okafor/.test( p.name ) );
	const evaluation = options.services.find( ( s ) => /evaluation/i.test( s.name ) );
	const slots = await ( await api.get( '/wp-json/careframe/v1/booking/slots', { params: { provider: maren.id, service: evaluation.id, days: 14 } } ) ).json();
	const firstDay = slots.days.find( ( d ) => d.slots.length );
	const start = firstDay.slots[ 0 ].start;
	const tooFast = await api.post( '/wp-json/careframe/v1/booking/book', { data: { provider: maren.id, service: evaluation.id, start, name: 'Bot', email: 'bot@example.org', token: options.token } } );
	check( tooFast.status() === 429, 'booking submitted faster than the minimum time is refused', tooFast.status() );
	await sleep( 3500 );
	const payload = { provider: maren.id, service: evaluation.id, start, name: 'Robin Booker', email: 'robin@example.org', phone: '', note: 'SENTINEL-NOTE', tz: 'America/New_York', token: options.token };
	const first = await api.post( '/wp-json/careframe/v1/booking/book', { data: payload } );
	check( first.status() === 201, 'first booking of a slot succeeds (201)', first.status() );
	const second = await api.post( '/wp-json/careframe/v1/booking/book', { data: { ...payload, email: 'other@example.org' } } );
	check( second.status() === 409, 'second booking of the same slot is refused (409)', second.status() );
	const after2 = await state( admin.page );
	check( ! JSON.stringify( after2.tables.appointments ).includes( 'robin@example.org' ) && ! JSON.stringify( after2.tables.appointments ).includes( 'SENTINEL-NOTE' ), 'booking contact details sealed at rest' );
	const confirm = after2.mails.find( ( m ) => m.to.includes( 'robin@example.org' ) );
	check( !! confirm && confirm.attachments.some( ( a ) => a.endsWith( '.ics' ) ), 'booking confirmation sent with a calendar file' );
	check( after2.mails.every( ( m ) => ! m.message.includes( 'SENTINEL-NOTE' ) ), 'booking note never e-mailed' );

	await page.goto( BASE + '/book/', { waitUntil: 'networkidle' } );
	const widget = page.locator( '[data-fd-booking]' ).first();
	await widget.locator( '.fd-booking__choice' ).first().click();
	await widget.locator( '.fd-booking__choice' ).first().click().catch( () => {} );
	await widget.locator( '.fd-booking__time' ).first().waitFor( { timeout: 15000 } ).catch( () => {} );
	check( ( await widget.locator( '.fd-booking__time' ).count() ) > 0, 'booking widget reaches the time picker in the browser' );

	console.log( 'CRM webhook' );
	await admin.page.request.get( BASE + '/?cf_dev=crm' );
	await sleep( 1500 );
	const events = fs.existsSync( hookOut ) ? fs.readFileSync( hookOut, 'utf8' ).trim().split( '\n' ).filter( Boolean ).map( ( l ) => JSON.parse( l ) ) : [];
	const kinds = events.filter( ( e ) => e.signature_valid ).map( ( e ) => ( e.body || e ).event );
	check( ! kinds.includes( 'submission.created' ), 'new-patient inquiry stays out of the CRM (the clinic preset leaves it off)', kinds.join( ',' ) );
	check( kinds.includes( 'appointment.booked' ), 'appointment.booked delivered with a valid signature' );
	check( SENTINELS.concat( [ 'SENTINEL-NOTE' ] ).every( ( s ) => ! JSON.stringify( events ).includes( s ) ), 'CRM payloads carry no sensitive answer' );

	console.log( 'Third parties' );
	check( external.size === 0, 'no request to any third-party host during the visitor journey', [ ...external ].join( ', ' ) );

	receiver.kill();
	await browser.close();
	console.log( failures ? `\n${ failures } check(s) failed` : '\nAll checks passed' );
	process.exit( failures ? 1 : 0 );
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 2 );
} );
