<?php
/**
 * Support box and registration tests.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Support;

use Bignall\WPFoundation\Plugin;
use Bignall\WPFoundation\Settings\Settings;
use Bignall\WPFoundation\Settings\SettingsPage;
use Bignall\WPFoundation\Support\Handlers\RemoteRegistrationHandler;
use Bignall\WPFoundation\Support\Registration;
use Bignall\WPFoundation\Support\RegistrationHandler;
use Bignall\WPFoundation\Support\Support;
use Bignall\WPFoundation\Tests\Unit\TestCase;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

final class SupportTest extends TestCase {

	/**
	 * User meta, by user id and key.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $userMeta = array();

	protected function setUp(): void {
		parent::setUp();
		$this->userMeta = array();

		Functions\when( 'sanitize_key' )->alias( static fn ( string $k ): string => strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ) );
		Functions\when( 'sanitize_email' )->alias( static fn ( string $s ): string => trim( $s ) );
		Functions\when( 'is_email' )->alias( static fn ( string $s ) => false !== filter_var( $s, FILTER_VALIDATE_EMAIL ) ? $s : false );
		Functions\when( 'sanitize_text_field' )->alias( static fn ( string $s ): string => trim( strip_tags( $s ) ) );
		Functions\when( 'sanitize_html_class' )->returnArg();
		Functions\when( 'home_url' )->justReturn( 'https://example.com' );
		Functions\when( 'get_locale' )->justReturn( 'en_GB' );
		Functions\when( 'get_current_user_id' )->justReturn( 7 );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'admin_url' )->alias( static fn ( string $path = '' ): string => 'https://example.com/wp-admin/' . $path );
		Functions\when( 'wp_nonce_url' )->alias( static fn ( string $url ): string => $url . '&_wpnonce=abc' );
		Functions\when( 'wp_nonce_field' )->justReturn( '<input type="hidden" name="_wpnonce" value="abc">' );
		Functions\when( 'add_query_arg' )->alias( static fn ( string $key, string $value, string $url ): string => $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $key . '=' . $value );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'get_user_meta' )->alias( fn ( int $id, string $key ) => $this->userMeta[ $id ][ $key ] ?? '' );
		Functions\when( 'update_user_meta' )->alias(
			function ( int $id, string $key, $value ): bool {
				$this->userMeta[ $id ][ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'delete_user_meta' )->alias(
			function ( int $id, string $key ): bool {
				unset( $this->userMeta[ $id ][ $key ] );
				return true;
			}
		);
		Functions\when( 'get_file_data' )->alias(
			fn ( string $file, array $headers ): array => array_key_exists( 'Name', $headers ) ? array( 'Name' => 'Acme Bookings' ) : array( 'Version' => $this->headerVersion )
		);
	}

	private function handler( bool $result = true ): RecordingHandler {
		return new RecordingHandler( $result );
	}

	private function support( ?RegistrationHandler $handler = null ): Support {
		$support = Support::make( 'https://example.com/support/' )->author( 'Acme' );
		return null === $handler ? $support : $support->registration( $handler, array( 'Priority support' ), 'https://example.com/privacy/' );
	}

	public function test_valid_registration_is_sent_stored_and_announced(): void {
		$handler = $this->handler();
		$plugin  = $this->plugin();
		Actions\expectDone( 'acme_bookings_registered' )->once();

		$ok = $this->support( $handler )->process(
			$plugin,
			array(
				'name'  => ' Rosa <b>B</b> ',
				'email' => 'rosa@example.com',
			)
		);

		self::assertTrue( $ok );
		self::assertCount( 1, $handler->sent );
		$sent = $handler->sent[0];
		self::assertSame( 'rosa@example.com', $sent->email );
		self::assertSame( 'Rosa B', $sent->name );
		self::assertFalse( $sent->marketing, 'Marketing consent is never assumed.' );
		self::assertSame( 'acme-bookings', $sent->plugin );
		self::assertSame( 'https://example.com', $sent->siteUrl );

		$stored = $this->support( $handler )->registered( $plugin );
		self::assertNotNull( $stored );
		self::assertSame( 'rosa@example.com', $stored['email'] );
		self::assertSame( 'success', $plugin->notices()->pending()[0]['type'] );
	}

	public function test_marketing_needs_the_box_ticked(): void {
		$handler = $this->handler();
		$this->support( $handler )->process(
			$this->plugin(),
			array(
				'email'     => 'rosa@example.com',
				'marketing' => '1',
			)
		);

		self::assertTrue( $handler->sent[0]->marketing );
	}

	public function test_invalid_email_sends_and_stores_nothing(): void {
		$handler = $this->handler();
		$plugin  = $this->plugin();

		self::assertFalse( $this->support( $handler )->process( $plugin, array( 'email' => 'not an email' ) ) );
		self::assertFalse( $this->support( $handler )->process( $plugin, array() ) );
		self::assertSame( array(), $handler->sent );
		self::assertNull( $this->support( $handler )->registered( $plugin ) );
		self::assertSame( 'error', $plugin->notices()->pending()[0]['type'] );
	}

	public function test_failed_or_throwing_delivery_stores_nothing(): void {
		$plugin = $this->plugin();

		self::assertFalse( $this->support( $this->handler( false ) )->process( $plugin, array( 'email' => 'rosa@example.com' ) ) );
		self::assertFalse( $this->support( new ThrowingHandler() )->process( $plugin, array( 'email' => 'rosa@example.com' ) ) );
		self::assertNull( $this->support()->registered( $plugin ) );
	}

	public function test_without_registration_nothing_is_processed(): void {
		self::assertFalse( $this->support()->process( $this->plugin(), array( 'email' => 'rosa@example.com' ) ) );
	}

	public function test_a_group_shares_one_registration_between_plugins(): void {
		$first            = $this->plugin();
		$this->pluginFile = '/var/www/wp-content/plugins/acme-extras/acme-extras.php';
		$second           = $this->plugin();

		$this->support( $this->handler() )->group( 'Acme' )->process( $first, array( 'email' => 'rosa@example.com' ) );

		self::assertNotNull( $this->support()->group( 'Acme' )->registered( $second ) );
		self::assertNull( $this->support()->registered( $second ), 'Without a group each plugin keeps its own.' );
		self::assertSame( 'wp_foundation_registration_acme', $this->support()->group( 'Acme' )->optionName( $second ) );
	}

	public function test_form_has_unticked_consent_and_says_what_is_sent(): void {
		$html = $this->support( $this->handler() )->render( $this->plugin() );

		self::assertStringContainsString( 'Acme Bookings is free', $html );
		self::assertStringContainsString( 'name="wpf_support[email]"', $html );
		self::assertMatchesRegularExpression( '/<input type="checkbox" name="wpf_support\[marketing\]" value="1">/', $html, 'The marketing box starts unticked.' );
		self::assertStringContainsString( 'sends your name, email address, site address', $html );
		self::assertStringContainsString( 'https://example.com/privacy/', $html );
		self::assertStringContainsString( 'Priority support', $html );
		self::assertStringContainsString( 'https://example.com/support/?plugin=acme-bookings', $html );
		self::assertStringContainsString( 'action=acme_bookings_support_dismiss', $html );
	}

	public function test_registered_users_see_thanks_instead_of_the_form(): void {
		$plugin = $this->plugin();
		$this->support( $this->handler() )->process(
			$plugin,
			array(
				'name'  => 'Rosa',
				'email' => 'rosa@example.com',
			)
		);

		$html = $this->support( $this->handler() )->render( $plugin );

		self::assertStringContainsString( 'Thanks for registering, Rosa.', $html );
		self::assertStringNotContainsString( 'wpf_support[email]', $html );
		self::assertStringContainsString( 'Support development', $html );
		self::assertStringContainsString( 'action=acme_bookings_support_forget&_wpnonce=abc', $html, 'Offers to register with a different email.' );

		$this->support( $this->handler() )->forget( $plugin );
		self::assertStringContainsString( 'wpf_support[email]', $this->support( $this->handler() )->render( $plugin ), 'Forgetting brings the form back.' );
	}

	public function test_with_email_confirmation_the_box_says_to_confirm(): void {
		$plugin  = $this->plugin();
		$support = Support::make( 'https://example.com/support/' )->registration( $this->handler(), confirmByEmail: true );
		$support->process( $plugin, array( 'email' => 'rosa@example.com' ) );

		self::assertStringContainsString( 'click the link in the email just sent to rosa@example.com', $plugin->notices()->pending()[0]['message'] );
		self::assertStringContainsString( 'confirm your registration with the link emailed to rosa@example.com', $support->render( $plugin ) );

		$plain = $this->plugin();
		$this->support( $this->handler() )->process( $plain, array( 'email' => 'rosa@example.com' ) );
		$pending = $plain->notices()->pending();
		self::assertSame( 'Thanks for registering!', end( $pending )['message'] );
		self::assertStringNotContainsString( 'confirm your registration', $this->support( $this->handler() )->render( $plain ) );
	}

	public function test_support_only_box_has_no_form(): void {
		$html = $this->support()->render( $this->plugin() );

		self::assertStringNotContainsString( '<form', $html );
		self::assertStringContainsString( 'Support development', $html );
	}

	public function test_shows_only_on_own_screens_until_hidden(): void {
		$plugin  = $this->plugin();
		$support = $this->support()->screens( 'acme_page_tools' );

		self::assertTrue( $support->shouldShow( $plugin, 'acme_page_tools' ) );
		self::assertFalse( $support->shouldShow( $plugin, 'dashboard' ) );
		self::assertFalse( $support->shouldShow( $plugin, '' ) );

		$support->dismiss( $plugin, 7 );
		self::assertFalse( $support->shouldShow( $plugin, 'acme_page_tools' ) );
	}

	public function test_hidden_from_users_without_the_capability(): void {
		Functions\when( 'current_user_can' )->justReturn( false );

		self::assertFalse( $this->support()->screens( 'acme_page_tools' )->shouldShow( $this->plugin(), 'acme_page_tools' ) );
	}

	public function test_settings_pages_count_as_own_screens(): void {
		Functions\when( 'add_submenu_page' )->justReturn( 'settings_page_acme' );
		Functions\when( 'add_action' )->justReturn( true );
		$page = new SettingsPage( new Settings( 'acme_settings', array() ), 'acme', 'Acme' );
		$page->addMenu();
		$plugin = $this->plugin()->settingsPage( $page );

		self::assertTrue( $this->support()->isOwnScreen( $plugin, 'settings_page_acme' ) );
	}

	public function test_footer_links_to_support_and_review(): void {
		$footer = $this->support()->footerText( $this->plugin() );

		self::assertStringContainsString( 'Thanks for using Acme Bookings', $footer );
		self::assertStringContainsString( 'https://example.com/support/?plugin=acme-bookings', $footer );
		self::assertStringContainsString( 'https://wordpress.org/support/plugin/acme-bookings/reviews/#new-post', $footer );
		self::assertStringNotContainsString( 'leave a review', $this->support()->reviewUrl( '' )->footerText( $this->plugin() ) );
	}

	public function test_footer_offers_to_show_the_box_again_once_hidden(): void {
		$support = $this->support();
		$plugin  = $this->plugin();
		self::assertStringNotContainsString( 'Show the support box', $support->footerText( $plugin ) );

		$support->dismiss( $plugin, 7 );
		$footer = $support->footerText( $plugin );
		self::assertStringContainsString( 'Show the support box', $footer );
		self::assertStringContainsString( 'action=acme_bookings_support_show&_wpnonce=abc', $footer );

		$support->undismiss( $plugin, 7 );
		self::assertFalse( $support->isDismissed( $plugin, 7 ) );
		self::assertStringNotContainsString( 'Show the support box', $support->footerText( $plugin ) );
	}

	public function test_remote_handler_posts_json_and_needs_a_2xx(): void {
		$posted = array();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_post' )->alias(
			function ( string $url, array $args ) use ( &$posted ): array {
				$posted = array( $url, $args );
				return array( 'response' => array( 'code' => 201 ) );
			}
		);
		$code = 201;
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			static function () use ( &$code ): int {
				return $code;
			}
		);

		$handler      = new RemoteRegistrationHandler( 'https://example.com/register' );
		$registration = $this->support( $handler )->buildRegistration( $this->plugin(), array( 'email' => 'rosa@example.com' ) );
		self::assertInstanceOf( Registration::class, $registration );

		self::assertTrue( $handler->send( $registration, $this->plugin() ) );
		self::assertSame( 'https://example.com/register', $posted[0] );
		self::assertTrue( $posted[1]['blocking'] );
		self::assertSame( 'rosa@example.com', json_decode( $posted[1]['body'], true )['email'] );

		$code = 500;
		self::assertFalse( $handler->send( $registration, $this->plugin() ) );
	}
}
