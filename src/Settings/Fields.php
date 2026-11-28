<?php
/**
 * Field rows for a settings page.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Settings;

/**
 * Prints `form-table` rows for one `Settings` option: a label in the first column, the field and
 * its description in the second. Each method prints its row straight away, so plain HTML can be
 * printed between them, or instead of them, to build rows these helpers don't cover.
 *
 *     ->tab( 'general', __( 'General', 'acme' ), function ( Fields $f ): void {
 *         $f->text( 'label', __( 'Label', 'acme' ), __( 'Shown above the list.', 'acme' ) );
 *         $f->checkbox( 'enabled', __( 'Status', 'acme' ), __( 'Turn it on', 'acme' ) );
 *         $f->secret( 'api_key', __( 'API key', 'acme' ) );
 *     } )
 *
 * Descriptions may contain simple markup (links, `<code>`, `<strong>`); it is filtered with
 * `wp_kses_post()`. Everything else is escaped.
 */
final class Fields {

	/**
	 * Field types used so far, so the page loads only the scripts it needs.
	 *
	 * @var array<string, true>
	 */
	private array $used = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings The option the fields belong to.
	 */
	public function __construct( private Settings $settings ) {}

	/**
	 * The option the fields belong to.
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Field types printed so far, such as `color` and `media`.
	 *
	 * @return list<string>
	 */
	public function used(): array {
		return array_keys( $this->used );
	}

	/**
	 * The `id` attribute used for a key's field, e.g. `acme_settings-label`.
	 *
	 * @param string $key Key.
	 */
	public function id( string $key ): string {
		return (string) preg_replace( '/[^A-Za-z0-9_-]+/', '-', $this->settings->name() . '-' . $key );
	}

	/**
	 * A text field. Use `$type` for `email`, `url`, `tel` or `search`.
	 *
	 * Set `$guard` for a field that sits next to a secret and could be taken for a user name, such
	 * as an OAuth client ID: browsers and password managers then can't fill it in (see `secret()`).
	 *
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $description Description below the field.
	 * @param string $placeholder Placeholder.
	 * @param string $class       CSS class, e.g. `regular-text`, `large-text` or `small-text`.
	 * @param string $type        Input type.
	 * @param bool   $guard       Keep browsers and password managers from filling it in.
	 */
	public function text( string $key, string $label, string $description = '', string $placeholder = '', string $class = 'regular-text', string $type = 'text', bool $guard = false ): void {
		$type = in_array( $type, array( 'text', 'email', 'url', 'tel', 'search' ), true ) ? $type : 'text';
		$this->row(
			$label,
			sprintf(
				'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="%5$s"%6$s%7$s />',
				esc_attr( $type ),
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				esc_attr( $this->string( $key ) ),
				esc_attr( $class ),
				'' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '',
				$guard ? ' autocomplete="off" ' . self::guard() : ''
			),
			$description,
			$this->id( $key )
		);
		if ( $guard ) {
			$this->used['guard'] = true;
		}
	}

	/**
	 * A multi-line text field.
	 *
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $description Description below the field.
	 * @param int    $rows        Visible lines.
	 * @param string $placeholder Placeholder.
	 */
	public function textarea( string $key, string $label, string $description = '', int $rows = 5, string $placeholder = '' ): void {
		$this->row(
			$label,
			sprintf(
				'<textarea id="%1$s" name="%2$s" rows="%3$d" class="large-text"%4$s>%5$s</textarea>',
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				max( 1, $rows ),
				'' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '',
				esc_textarea( $this->string( $key ) )
			),
			$description,
			$this->id( $key )
		);
	}

	/**
	 * A number field, optionally inside a sentence: "Fewer than [7] days".
	 *
	 * @param string         $key         Key.
	 * @param string         $label       Label.
	 * @param string         $description Description below the field.
	 * @param int|float|null $min         Minimum.
	 * @param int|float|null $max         Maximum.
	 * @param int|float|null $step        Step.
	 * @param string         $before      Text before the field.
	 * @param string         $after       Text after the field.
	 */
	public function number( string $key, string $label, string $description = '', int|float|null $min = null, int|float|null $max = null, int|float|null $step = null, string $before = '', string $after = '' ): void {
		$limits = '';
		foreach ( array(
			'min'  => $min,
			'max'  => $max,
			'step' => $step,
		) as $name => $value ) {
			if ( null !== $value ) {
				$limits .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
			}
		}
		$this->row(
			$label,
			( '' !== $before ? esc_html( $before ) . ' ' : '' )
				. sprintf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text"%4$s />',
					esc_attr( $this->id( $key ) ),
					esc_attr( $this->settings->field( $key ) ),
					esc_attr( $this->string( $key ) ),
					$limits
				)
				. ( '' !== $after ? ' ' . esc_html( $after ) : '' ),
			$description,
			$this->id( $key )
		);
	}

	/**
	 * A checkbox. Ticked sends `1`; unticked sends nothing, so the sanitize callback should treat
	 * a missing key as off.
	 *
	 * @param string $key         Key.
	 * @param string $label       Label in the first column.
	 * @param string $text        Text beside the box.
	 * @param string $description Description below it.
	 */
	public function checkbox( string $key, string $label, string $text, string $description = '' ): void {
		$this->row(
			$label,
			sprintf(
				'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s /> %4$s</label>',
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				(bool) $this->settings->get( $key ) ? ' checked="checked"' : '',
				esc_html( $text )
			),
			$description
		);
	}

	/**
	 * Radio buttons, one per line.
	 *
	 * @param string                    $key         Key.
	 * @param string                    $label       Label.
	 * @param array<string|int, string> $choices     Value => text.
	 * @param string                    $description Description below them.
	 */
	public function radio( string $key, string $label, array $choices, string $description = '' ): void {
		$current = $this->string( $key );
		$html    = '<fieldset><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
		$i       = 0;
		foreach ( $choices as $value => $text ) {
			$id = $this->id( $key ) . '-' . $i;
			++$i;
			$html .= sprintf(
				'<label for="%1$s"><input type="radio" id="%1$s" name="%2$s" value="%3$s"%4$s /> %5$s</label><br />',
				esc_attr( $id ),
				esc_attr( $this->settings->field( $key ) ),
				esc_attr( (string) $value ),
				(string) $value === $current ? ' checked="checked"' : '',
				esc_html( $text )
			);
		}
		$this->row( $label, $html . '</fieldset>', $description );
	}

	/**
	 * A drop-down list.
	 *
	 * @param string                    $key         Key.
	 * @param string                    $label       Label.
	 * @param array<string|int, string> $choices     Value => text.
	 * @param string                    $description Description below it.
	 */
	public function select( string $key, string $label, array $choices, string $description = '' ): void {
		$current = $this->string( $key );
		$options = '';
		foreach ( $choices as $value => $text ) {
			$options .= sprintf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $value ),
				(string) $value === $current ? ' selected="selected"' : '',
				esc_html( $text )
			);
		}
		$this->row(
			$label,
			sprintf(
				'<select id="%1$s" name="%2$s">%3$s</select>',
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				$options
			),
			$description,
			$this->id( $key )
		);
	}

	/**
	 * A time of day, stored as `HH:MM`.
	 *
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $description Description below it.
	 */
	public function time( string $key, string $label, string $description = '' ): void {
		$this->row(
			$label,
			sprintf(
				'<input type="time" id="%1$s" name="%2$s" value="%3$s" />',
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				esc_attr( $this->string( $key ) )
			),
			$description,
			$this->id( $key )
		);
	}

	/**
	 * A colour, with WordPress's colour picker. Its label sits above the picker: the picker hides
	 * anything it wraps, so the label is never wrapped around the field.
	 *
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $description Description below it.
	 * @param string $default     Colour the picker's "Default" button sets, e.g. `#ff6600`.
	 */
	public function color( string $key, string $label, string $description = '', string $default = '' ): void {
		$this->used['color'] = true;
		$this->row(
			$label,
			sprintf(
				'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="wpf-settings-color"%4$s />',
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				esc_attr( $this->string( $key ) ),
				'' !== $default ? ' data-default-color="' . esc_attr( $default ) . '"' : ''
			),
			$description,
			$this->id( $key )
		);
	}

	/**
	 * An image (or other file) from the Media Library, stored as its attachment ID (0 for none).
	 *
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $description Description below it.
	 * @param string $choose      Button text, and the Media Library's title.
	 * @param string $remove      Text of the link that clears it.
	 * @param string $type        Media Library type filter, e.g. `image`, `video` or ''.
	 */
	public function media( string $key, string $label, string $description = '', string $choose = '', string $remove = '', string $type = 'image' ): void {
		$this->used['media'] = true;
		$id                  = (int) $this->settings->get( $key );
		$preview             = $id > 0 ? (string) wp_get_attachment_image_url( $id, 'thumbnail', true ) : '';
		$this->row(
			$label,
			sprintf(
				'<div class="wpf-settings-media" data-type="%1$s">'
				. '<input type="hidden" class="wpf-settings-media__value" id="%2$s" name="%3$s" value="%4$d" />'
				. '<img class="wpf-settings-media__preview" src="%5$s" alt=""%6$s />'
				. '<button type="button" class="button wpf-settings-media__choose">%7$s</button> '
				. '<button type="button" class="button-link wpf-settings-media__remove"%6$s>%8$s</button>'
				. '</div>',
				esc_attr( $type ),
				esc_attr( $this->id( $key ) ),
				esc_attr( $this->settings->field( $key ) ),
				$id,
				esc_url( $preview ),
				$id > 0 ? '' : ' hidden',
				esc_html( '' !== $choose ? $choose : __( 'Choose…', 'wp-foundation' ) ),
				esc_html( '' !== $remove ? $remove : __( 'Remove', 'wp-foundation' ) )
			),
			$description
		);
	}

	/**
	 * A secret, such as an API key or a password: never printed back, so the field starts empty.
	 * Leaving it empty keeps the saved value, and a "remove" box (once something is saved)
	 * clears it. Use `Settings::secret()` in the sanitize callback to get that behaviour.
	 *
	 * Browsers and password managers take a page with a text field followed by a password field
	 * for a log-in form and fill in the user's own saved login. Saving would then store it. The
	 * field is read-only until clicked or tabbed into, which stops browsers' own autofill, and the
	 * page's script puts back any value that wasn't typed, pasted or dropped in, which stops
	 * extensions such as LastPass that ignore `autocomplete` and their own "ignore" attributes.
	 *
	 * @param string $key         Key.
	 * @param string $label       Label.
	 * @param string $description Description below it.
	 * @param string $placeholder Placeholder while nothing is saved.
	 * @param string $saved       Placeholder once something is saved.
	 * @param string $remove      Text beside the "remove" box; '' for no box.
	 */
	public function secret( string $key, string $label, string $description = '', string $placeholder = '', string $saved = '', string $remove = '' ): void {
		$this->used['guard'] = true;
		$isSaved             = '' !== $this->string( $key );
		$html                = sprintf(
			'<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" placeholder="%3$s" %4$s />',
			esc_attr( $this->id( $key ) ),
			esc_attr( $this->settings->field( $key ) ),
			esc_attr( $isSaved ? ( '' !== $saved ? $saved : __( 'Saved. Leave blank to keep it.', 'wp-foundation' ) ) : $placeholder ),
			self::guard()
		);
		if ( $isSaved ) {
			$html .= sprintf(
				' <label><input type="checkbox" name="%1$s" value="1" /> %2$s</label>',
				esc_attr( $this->settings->field( $key . Settings::CLEAR_SUFFIX ) ),
				esc_html( '' !== $remove ? $remove : __( 'Remove the saved value', 'wp-foundation' ) )
			);
		}
		$this->row( $label, $html, $description, $this->id( $key ) );
	}

	/**
	 * A row with your own HTML in the second column.
	 *
	 * @param string           $label   Label.
	 * @param callable(): void $content Prints the field(s).
	 * @param string           $for     Id of the field the label belongs to, if any.
	 */
	public function html( string $label, callable $content, string $for = '' ): void {
		ob_start();
		$content();
		$this->row( $label, (string) ob_get_clean(), '', $for, false );
	}

	/**
	 * A heading between rows, to group the fields of a long tab.
	 *
	 * @param string $text        Heading.
	 * @param string $description Text below it.
	 */
	public function heading( string $text, string $description = '' ): void {
		printf(
			'<tr class="wpf-settings__group"><th scope="rowgroup" colspan="2"><h3>%1$s</h3>%2$s</th></tr>',
			esc_html( $text ),
			'' !== $description ? '<p class="description">' . wp_kses_post( $description ) . '</p>' : ''
		);
	}

	/**
	 * Print your own `<tr>` rows, e.g. while moving an existing page over one row at a time.
	 *
	 * @param callable(Settings): void $rows Prints the rows.
	 */
	public function rows( callable $rows ): void {
		$rows( $this->settings );
	}

	/**
	 * The attributes that keep browsers and password managers away from a field, for fields you
	 * print yourself. Add `data-wpf-guard`-protected fields only inside a settings page: its
	 * script makes them editable and puts back values that weren't typed in.
	 *
	 *     <input type="password" name="..." autocomplete="new-password" <?php echo Fields::guard(); ?> />
	 *
	 * @return string Attributes, already escaped.
	 */
	public static function guard(): string {
		return 'data-wpf-guard readonly data-1p-ignore data-lpignore="true" data-bwignore="true" data-form-type="other"'
			. ' onfocus="this.removeAttribute(\'readonly\')" onpointerdown="this.removeAttribute(\'readonly\')"';
	}

	/**
	 * Print one row.
	 *
	 * @param string $label       Label (plain text).
	 * @param string $field       Field HTML, already escaped.
	 * @param string $description Description (simple markup allowed).
	 * @param string $for         Id for the label's `for`; '' prints the label as text.
	 * @param bool   $describe    Whether to print the description.
	 */
	private function row( string $label, string $field, string $description, string $for = '', bool $describe = true ): void {
		$th = '' !== $for
			? '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>'
			: esc_html( $label );
		echo '<tr><th scope="row">' . $th . '</th><td>' . $field // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			. ( $describe && '' !== $description ? '<p class="description">' . wp_kses_post( $description ) . '</p>' : '' )
			. '</td></tr>';
	}

	/**
	 * A stored value as a string, for an attribute.
	 *
	 * @param string $key Key.
	 */
	private function string( string $key ): string {
		$value = $this->settings->get( $key, '' );
		return is_scalar( $value ) ? (string) $value : '';
	}
}
