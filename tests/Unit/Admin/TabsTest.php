<?php
/**
 * Tabs tests.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Admin;

use Bignall\WPFoundation\Admin\Tabs;
use Bignall\WPFoundation\Tests\Unit\TestCase;
use Brain\Monkey\Functions;

final class TabsTest extends TestCase {

	/**
	 * Inline code added, by "script:handle" or "style:handle".
	 *
	 * @var array<string, list<string>>
	 */
	private array $inline = array();

	/**
	 * Registered script handles.
	 *
	 * @var list<string>
	 */
	private array $registered = array();

	protected function setUp(): void {
		parent::setUp();
		$this->inline     = array();
		$this->registered = array();
		Functions\when( 'sanitize_html_class' )->alias( static fn ( string $c ): string => (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $c ) );
		Functions\when( 'wp_script_is' )->alias( fn ( string $handle ): bool => in_array( $handle, $this->registered, true ) );
		Functions\when( 'wp_register_script' )->alias(
			function ( string $handle ): bool {
				$this->registered[] = $handle;
				return true;
			}
		);
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_add_inline_script' )->alias(
			function ( string $handle, string $code ): bool {
				$this->inline[ 'script:' . $handle ][] = $code;
				return true;
			}
		);
		Functions\when( 'wp_add_inline_style' )->alias(
			function ( string $handle, string $code ): bool {
				$this->inline[ 'style:' . $handle ][] = $code;
				return true;
			}
		);
	}

	private function html( Tabs $tabs ): string {
		ob_start();
		$tabs->render();
		return (string) ob_get_clean();
	}

	private function tabs(): Tabs {
		return ( new Tabs( 'acme-item', 'Item sections' ) )
			->tab(
				'acme-details',
				'Details',
				static function (): void {
					echo '<input name="title">';
				}
			)
			->tab(
				'acme prices',
				'Prices',
				static function (): void {
					echo '<input name="price">';
				},
				badge: '3'
			)
			->tab( 'acme-stock', 'Stock & <b>more</b>', static function (): void {}, attention: true );
	}

	public function test_prints_a_strip_and_panels(): void {
		$html = $this->html( $this->tabs() );

		self::assertStringStartsWith( '<div class="wpf-tabs" id="acme-item" data-wpf-tabs>', $html );
		self::assertStringContainsString( '<nav class="wpf-tabs__strip" role="tablist" aria-label="Item sections">', $html );
		self::assertStringContainsString( '<a class="wpf-tabs__tab" role="tab" id="acme-details-tab" href="#acme-details" aria-controls="acme-details"><span class="wpf-tabs__label">Details</span><span class="wpf-tabs__badge"></span>', $html );
		self::assertStringContainsString( 'href="#acmeprices"', $html, 'Ids are made safe.' );
		self::assertStringContainsString( '<span class="wpf-tabs__badge">3</span>', $html );
		self::assertStringContainsString( '<a class="wpf-tabs__tab wpf-tabs__tab--attention" role="tab" id="acme-stock-tab"', $html );
		self::assertStringContainsString( 'Stock &amp; &lt;b&gt;more&lt;/b&gt;', $html, 'Labels are escaped.' );
		self::assertStringContainsString( '<section class="wpf-tabs__panel" id="acme-details" data-wpf-label="Details" role="tabpanel" aria-labelledby="acme-details-tab"><input name="title"></section>', $html );
		self::assertStringEndsWith( '</section></div></div>', $html );
		self::assertSame( array( 'acme-details', 'acmeprices', 'acme-stock' ), $this->tabs()->ids() );
	}

	public function test_footer_goes_inside_the_frame_and_leave_warning_is_opt_in(): void {
		$html = $this->html(
			$this->tabs()->warnOnLeave()->footer(
				static function (): void {
					echo '<div class="bar">Save</div>';
				}
			)
		);
		self::assertStringStartsWith( '<div class="wpf-tabs" id="acme-item" data-wpf-tabs data-wpf-tabs-warn>', $html );
		self::assertStringEndsWith( '</section><div class="bar">Save</div></div></div>', $html );
	}

	public function test_a_single_tab_has_no_strip(): void {
		$html = $this->html( ( new Tabs( 'one' ) )->tab( 'only', 'Only', static function (): void {} ) );
		self::assertStringContainsString( 'class="wpf-tabs wpf-tabs--single"', $html );
		self::assertStringNotContainsString( 'role="tablist"', $html );
		self::assertStringNotContainsString( 'role="tabpanel"', $html );
		self::assertStringContainsString( 'data-wpf-label="Only"', $html, 'Still labelled, for the list of changed tabs.' );
	}

	public function test_default_strip_label(): void {
		self::assertStringContainsString( 'aria-label="Sections"', $this->html( ( new Tabs( 'x' ) )->tab( 'a', 'A', 'time' )->tab( 'b', 'B', 'time' ) ) );
	}

	public function test_enqueue_adds_the_code_once(): void {
		$handle = Tabs::enqueue();
		self::assertMatchesRegularExpression( '/^wpf-tabs-[0-9a-f]{10}$/', $handle );
		self::assertSame( $handle, Tabs::enqueue() );
		self::assertCount( 1, $this->inline[ 'script:' . $handle ], 'A second call adds nothing more.' );
		self::assertStringContainsString( 'data-wpf-tabs-ready', $this->inline[ 'script:' . $handle ][0] );
		self::assertStringContainsString( '.wpf-tabs__tab', $this->inline[ 'style:' . $handle ][0] );
	}

	public function test_assets_ship_under_src(): void {
		self::assertFileExists( Tabs::assetPath( 'tabs.js' ) );
		self::assertFileExists( Tabs::assetPath( 'tabs.css' ) );
		self::assertStringContainsString( '/src/Admin/assets/', Tabs::assetPath( 'tabs.js' ) );
	}
}
