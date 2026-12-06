# Settings page

`SettingsPage` builds the admin page for a [`Settings`](settings.md) option: a tab for each
section, one Save button for all of them, and fields that browsers and password managers can't
fill in by mistake.

```php
use Bignall\WPFoundation\Settings\Fields;
use Bignall\WPFoundation\Settings\Settings;
use Bignall\WPFoundation\Settings\SettingsPage;

$settings = new Settings(
	'acme_settings',
	[ 'label' => 'Bookings', 'enabled' => 1, 'mode' => 'simple', 'api_key' => '', 'accent' => '' ],
	function ( array $input, Settings $current ): array {
		return [
			'label'   => sanitize_text_field( $input['label'] ?? '' ),
			'enabled' => empty( $input['enabled'] ) ? 0 : 1,
			'mode'    => in_array( $input['mode'] ?? '', [ 'simple', 'advanced' ], true ) ? $input['mode'] : 'simple',
			'api_key' => $current->secret( $input, 'api_key' ),
			'accent'  => (string) sanitize_hex_color( $input['accent'] ?? '' ),
		];
	}
);

$page = ( new SettingsPage( $settings, 'acme-settings', __( 'Acme Settings', 'acme' ) ) )
	->tab( 'acme-general', __( 'General', 'acme' ), function ( Fields $f ): void {
		$f->text( 'label', __( 'Label', 'acme' ), __( 'Shown above the booking form.', 'acme' ) );
		$f->checkbox( 'enabled', __( 'Bookings', 'acme' ), __( 'Take bookings', 'acme' ) );
		$f->radio( 'mode', __( 'Mode', 'acme' ), [ 'simple' => __( 'Simple', 'acme' ), 'advanced' => __( 'Advanced', 'acme' ) ] );
	} )
	->tab( 'acme-api', __( 'API', 'acme' ), function ( Fields $f ): void {
		$f->secret( 'api_key', __( 'API key', 'acme' ), placeholder: 'sk-…' );
	} )
	->tab( 'acme-look', __( 'Branding', 'acme' ), function ( Fields $f ): void {
		$f->color( 'accent', __( 'Main colour', 'acme' ), default: '#2271b1' );
	} );

Plugin::create( __FILE__ )->settingsPage( $page );
```

`Plugin::settingsPage()` also passes the page's option to `Plugin::settings()` if you haven't, and
adds the page to the menu when the plugin boots. `$plugin->settingsPageFor( 'acme-settings' )`
returns the page again.

## What the page does

The tabs are [`Tabs`](tabs.md), which you can also use in other forms, such as a post's edit
screen. The page's tabs container is `#{option name}-tabs` (`$page->tabsId()`), for listening to
its events.

- **Tabs.** One panel shows at a time, and the tabs switch without reloading. The tab strip is an
  accessible tab list: arrow keys, Home and End move between tabs. On narrow screens it scrolls
  sideways and keeps the chosen tab in view. With a single tab there is no strip.
- **One form, one Save button.** Every tab is in the same form, so Save saves them all. It has to
  be: an unticked checkbox isn't submitted, so saving one tab on its own would turn off every
  checkbox on the others. The save bar stays at the bottom of the screen.
- **Unsaved changes.** Tabs with changes get a dot, the save bar lists them
  ("Unsaved changes: General, API"), leaving the page asks first, and Cmd/Ctrl+S saves.
- **Comes back to the same tab.** After saving, the page reopens the tab you were on, and repeats
  "Settings saved." in the save bar, since WordPress's notice is at the top of the page.
- **Deep links.** `#acme-api`, or the id of anything inside a tab (`#acme_settings-api_key`), opens
  that tab and scrolls to it. Use `$page->url( 'acme-api' )` to build the link.
- **Without JavaScript**, every tab is shown, one after another, and the page still saves.

Scripts and styles are inlined, so the page works wherever the library is installed or
[prefixed](prefixing.md). The colour picker and the Media Library are loaded only when the page
has a colour or media field.

## Where it goes in the menu

| Call | Menu |
| --- | --- |
| *(default)* | Under **Settings** (`options-general.php`). |
| `->parent( 'tools.php' )` | Under another menu, e.g. `edit.php?post_type=acme_item` for a post type. |
| `->parent( 'tools.php', 'Acme' )` | With a shorter menu label than the page title. |
| `->topLevel( 'Acme', 'dashicons-calendar', 58 )` | Its own top-level item. |
| `->capability( 'manage_acme' )` | Who may see and save it. Default `manage_options`. Saving is allowed with the same capability. |

## Fields

Each `Fields` method prints one `form-table` row: the label in the first column, the field and its
description in the second. Field names come from `Settings::field()`, values from
`Settings::get()`. Descriptions may contain simple markup such as links and `<code>`
(filtered with `wp_kses_post()`); everything else is escaped.

| Method | Field |
| --- | --- |
| `text( $key, $label, $description, $placeholder, $class, $type, $guard )` | Text, or `email`, `url`, `tel`, `search`. `guard: true` keeps password managers out (see below). |
| `textarea( $key, $label, $description, $rows, $placeholder )` | Multi-line text. |
| `number( $key, $label, $description, $min, $max, $step, $before, $after )` | A number, optionally in a sentence: `before: 'Fewer than', after: 'days'`. |
| `checkbox( $key, $label, $text, $description )` | Ticked sends `1`; unticked sends nothing. |
| `radio( $key, $label, $choices, $description )` | One per line. `$choices` is value => text. |
| `select( $key, $label, $choices, $description )` | A drop-down list. |
| `time( $key, $label, $description )` | A time of day, `HH:MM`. |
| `color( $key, $label, $description, $default )` | WordPress's colour picker, with its label kept outside the picker (the picker hides anything it wraps). |
| `media( $key, $label, $description, $choose, $remove, $type )` | A Media Library item, stored as its attachment ID (0 for none). |
| `secret( $key, $label, $description, $placeholder, $saved, $remove )` | An API key or password (see below). |
| `html( $label, $content, $for )` | A row with your own HTML in the second column. |
| `heading( $text, $description )` | A heading between rows, to group a long tab. |
| `rows( $rows )` | Your own `<tr>` rows. |

Named arguments keep calls short: `$f->number( 'limit', 'Limit', min: 1, max: 100 )`.

### Secrets

A secret is never printed back: its field starts empty, with "Saved. Leave blank to keep it." as
the placeholder once something is saved. Leaving it empty keeps the saved value, and a "Remove the
saved value" box clears it. `Settings::secret()` does this in your sanitize callback:

```php
'api_key' => $current->secret( $input, 'api_key' ),
```

The box is submitted as `{key}_clear` (`Settings::CLEAR_SUFFIX`); it isn't stored.

### Keeping password managers out

A text field followed by a password field looks like a log-in form, so browsers and password
managers fill in the user's own saved login: their email in your client ID field, their password in
your API key field. Saving then stores it.

Secret fields, and text fields with `guard: true`, are protected in two ways:

- They're **read-only until clicked or tabbed into**, which stops browsers' own autofill. They carry
  `autocomplete` and the "ignore" attributes of 1Password, LastPass and Bitwarden too.
- The page's script **puts back any value that wasn't typed, pasted, cut, dropped or dictated in**,
  at once, every 0.4 seconds for fills that fire no events, and again just before saving. This is
  what stops extensions such as LastPass, which set values with their own script and ignore the
  attributes.

For a field you print yourself, add `Fields::guard()` to its attributes:

```php
<input type="password" name="<?php echo esc_attr( $settings->field( 'token' ) ); ?>" autocomplete="new-password" <?php echo Fields::guard(); ?> />
```

## Your own rows, and moving an existing page over

A tab's callback can print plain `<tr>` rows as well as, or instead of, `Fields` helpers, so an
existing settings page can move over one tab at a time, keeping its own markup:

```php
->tab( 'acme-email', __( 'Email', 'acme' ), function ( Fields $f ): void {
	$f->text( 'subject', __( 'Subject', 'acme' ) );
	Acme\Admin::printEmailRows( $f->settings() );   // Existing code that prints <tr> rows.
} )
```

Use `name="<?php echo esc_attr( $settings->field( 'key' ) ); ?>"` for those fields so they're part of
the option.

## Content around the form

`before()` prints above the tabs, for example a setup checklist. `after()` prints below the form,
for example another form. Forms can't be nested, but a button or field inside a tab can belong to a
form printed by `after()` through the HTML `form` attribute:

```php
->tab( 'acme-general', __( 'General', 'acme' ), function ( Fields $f ): void {
	$f->html( __( 'Booking page', 'acme' ), function (): void {
		echo '<button type="submit" form="acme-make-page" class="button">' . esc_html__( 'Create the page', 'acme' ) . '</button>';
	} );
} )
->after( function (): void {
	echo '<form id="acme-make-page" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="acme_make_page" />';
	wp_nonce_field( 'acme_make_page' );
	echo '</form>';
} )
```

Fields that belong to another form don't count as unsaved settings changes and aren't sent with
Save.

## One option per page

A page edits one option. The Settings API saves the whole option from the submitted form, and a
checkbox that isn't ticked isn't submitted, so every field of the option has to be in the same form.
For settings in several options, make a page for each.
