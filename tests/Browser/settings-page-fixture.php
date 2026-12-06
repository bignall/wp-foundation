<?php
/**
 * Prints a settings page as a standalone HTML document, for the browser test. Uses the real
 * SettingsPage and Fields classes with minimal stand-ins for the WordPress functions they call.
 *
 * Run by tests/Browser/settings-page.test.js: `php tests/Browser/settings-page-fixture.php [saved]`.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

// phpcs:disable -- Test fixture with WordPress stand-ins.

namespace {
	const ABSPATH = __DIR__;

	$root = dirname( __DIR__, 2 ) . '/src/Settings/';
	require dirname( __DIR__, 2 ) . '/src/Admin/Tabs.php';
	require $root . 'Settings.php';
	require $root . 'Fields.php';
	require $root . 'SettingsPage.php';

	$GLOBALS['wpf_options'] = array(
		'acme_settings' => array(
			'label'     => 'Hello',
			'enabled'   => 1,
			'client_id' => 'abc.apps.example.com',
			'api_key'   => 'sk-saved',
		),
	);

	function __( $s ) { return $s; }
	function esc_html__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
	function esc_attr__( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); }
	function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_textarea( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
	function wp_kses_post( $s ) { return $s; }
	function sanitize_html_class( $s ) { return preg_replace( '/[^A-Za-z0-9_-]/', '', $s ); }
	function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $s ) ); }
	function admin_url( $p = '' ) { return 'https://site.test/wp-admin/' . $p; }
	function get_current_blog_id() { return 1; }
	function get_option( $n, $d = false ) { return $GLOBALS['wpf_options'][ $n ] ?? $d; }
	function current_user_can() { return true; }
	function wp_get_attachment_image_url() { return ''; }
	function settings_errors() {}
	function settings_fields( $group ) {
		echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />';
		echo '<input type="hidden" name="_wp_http_referer" value="/wp-admin/tools.php?page=acme-settings" />';
	}
	function submit_button( $text ) {
		echo '<input type="submit" name="submit" id="submit" class="button button-primary" value="' . esc_attr( $text ) . '" />';
	}

	use Bignall\WPFoundation\Settings\Fields;
	use Bignall\WPFoundation\Settings\Settings;
	use Bignall\WPFoundation\Settings\SettingsPage;

	$settings = new Settings( 'acme_settings', array( 'label' => '', 'enabled' => 0, 'client_id' => '', 'api_key' => '', 'mode' => 'a' ) );
	$page     = ( new SettingsPage( $settings, 'acme-settings', 'Acme Settings' ) )
		->parent( 'tools.php' )
		->tab(
			'acme-general',
			'General',
			static function ( Fields $f ): void {
				$f->text( 'label', 'Label' );
				$f->checkbox( 'enabled', 'Status', 'On' );
				for ( $i = 0; $i < 30; $i++ ) {
					$f->html( 'Filler ' . $i, static function (): void { echo 'Filler'; } );
				}
			}
		)
		->tab(
			'acme-login',
			'Sign-in',
			static function ( Fields $f ): void {
				$f->text( 'client_id', 'Client ID', guard: true );
				$f->secret( 'api_key', 'API key' );
				$f->html(
					'Make a page',
					static function (): void {
						echo '<input type="checkbox" form="other-form" name="front" id="front" value="1" />';
					}
				);
			}
		)
		->tab(
			'acme-mode',
			'Mode',
			static function ( Fields $f ): void {
				$f->radio( 'mode', 'Mode', array( 'a' => 'A', 'b' => 'B' ) );
			}
		)
		->after(
			static function (): void {
				echo '<form id="other-form" method="post" action="https://site.test/other"></form>';
			}
		);

	ob_start();
	$page->render();
	$body = ob_get_clean();

	$tabs   = file_get_contents( \Bignall\WPFoundation\Admin\Tabs::assetPath( 'tabs.js' ) );
	$js     = file_get_contents( SettingsPage::assetPath( 'settings-page.js' ) );
	$css    = file_get_contents( \Bignall\WPFoundation\Admin\Tabs::assetPath( 'tabs.css' ) ) . file_get_contents( SettingsPage::assetPath( 'settings-page.css' ) );
	$saved  = in_array( 'saved', $argv, true )
		? '<div id="setting-error-settings_updated" class="notice notice-success"><p><strong>Settings saved.</strong></p></div>'
		: '';
	$config = json_encode( $page->scriptConfig() );

	echo "<!doctype html><html><head><meta charset=\"utf-8\"><style>body{font:14px sans-serif;margin:0 20px}{$css}</style></head><body>{$saved}{$body}<script>{$tabs}</script><script>{$js}({$config});</script></body></html>";
}
