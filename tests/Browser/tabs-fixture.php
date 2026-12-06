<?php
/**
 * Prints tabs inside a post-style edit form as a standalone HTML document, for the browser test.
 * Uses the real Tabs class with minimal stand-ins for the WordPress functions it calls.
 *
 * Run by tests/Browser/tabs.test.js: `php tests/Browser/tabs-fixture.php`.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

// phpcs:disable -- Test fixture with WordPress stand-ins.

namespace {
	require dirname( __DIR__, 2 ) . '/src/Admin/Tabs.php';

	function __( $s ) { return $s; }
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
	function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', $s ); }

	use Bignall\WPFoundation\Admin\Tabs;

	ob_start();
	( new Tabs( 'acme-item', 'Item sections' ) )
		->tab( 'acme-details', 'Details', static function (): void { echo '<input name="title" id="title" value="Hat">'; } )
		->tab( 'acme-prices', 'Prices', static function (): void { echo '<input name="price" id="price" value="5">'; }, badge: '1' )
		->tab( 'acme-stock', 'Stock', static function (): void { echo '<label><input type="checkbox" name="stock" id="stock" value="1"> In stock</label>'; }, attention: true )
		->warnOnLeave()
		->render();
	$tabs = ob_get_clean();

	$js  = file_get_contents( Tabs::assetPath( 'tabs.js' ) );
	$css = file_get_contents( Tabs::assetPath( 'tabs.css' ) );

	echo "<!doctype html><html><head><meta charset=\"utf-8\"><style>body{font:14px sans-serif;margin:0 20px}{$css}</style></head><body>"
		. '<form id="post" method="post" action="https://site.test/wp-admin/post.php">' . $tabs
		. '<button type="submit" id="save">Update</button>'
		. '<button type="button" id="preview" onclick="this.form.target=\'wp-preview\';this.form.requestSubmit();this.form.target=\'\';">Preview</button>'
		. '</form>'
		. "<script>{$js}</script></body></html>";
}
