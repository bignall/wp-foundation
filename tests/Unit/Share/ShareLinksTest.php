<?php
/**
 * Share links and share tags tests.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Share;

use Bignall\WPFoundation\Share\Icons;
use Bignall\WPFoundation\Share\ShareLinks;
use Bignall\WPFoundation\Share\ShareTags;
use Bignall\WPFoundation\Tests\Unit\TestCase;
use Brain\Monkey\Functions;

final class ShareLinksTest extends TestCase {

	/** @var list<string> */
	private array $enqueued = array();

	protected function setUp(): void {
		parent::setUp();
		ShareLinks::reset();
		$this->enqueued = array();
		Functions\when( 'wp_strip_all_tags' )->alias( static fn ( string $s ): string => strip_tags( $s ) );
		Functions\when( 'wp_style_is' )->justReturn( false );
		Functions\when( 'wp_script_is' )->justReturn( false );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_register_script' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_script' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->alias(
			function ( string $h ): void {
				$this->enqueued[] = 'style:' . $h;
			}
		);
		Functions\when( 'wp_enqueue_script' )->alias(
			function ( string $h ): void {
				$this->enqueued[] = 'script:' . $h;
			}
		);
		Functions\when( 'get_bloginfo' )->justReturn( 'Acme &amp; Co' );
	}

	public function test_urls_are_encoded(): void {
		$urls = ShareLinks::urls( 'https://site.test/a-b/?x=1', 'Hello & goodbye', 'https://site.test/i.jpg' );
		$this->assertSame( 'https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fsite.test%2Fa-b%2F%3Fx%3D1', $urls['facebook'][1] );
		$this->assertStringContainsString( 'text=Hello%20%26%20goodbye&url=', $urls['x'][1] );
		$this->assertStringContainsString( '&media=https%3A%2F%2Fsite.test%2Fi.jpg', $urls['pinterest'][1] );
		$this->assertStringStartsWith( 'mailto:?subject=Hello%20%26%20goodbye', $urls['email'][1] );
		$this->assertSame( ShareLinks::NETWORKS, array_keys( $urls ) );
	}

	public function test_render_shows_chosen_networks_in_order(): void {
		$html = ( new ShareLinks() )->networks( array( 'bluesky', 'facebook', 'nope' ) )->label( 'Share this' )->render( 'https://site.test/p/', '<b>Post</b>' );
		$this->assertStringContainsString( '<span class="wpf-share__label">Share this</span>', $html );
		$this->assertLessThan( strpos( $html, 'wpf-share__link--facebook' ), strpos( $html, 'wpf-share__link--bluesky' ) );
		$this->assertStringNotContainsString( 'nope', $html );
		$this->assertStringNotContainsString( 'wpf-share__link--x', $html );
		$this->assertStringContainsString( 'data-wpf-share-title="Post"', $html );
		$this->assertStringContainsString( 'target="_blank" rel="noopener noreferrer"', $html );
		$this->assertStringContainsString( 'data-wpf-copy', $html );
		$this->assertSame( array( 'style:wpf-share', 'script:wpf-share' ), $this->enqueued );
	}

	public function test_email_opens_in_place_and_text_mode_has_no_icons(): void {
		$html = ( new ShareLinks() )->networks( array( 'email' ) )->icons( false )->copyLink( false )->nativeShare( false )->render( 'https://site.test/p/', 'Post' );
		$this->assertStringNotContainsString( 'target="_blank"', $html );
		$this->assertStringNotContainsString( '<svg', $html );
		$this->assertStringNotContainsString( 'data-wpf-copy', $html );
		$this->assertStringContainsString( '>Email</a>', $html );
	}

	public function test_network_without_icon_keeps_its_text(): void {
		$html = ( new ShareLinks() )->networks( array( 'reddit' ) )->render( 'https://site.test/p/', 'Post' );
		$this->assertStringContainsString( '>Reddit<span class="screen-reader-text">', $html );
	}

	public function test_empty_url_renders_nothing(): void {
		$this->assertSame( '', ( new ShareLinks() )->render( '', 'Post' ) );
	}

	public function test_icons(): void {
		$this->assertTrue( Icons::has( 'bluesky' ) );
		$this->assertFalse( Icons::has( 'reddit' ) );
		$this->assertStringContainsString( 'fill="currentColor"', Icons::svg( 'facebook' ) );
		$this->assertStringContainsString( 'stroke="currentColor"', Icons::svg( 'heart', 'x', 16 ) );
		$this->assertSame( '', Icons::svg( 'nope' ) );
	}

	public function test_share_tags_print_and_step_aside_for_seo_plugins(): void {
		$tags = new ShareTags(
			static fn (): array => array(
				'title'       => 'A <em>post</em>',
				'description' => 'About it',
				'url'         => 'https://site.test/p/',
				'type'        => 'article',
				'image'       => array(
					'url'    => 'https://site.test/i.jpg',
					'width'  => 1200,
					'height' => 630,
				),
			),
			'Acme'
		);
		ob_start();
		$tags->print();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<!-- Acme share tags -->', $html );
		$this->assertStringContainsString( '<meta property="og:title" content="A post" />', $html );
		$this->assertStringContainsString( '<meta property="og:site_name" content="Acme &amp; Co" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:card" content="summary_large_image" />', $html );
		$this->assertStringContainsString( '<meta property="og:image:width" content="1200" />', $html );
		$this->assertSame( 'https://site.test/i.jpg', $tags->imageUrl( '' ) );
		$this->assertSame( 'https://seo.test/own.jpg', $tags->imageUrl( 'https://seo.test/own.jpg' ) );

		Functions\when( 'apply_filters' )->alias( static fn ( string $hook, $value ) => 'wp_foundation_seo_plugin' === $hook ? 'Other SEO' : $value );
		ob_start();
		$tags->print();
		$this->assertSame( '', (string) ob_get_clean() );
	}

	public function test_share_tags_print_nothing_without_data(): void {
		$tags = new ShareTags( static fn () => null );
		ob_start();
		$tags->print();
		$this->assertSame( '', (string) ob_get_clean() );
		$this->assertNull( $tags->data() );
	}
}
