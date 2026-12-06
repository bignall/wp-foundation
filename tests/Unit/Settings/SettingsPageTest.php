<?php
/**
 * Settings page tests.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Settings;

use Bignall\WPFoundation\Settings\Fields;
use Bignall\WPFoundation\Settings\Settings;
use Bignall\WPFoundation\Settings\SettingsPage;
use Bignall\WPFoundation\Tests\Unit\TestCase;
use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

final class SettingsPageTest extends TestCase {

	/**
	 * Inline scripts and styles added, by handle.
	 *
	 * @var array<string, string>
	 */
	private array $inline = array();

	/**
	 * Handles enqueued.
	 *
	 * @var list<string>
	 */
	private array $enqueued = array();

	/**
	 * Dependencies the page's script was registered with.
	 *
	 * @var list<string>
	 */
	private array $deps = array();

	private int $errorsShown = 0;

	private bool $allowed = true;

	protected function setUp(): void {
		parent::setUp();
		$this->inline      = array();
		$this->enqueued    = array();
		$this->deps        = array();
		$this->errorsShown = 0;
		$this->allowed     = true;

		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'sanitize_html_class' )->alias( static fn ( string $c ): string => (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $c ) );
		Functions\when( 'sanitize_key' )->alias( static fn ( string $k ): string => strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ) );
		Functions\when( 'admin_url' )->alias( static fn ( string $path = '' ): string => 'https://site.test/wp-admin/' . $path );
		Functions\when( 'wp_kses_post' )->returnArg();
		Functions\when( 'current_user_can' )->alias( fn (): bool => $this->allowed );
		Functions\when( 'settings_fields' )->alias(
			static function ( string $group ): void {
				echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />';
			}
		);
		Functions\when( 'submit_button' )->alias(
			static function ( string $text ): void {
				echo '<input type="submit" id="submit" value="' . esc_attr( $text ) . '" />';
			}
		);
		Functions\when( 'settings_errors' )->alias(
			function (): void {
				++$this->errorsShown;
			}
		);
		Functions\when( 'wp_json_encode' )->alias( static fn ( $data ): string => (string) json_encode( $data ) );
		Functions\when( 'wp_register_script' )->alias(
			function ( string $handle, $src, array $deps ): bool {
				$this->deps = $deps;
				return true;
			}
		);
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_script_is' )->justReturn( false );
		Functions\when( 'wp_enqueue_script' )->alias(
			function ( string $handle ): void {
				$this->enqueued[] = 'script:' . $handle;
			}
		);
		Functions\when( 'wp_enqueue_style' )->alias(
			function ( string $handle ): void {
				$this->enqueued[] = 'style:' . $handle;
			}
		);
		Functions\when( 'wp_enqueue_media' )->alias(
			function (): void {
				$this->enqueued[] = 'media';
			}
		);
		Functions\when( 'wp_add_inline_script' )->alias(
			function ( string $handle, string $code ): bool {
				$this->inline[ 'script:' . $handle ] = $code;
				return true;
			}
		);
		Functions\when( 'wp_add_inline_style' )->alias(
			function ( string $handle, string $code ): bool {
				$this->inline[ 'style:' . $handle ] = $code;
				return true;
			}
		);
	}

	private function page(): SettingsPage {
		$settings = new Settings(
			'acme_settings',
			array(
				'label'  => 'Hello',
				'accent' => '',
			)
		);
		return ( new SettingsPage( $settings, 'acme-settings', 'Acme Settings' ) )
			->tab(
				'acme-general',
				'General',
				static function ( Fields $f ): void {
					$f->text( 'label', 'Label' );
				}
			)
			->tab(
				'acme look',
				'Look',
				static function ( Fields $f ): void {
					$f->color( 'accent', 'Accent' );
				},
				'How it looks'
			);
	}

	private function render( SettingsPage $page ): string {
		ob_start();
		$page->render();
		return (string) ob_get_clean();
	}

	public function test_prints_tabs_panels_and_one_form(): void {
		$html = $this->render( $this->page() );

		self::assertStringContainsString( '<h1>Acme Settings</h1>', $html );
		self::assertSame( 1, substr_count( $html, '<form ' ) );
		self::assertStringContainsString( 'action="https://site.test/wp-admin/options.php" id="acme_settings-form" class="wpf-settings"', $html );
		self::assertStringContainsString( 'name="option_page" value="acme_settings"', $html );
		self::assertStringContainsString( 'role="tablist"', $html );
		self::assertStringContainsString( '<div class="wpf-tabs" id="acme_settings-tabs" data-wpf-tabs data-wpf-tabs-warn>', $html, 'The tabs are Tabs, and leaving with changes asks first.' );
		self::assertStringContainsString( '<a class="wpf-tabs__tab" role="tab" id="acme-general-tab" href="#acme-general" aria-controls="acme-general"><span class="wpf-tabs__label">General</span>', $html );
		self::assertStringContainsString( 'href="#acmelook"', $html, 'Ids are made safe.' );
		self::assertStringContainsString( '<section class="wpf-tabs__panel" id="acmelook" data-wpf-label="Look" role="tabpanel" aria-labelledby="acmelook-tab"><h2 class="wpf-settings__title">How it looks</h2>', $html );
		self::assertStringContainsString( 'name="acme_settings[label]"', $html );
		self::assertStringContainsString( 'name="acme_settings[accent]"', $html );
		self::assertSame( 1, substr_count( $html, 'type="submit"' ), 'One Save button for every tab.' );
		self::assertStringContainsString( 'class="wpf-settings__status" aria-live="polite"', $html );
		self::assertMatchesRegularExpression( '#<div class="wpf-tabs__frame">.*<div class="wpf-settings__bar">.*</div></div></div></form>#s', $html, 'The save bar is inside the frame.' );
	}

	public function test_a_single_tab_has_no_tab_strip(): void {
		$page = ( new SettingsPage( new Settings( 'acme_settings', array( 'label' => '' ) ), 'acme', 'Acme' ) )
			->tab(
				'main',
				'Main',
				static function ( Fields $f ): void {
					$f->text( 'label', 'Label' );
				}
			);
		$html = $this->render( $page );

		self::assertStringNotContainsString( 'role="tablist"', $html );
		self::assertStringNotContainsString( 'role="tabpanel"', $html );
		self::assertStringContainsString( 'wpf-settings--single', $html );
	}

	public function test_saved_notice_only_where_wordpress_does_not_print_it(): void {
		$this->render( $this->page() );
		self::assertSame( 0, $this->errorsShown, 'Pages under Settings get the notice from WordPress.' );

		$this->render( $this->page()->parent( 'edit.php?post_type=acme_item' ) );
		self::assertSame( 1, $this->errorsShown );

		$this->render( $this->page()->topLevel() );
		self::assertSame( 2, $this->errorsShown );
	}

	public function test_content_before_and_after_the_form(): void {
		$page = $this->page()
			->before(
				static function ( SettingsPage $page ): void {
					echo '<div class="checklist">' . esc_html( $page->slug() ) . '</div>';
				}
			)
			->after(
				static function (): void {
					echo '<form id="acme-make-page"></form>';
				}
			);
		$html = $this->render( $page );

		self::assertLessThan( strpos( $html, '<form method="post"' ), strpos( $html, '<div class="checklist">acme-settings</div>' ) );
		self::assertGreaterThan( strpos( $html, '</form>' ), strpos( $html, '<form id="acme-make-page">' ) );
	}

	public function test_urls(): void {
		$page = $this->page();
		self::assertSame( 'https://site.test/wp-admin/options-general.php?page=acme-settings', $page->url() );
		self::assertSame( 'https://site.test/wp-admin/options-general.php?page=acme-settings#acme-general', $page->url( 'acme-general' ) );
		self::assertSame( 'https://site.test/wp-admin/edit.php?post_type=acme_item&page=acme-settings', $page->parent( 'edit.php?post_type=acme_item' )->url() );
		self::assertSame( 'https://site.test/wp-admin/admin.php?page=acme-settings', $page->topLevel()->url() );
	}

	public function test_registers_the_menu_and_the_save_capability(): void {
		$page = $this->page()->capability( 'manage_acme' );
		Actions\expectAdded( 'admin_menu' )->once()->with( array( $page, 'addMenu' ) );
		Filters\expectAdded( 'option_page_capability_acme_settings' )->once()->with( array( $page, 'capabilityName' ) );
		$page->register();

		self::assertSame( 'manage_acme', $page->capabilityName() );
	}

	public function test_adds_a_submenu_page_and_builds_it_before_the_header(): void {
		$page = $this->page()->parent( 'tools.php', 'Acme' );
		Functions\expect( 'add_submenu_page' )
			->once()
			->with( 'tools.php', 'Acme Settings', 'Acme', 'manage_options', 'acme-settings', array( $page, 'render' ) )
			->andReturn( 'tools_page_acme-settings' );
		Actions\expectAdded( 'load-tools_page_acme-settings' )->once()->with( array( $page, 'load' ) );

		$page->addMenu();
		self::assertSame( 'tools_page_acme-settings', $page->hook() );
	}

	public function test_top_level_menu(): void {
		$page = $this->page()->topLevel( 'Acme', 'dashicons-admin-generic', 58 );
		Functions\expect( 'add_menu_page' )
			->once()
			->with( 'Acme Settings', 'Acme', 'manage_options', 'acme-settings', array( $page, 'render' ), 'dashicons-admin-generic', 58.0 )
			->andReturn( 'toplevel_page_acme-settings' );

		$page->addMenu();
		self::assertSame( 'toplevel_page_acme-settings', $page->hook() );
	}

	public function test_loads_only_the_scripts_the_fields_need(): void {
		$page = $this->page();
		Actions\expectAdded( 'admin_enqueue_scripts' )->once();
		ob_start();
		$page->load();
		self::assertSame( '', ob_get_clean(), 'The body is kept for render().' );

		$page->enqueue();
		self::assertContains( 'style:wp-color-picker', $this->enqueued );
		self::assertNotContains( 'media', $this->enqueued );
		self::assertCount( 3, $this->deps );
		self::assertStringStartsWith( 'wpf-tabs-', $this->deps[0], 'The page script runs after the tabs script.' );
		self::assertSame( array( 'jquery', 'wp-color-picker' ), array_slice( $this->deps, 1 ) );
		self::assertContains( 'script:' . $this->deps[0], $this->enqueued );

		$script = $this->inline['script:wpf-settings-acme-settings'];
		self::assertStringStartsWith( '/**', $script );
		self::assertStringEndsWith( '"}});', $script );
		self::assertStringContainsString( '({"form":"acme_settings-form","tabs":"acme_settings-tabs","strings":{"unsaved":"Unsaved changes: %s"', $script );
		self::assertStringContainsString( '.wpf-settings__bar', $this->inline['style:wpf-settings-acme-settings'] );

		self::assertSame( 1, substr_count( $this->render( $page ), '<form ' ), 'Printed once, from the kept body.' );
	}

	public function test_no_color_picker_without_color_fields(): void {
		$page = ( new SettingsPage( new Settings( 'acme_settings', array( 'logo' => 0 ) ), 'acme', 'Acme' ) )
			->tab(
				'main',
				'Main',
				static function ( Fields $f ): void {
					$f->media( 'logo', 'Logo' );
				}
			);
		Functions\when( 'wp_get_attachment_image_url' )->justReturn( '' );
		ob_start();
		$page->load();
		ob_end_clean();
		$page->enqueue();

		self::assertNotContains( 'style:wp-color-picker', $this->enqueued );
		self::assertContains( 'media', $this->enqueued );
		self::assertCount( 1, $this->deps, 'Only the tabs script.' );
	}

	public function test_nothing_for_users_without_the_capability(): void {
		$this->allowed = false;
		$page          = $this->page();
		Actions\expectAdded( 'admin_enqueue_scripts' )->never();
		$page->load();

		Functions\expect( 'wp_die' )->once()->andReturnUsing(
			static function (): void {
				throw new \RuntimeException( 'died' );
			}
		);
		$this->expectExceptionMessage( 'died' );
		$page->render();
	}

	public function test_assets_ship_under_src(): void {
		self::assertFileExists( SettingsPage::assetPath( 'settings-page.js' ) );
		self::assertFileExists( SettingsPage::assetPath( 'settings-page.css' ) );
		self::assertStringContainsString( '/src/Settings/assets/', SettingsPage::assetPath( 'settings-page.js' ) );
	}
}
