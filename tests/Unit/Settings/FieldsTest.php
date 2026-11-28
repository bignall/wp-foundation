<?php
/**
 * Settings field tests.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Tests\Unit\Settings;

use Bignall\WPFoundation\Settings\Fields;
use Bignall\WPFoundation\Settings\Settings;
use Bignall\WPFoundation\Tests\Unit\TestCase;
use Brain\Monkey\Functions;

final class FieldsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'get_current_blog_id' )->justReturn( 1 );
		Functions\when( 'wp_kses_post' )->alias( static fn ( string $s ): string => strip_tags( $s, '<a><code><strong>' ) );
		Functions\when( 'sanitize_text_field' )->alias( static fn ( string $s ): string => trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $s ) ) ) );
		Functions\when( 'wp_get_attachment_image_url' )->justReturn( 'https://site.test/logo-150x150.png' );
	}

	/**
	 * @param array<string, mixed> $stored Stored values.
	 */
	private function fields( array $stored = array() ): Fields {
		$this->options['acme_settings'] = $stored;
		return new Fields(
			new Settings(
				'acme_settings',
				array(
					'label'   => 'Hello',
					'enabled' => 0,
					'mode'    => 'simple',
					'limit'   => 10,
					'api_key' => '',
					'logo'    => 0,
					'accent'  => '',
					'when'    => '07:00',
				)
			)
		);
	}

	private function html( callable $print ): string {
		ob_start();
		$print();
		return (string) ob_get_clean();
	}

	public function test_text_row(): void {
		$fields = $this->fields( array( 'label' => 'Say "hi"' ) );
		$html   = $this->html( fn () => $fields->text( 'label', 'Label', 'Shown <strong>above</strong>. <script>x</script>', 'Type here' ) );

		self::assertStringContainsString( '<th scope="row"><label for="acme_settings-label">Label</label></th>', $html );
		self::assertStringContainsString( 'name="acme_settings[label]"', $html );
		self::assertStringContainsString( 'value="Say &quot;hi&quot;"', $html );
		self::assertStringContainsString( 'placeholder="Type here"', $html );
		self::assertStringContainsString( '<p class="description">Shown <strong>above</strong>. x</p>', $html );
		self::assertStringNotContainsString( 'data-wpf-guard', $html );
		self::assertSame( array(), $fields->used() );
	}

	public function test_guarded_text_cannot_be_autofilled(): void {
		$fields = $this->fields();
		$html   = $this->html( fn () => $fields->text( 'label', 'Client ID', guard: true ) );

		self::assertStringContainsString( 'autocomplete="off"', $html );
		self::assertStringContainsString( 'data-wpf-guard readonly', $html );
		self::assertStringContainsString( 'data-lpignore="true"', $html );
		self::assertStringContainsString( 'data-1p-ignore', $html );
		self::assertStringContainsString( 'onfocus="this.removeAttribute(\'readonly\')"', $html );
		self::assertSame( array( 'guard' ), $fields->used() );
	}

	public function test_unknown_text_type_falls_back_to_text(): void {
		$fields = $this->fields();
		self::assertStringContainsString( 'type="email"', $this->html( fn () => $fields->text( 'label', 'Email', type: 'email' ) ) );
		self::assertStringContainsString( 'type="text"', $this->html( fn () => $fields->text( 'label', 'X', type: 'password' ) ) );
	}

	public function test_checkbox_reflects_the_stored_value(): void {
		self::assertStringNotContainsString( 'checked', $this->html( fn () => $this->fields()->checkbox( 'enabled', 'Status', 'On' ) ) );

		$html = $this->html( fn () => $this->fields( array( 'enabled' => 1 ) )->checkbox( 'enabled', 'Status', 'On' ) );
		self::assertStringContainsString( 'type="checkbox" id="acme_settings-enabled" name="acme_settings[enabled]" value="1" checked="checked"', $html );
		self::assertStringContainsString( '<th scope="row">Status</th>', $html );
	}

	public function test_radio_and_select_mark_the_stored_choice(): void {
		$fields  = $this->fields( array( 'mode' => 'advanced' ) );
		$choices = array(
			'simple'   => 'Simple',
			'advanced' => 'Advanced',
		);

		$radio = $this->html( fn () => $fields->radio( 'mode', 'Mode', $choices ) );
		self::assertSame( 1, substr_count( $radio, 'checked="checked"' ) );
		self::assertStringContainsString( 'value="advanced" checked="checked"', $radio );
		self::assertStringContainsString( '<legend class="screen-reader-text">Mode</legend>', $radio );

		$select = $this->html( fn () => $fields->select( 'mode', 'Mode', $choices ) );
		self::assertStringContainsString( '<option value="advanced" selected="selected">Advanced</option>', $select );
		self::assertStringContainsString( '<option value="simple">Simple</option>', $select );
	}

	public function test_numeric_choices_match_stored_numbers(): void {
		$html = $this->html(
			fn () => $this->fields( array( 'limit' => 25 ) )->select(
				'limit',
				'Limit',
				array(
					10 => 'Ten',
					25 => 'Twenty-five',
				)
			)
		);
		self::assertStringContainsString( '<option value="25" selected="selected">', $html );
	}

	public function test_number_in_a_sentence(): void {
		$html = $this->html( fn () => $this->fields()->number( 'limit', 'Warn', min: 0, max: 60, before: 'Fewer than', after: 'days' ) );

		self::assertStringContainsString( 'Fewer than <input type="number"', $html );
		self::assertStringContainsString( 'value="10" class="small-text" min="0" max="60" /> days', $html );
		self::assertStringNotContainsString( 'step=', $html );
	}

	public function test_time_and_textarea(): void {
		$fields = $this->fields( array( 'label' => "Line one\n<b>two</b>" ) );
		self::assertStringContainsString( 'type="time" id="acme_settings-when" name="acme_settings[when]" value="07:00"', $this->html( fn () => $fields->time( 'when', 'When' ) ) );
		self::assertStringContainsString( ">Line one\n&lt;b&gt;two&lt;/b&gt;</textarea>", $this->html( fn () => $fields->textarea( 'label', 'Text', rows: 3 ) ) );
	}

	public function test_secret_is_never_printed_back(): void {
		$empty = $this->html( fn () => $this->fields()->secret( 'api_key', 'API key', placeholder: 'sk-…' ) );
		self::assertStringContainsString( 'type="password"', $empty );
		self::assertStringContainsString( 'placeholder="sk-…"', $empty );
		self::assertStringNotContainsString( '_clear', $empty, 'Nothing to remove yet.' );

		$fields = $this->fields( array( 'api_key' => 'sk-secret' ) );
		$saved  = $this->html( fn () => $fields->secret( 'api_key', 'API key' ) );
		self::assertStringNotContainsString( 'sk-secret', $saved );
		self::assertStringContainsString( 'value=""', $saved );
		self::assertStringContainsString( 'placeholder="Saved. Leave blank to keep it."', $saved );
		self::assertStringContainsString( 'name="acme_settings[api_key_clear]"', $saved );
		self::assertStringContainsString( 'autocomplete="new-password"', $saved );
		self::assertStringContainsString( 'data-wpf-guard', $saved );
		self::assertSame( array( 'guard' ), $fields->used() );
	}

	public function test_color_keeps_its_label_outside_the_picker(): void {
		$fields = $this->fields( array( 'accent' => '#ff6600' ) );
		$html   = $this->html( fn () => $fields->color( 'accent', 'Main colour', default: '#000000' ) );

		self::assertStringContainsString( '<label for="acme_settings-accent">Main colour</label></th><td><input', $html );
		self::assertStringContainsString( 'class="wpf-settings-color" data-default-color="#000000"', $html );
		self::assertStringContainsString( 'value="#ff6600"', $html );
		self::assertSame( array( 'color' ), $fields->used() );
	}

	public function test_media_shows_the_chosen_image(): void {
		$none = $this->html( fn () => $this->fields()->media( 'logo', 'Logo' ) );
		self::assertStringContainsString( 'value="0"', $none );
		self::assertStringContainsString( 'alt="" hidden', $none );

		$fields = $this->fields( array( 'logo' => 42 ) );
		$chosen = $this->html( fn () => $fields->media( 'logo', 'Logo', choose: 'Choose a logo' ) );
		self::assertStringContainsString( 'value="42"', $chosen );
		self::assertStringContainsString( 'src="https://site.test/logo-150x150.png" alt="" />', $chosen );
		self::assertStringContainsString( '>Choose a logo</button>', $chosen );
		self::assertSame( array( 'media' ), $fields->used() );
	}

	public function test_custom_rows_headings_and_html(): void {
		$fields = $this->fields();
		$html   = $this->html(
			function () use ( $fields ): void {
				$fields->heading( 'Advanced', 'For <code>experts</code>.' );
				$fields->html(
					'Status',
					static function (): void {
						echo '<em>On</em>';
					}
				);
				$fields->rows(
					static function ( Settings $settings ): void {
						echo '<tr><td>' . esc_html( $settings->name() ) . '</td></tr>';
					}
				);
			}
		);

		self::assertStringContainsString( '<h3>Advanced</h3><p class="description">For <code>experts</code>.</p>', $html );
		self::assertStringContainsString( '<th scope="row">Status</th><td><em>On</em></td>', $html );
		self::assertStringContainsString( '<tr><td>acme_settings</td></tr>', $html );
	}

	public function test_ids_are_safe(): void {
		self::assertSame( 'acme_settings-a-b-c', $this->fields()->id( 'a b]c' ) );
	}
}
