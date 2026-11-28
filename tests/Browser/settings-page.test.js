/**
 * Browser test for the tabbed settings page. Run with `npm run test:browser`.
 *
 * The page is printed by the real PHP classes (settings-page-fixture.php), so the markup and
 * the script are tested together.
 */
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { chromium } = require( 'playwright' );

const fixture = path.join( __dirname, 'settings-page-fixture.php' );
const html = ( ...args ) => execFileSync( 'php', [ fixture, ...args ], { encoding: 'utf8' } );
const URL = 'https://site.test/wp-admin/tools.php?page=acme-settings';

( async () => {
	const browser = await chromium.launch();
	const page = await browser.newPage( { viewport: { width: 1000, height: 700 } } );
	let body = html();
	let posted = null;
	await page.route( 'https://site.test/**', async ( route ) => {
		const req = route.request();
		if ( req.method() === 'POST' ) {
			posted = new URLSearchParams( req.postData() );
			return route.fulfill( { status: 200, body: '<p>saved</p>', contentType: 'text/html' } );
		}
		return route.fulfill( { status: 200, body, contentType: 'text/html' } );
	} );

	const selected = () => page.$eval( '[aria-selected=true]', ( t ) => t.getAttribute( 'aria-controls' ) );
	const visible = () => page.$$eval( '.wpf-settings__panel', ( ps ) => ps.filter( ( p ) => ! p.hidden ).map( ( p ) => p.id ) );
	const status = () => page.textContent( '.wpf-settings__status' );

	// ----- Tabs -----
	await page.goto( URL );
	assert.equal( await selected(), 'acme-general', 'first tab by default' );
	assert.deepEqual( await visible(), [ 'acme-general' ], 'one panel at a time' );

	await page.click( '#acme-login-tab' );
	assert.deepEqual( await visible(), [ 'acme-login' ] );
	assert.match( page.url(), /#acme-login$/, 'the address remembers the tab' );

	await page.focus( '#acme-login-tab' );
	await page.keyboard.press( 'ArrowRight' );
	assert.equal( await selected(), 'acme-mode', 'arrow keys move between tabs' );
	assert.equal( await page.evaluate( () => document.activeElement.id ), 'acme-mode-tab' );
	await page.keyboard.press( 'ArrowRight' );
	assert.equal( await selected(), 'acme-general', 'and wrap around' );
	await page.keyboard.press( 'End' );
	assert.equal( await selected(), 'acme-mode' );
	await page.keyboard.press( 'Home' );
	assert.equal( await selected(), 'acme-general' );

	// A link to a field inside a tab opens that tab.
	await page.goto( URL + '#acme_settings-api_key' );
	assert.equal( await selected(), 'acme-login', 'deep link opens the tab holding the field' );

	// ----- Unsaved changes -----
	await page.goto( URL );
	assert.equal( await status(), '' );
	await page.fill( '#acme_settings-label', 'Changed' );
	assert.equal( await status(), 'Unsaved changes: General' );
	assert.equal( await page.$eval( '#acme-general-tab', ( t ) => t.classList.contains( 'wpf-settings__tab--changed' ) ), true, 'tab gets a dot' );
	await page.click( '#acme-mode-tab' );
	await page.check( '#acme_settings-mode-1' );
	assert.equal( await status(), 'Unsaved changes: General, Mode' );
	await page.check( '#acme_settings-mode-0' );
	await page.click( '#acme-general-tab' );
	await page.fill( '#acme_settings-label', 'Hello' );
	assert.equal( await status(), '', 'changing back clears it' );

	// The other form's field doesn't count as a change to the settings.
	await page.click( '#acme-login-tab' );
	await page.check( '#front' );
	assert.equal( await status(), '' );

	// Leaving with unsaved changes asks first.
	await page.click( '#acme-general-tab' );
	await page.fill( '#acme_settings-label', 'Unsaved' );
	const leaving = () => page.evaluate( () => {
		const e = new Event( 'beforeunload', { cancelable: true } );
		window.dispatchEvent( e );
		return e.defaultPrevented;
	} );
	assert.equal( await leaving(), true, 'warns before leaving' );
	await page.fill( '#acme_settings-label', 'Hello' );
	assert.equal( await leaving(), false, 'but not when nothing changed' );

	// ----- Fields password managers must not fill in -----
	const p2 = await browser.newPage( { viewport: { width: 1000, height: 700 } } );
	await p2.route( 'https://site.test/**', async ( route ) => {
		const req = route.request();
		if ( req.method() === 'POST' ) {
			posted = new URLSearchParams( req.postData() );
			return route.fulfill( { status: 200, body: '<p>saved</p>', contentType: 'text/html' } );
		}
		return route.fulfill( { status: 200, body, contentType: 'text/html' } );
	} );
	await p2.goto( URL + '#acme-login' );
	const value = ( sel ) => p2.$eval( sel, ( el ) => el.value );
	assert.equal( await p2.$eval( '#acme_settings-client_id', ( el ) => el.readOnly ), true, 'read-only until used' );

	// A script fill that fires events, like LastPass.
	await p2.evaluate( () => {
		const el = document.getElementById( 'acme_settings-client_id' );
		el.value = 'me@example.com';
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	assert.equal( await value( '#acme_settings-client_id' ), 'abc.apps.example.com', 'scripted fill is put back at once' );

	// A silent fill.
	await p2.evaluate( () => {
		document.getElementById( 'acme_settings-api_key' ).value = 'hunter2';
	} );
	await p2.waitForTimeout( 600 );
	assert.equal( await value( '#acme_settings-api_key' ), '', 'silent fill is put back' );
	assert.equal( await p2.textContent( '.wpf-settings__status' ), '', 'and is not an unsaved change' );

	// Typing works.
	await p2.click( '#acme_settings-client_id' );
	assert.equal( await p2.$eval( '#acme_settings-client_id', ( el ) => el.readOnly ), false );
	await p2.keyboard.press( 'End' );
	await p2.keyboard.type( '-x' );
	assert.equal( await value( '#acme_settings-client_id' ), 'abc.apps.example.com-x', 'typing is kept' );
	assert.equal( await p2.textContent( '.wpf-settings__status' ), 'Unsaved changes: Sign-in' );
	await p2.click( '#acme_settings-api_key' );
	await p2.keyboard.type( 'sk-new' );

	// ----- Saving -----
	// A fill right before saving is put back, and Save comes back to the same tab.
	await p2.evaluate( () => {
		document.getElementById( 'acme_settings-client_id' ).value = 'me@example.com';
	} );
	await Promise.all( [ p2.waitForURL( '**/options.php' ), p2.keyboard.press( process.platform === 'darwin' ? 'Meta+s' : 'Control+s' ) ] );
	assert.equal( posted.get( 'acme_settings[client_id]' ), 'abc.apps.example.com-x', 'only what was typed is saved' );
	assert.equal( posted.get( 'acme_settings[api_key]' ), 'sk-new' );
	assert.equal( posted.get( 'front' ), null, 'fields of other forms are not sent' );
	assert.equal( posted.get( '_wp_http_referer' ), '/wp-admin/tools.php?page=acme-settings#acme-login', 'comes back to the tab' );

	// "Settings saved." is repeated in the save bar.
	body = html( 'saved' );
	await p2.goto( URL + '#acme-login' );
	assert.equal( await p2.textContent( '.wpf-settings__status' ), 'Settings saved.' );
	assert.equal( await p2.$eval( '[aria-selected=true]', ( t ) => t.id ), 'acme-login-tab' );

	// ----- Narrow screens: the chosen tab scrolls into view -----
	await p2.setViewportSize( { width: 260, height: 600 } );
	await p2.goto( URL + '#acme-mode' );
	assert.ok( await p2.$eval( '.wpf-settings__tabs', ( s ) => s.scrollLeft > 0 ), 'tab strip scrolls to the chosen tab' );

	// ----- Without JavaScript, every tab is shown -----
	const ctx = await browser.newContext( { javaScriptEnabled: false } );
	const p3 = await ctx.newPage();
	await p3.route( 'https://site.test/**', ( route ) => route.fulfill( { status: 200, body: html(), contentType: 'text/html' } ) );
	await p3.goto( URL );
	assert.equal( await p3.$$eval( '.wpf-settings__panel', ( ps ) => ps.filter( ( p ) => p.offsetHeight > 0 ).length ), 3, 'all panels show without JavaScript' );

	await browser.close();
	console.log( 'Settings page: all browser checks passed.' );
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
