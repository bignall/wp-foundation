/**
 * Browser test for Tabs in a post-style edit form. Run with `npm run test:browser`.
 *
 * The page is printed by the real PHP class (tabs-fixture.php). Saving answers with the edit
 * screen at a new address without the #anchor, as a post's Update redirect does. (Playwright
 * can't fake a redirect for a form post, so the page comes back at the form's address.)
 */
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { chromium } = require( 'playwright' );

const fixture = path.join( __dirname, 'tabs-fixture.php' );
const body = execFileSync( 'php', [ fixture ], { encoding: 'utf8' } );
const EDIT = 'https://site.test/wp-admin/post.php?post=7&action=edit';

( async () => {
	const browser = await chromium.launch();
	const page = await browser.newPage( { viewport: { width: 1000, height: 700 } } );
	let posts = 0;
	await page.route( 'https://site.test/**', async ( route ) => {
		const req = route.request();
		if ( req.method() === 'POST' ) {
			posts++;
			return route.fulfill( { status: 200, body, contentType: 'text/html' } );
		}
		return route.fulfill( { status: 200, body, contentType: 'text/html' } );
	} );
	const selected = () => page.$eval( '[aria-selected=true]', ( t ) => t.getAttribute( 'aria-controls' ) );
	const leaving = () => page.evaluate( () => {
		const e = new Event( 'beforeunload', { cancelable: true } );
		window.dispatchEvent( e );
		return e.defaultPrevented;
	} );

	// ----- Badges and marks -----
	await page.goto( EDIT );
	assert.equal( await selected(), 'acme-details' );
	assert.equal( await page.textContent( '#acme-prices-tab .wpf-tabs__badge' ), '1' );
	assert.equal( await page.isVisible( '#acme-prices-tab .wpf-tabs__badge' ), true );
	assert.equal( await page.isVisible( '#acme-details-tab .wpf-tabs__badge' ), false, 'an empty badge is hidden' );
	assert.equal( await page.isVisible( '#acme-stock-tab .wpf-tabs__attention' ), true, 'needs-attention mark' );
	assert.equal( await page.isVisible( '#acme-details-tab .wpf-tabs__attention' ), false );

	// ----- Events -----
	await page.evaluate( () => {
		window.shown = [];
		window.changes = [];
		const box = document.getElementById( 'acme-item' );
		box.addEventListener( 'wpf-tabs:show', ( e ) => window.shown.push( e.detail.id ) );
		box.addEventListener( 'wpf-tabs:change', ( e ) => window.changes.push( e.detail.changed.join( ',' ) ) );
	} );
	await page.click( '#acme-prices-tab' );
	await page.evaluate( () => document.getElementById( 'acme-item' ).dispatchEvent( new CustomEvent( 'wpf-tabs:open', { detail: { id: 'acme-stock' } } ) ) );
	assert.equal( await selected(), 'acme-stock', 'wpf-tabs:open opens a tab' );
	assert.deepEqual( await page.evaluate( () => window.shown ), [ 'acme-prices', 'acme-stock' ], 'wpf-tabs:show for each switch' );

	await page.check( '#stock' );
	assert.equal( await page.evaluate( () => window.changes.pop() ), 'Stock', 'wpf-tabs:change lists changed tabs' );
	assert.equal( await page.$eval( '#acme-stock-tab', ( t ) => t.classList.contains( 'wpf-tabs__tab--changed' ) ), true );

	// A script changes a field silently, then asks for a check; then resets.
	await page.evaluate( () => {
		document.getElementById( 'title' ).value = 'Cap';
		document.getElementById( 'acme-item' ).dispatchEvent( new CustomEvent( 'wpf-tabs:check' ) );
	} );
	assert.equal( await page.evaluate( () => window.changes.pop() ), 'Details,Stock' );
	await page.evaluate( () => document.getElementById( 'acme-item' ).dispatchEvent( new CustomEvent( 'wpf-tabs:reset' ) ) );
	assert.equal( await page.evaluate( () => window.changes.pop() ), '', 'wpf-tabs:reset counts things as they are now' );
	assert.equal( await leaving(), false );

	// ----- Leaving asks first; a preview doesn't count as saving -----
	await page.uncheck( '#stock' );
	assert.equal( await leaving(), true, 'warns before leaving with changes' );
	const popup = page.waitForEvent( 'popup' ).catch( () => null );
	await page.click( '#preview' );
	await popup;
	assert.equal( await leaving(), true, 'still warns after a preview' );

	// ----- Saving comes back to the same tab, though the redirect drops the #anchor -----
	await Promise.all( [ page.waitForURL( 'https://site.test/wp-admin/post.php' ), page.click( '#save' ) ] );
	assert.equal( posts, 1, 'the preview went to another window; this is the one save' );
	assert.equal( await selected(), 'acme-stock', 'back on the tab you saved from' );
	await page.waitForURL( /post\.php#acme-stock$/ );

	// Only once: opening the screen again later starts at the first tab.
	await page.goto( EDIT );
	assert.equal( await selected(), 'acme-details' );

	// A deep link to a field opens its tab.
	await page.goto( EDIT + '#price' );
	assert.equal( await selected(), 'acme-prices' );

	await browser.close();
	console.log( 'Tabs: all browser checks passed.' );
} )().catch( ( e ) => {
	console.error( e );
	process.exit( 1 );
} );
