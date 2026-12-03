# Support box and registration

```php
use Bignall\WPFoundation\Support\Support;
use Bignall\WPFoundation\Support\Handlers\RemoteRegistrationHandler;

->support(
	Support::make( 'https://example.com/support/' )
		->author( 'Acme' )
		->registration(
			new RemoteRegistrationHandler( 'https://example.com/wp-json/acme/v1/register' ),
			perks: array(
				__( 'Priority email support', 'acme' ),
				__( 'Early access to new versions', 'acme' ),
			),
			privacyUrl: 'https://example.com/privacy/'
		)
		->group( 'acme' )
)
```

This adds a box to the top of the plugin's own admin screens. It asks for support, with a button
to your support page, and can offer free registration. It also replaces the admin footer on those
screens with a line linking to the support page and the plugin's review form on WordPress.org.

## Built for the WordPress.org guidelines

- **Registration is an offer, never a gate.** Nothing in the framework checks it. Don't make any
  feature depend on it: a plugin on WordPress.org may not lock features behind registration.
- **Nothing leaves the site until the user submits the form.** The form says exactly what is sent:
  name, email address, site address, plugin version, WordPress version and language.
- **Two levels of email, both stated on the form.** The form says registering means occasional
  emails about plugin updates, with an unsubscribe. Regular tips and news have their own
  unticked checkbox, so registering alone is not consent to a newsletter.
  `Registration::$marketing` is true only when the box was ticked.
- **Only on the plugin's own screens, and hideable.** Each user can hide the box with
  **Hide this**, and bring it back with **Show the support box** in the admin footer line. Only users with `manage_options` see it (change with `->capability()`).

## Where the box shows

- Every page added with `Plugin::settingsPage()`.
- Screens you list: `->screens( 'acme_item_page_acme-tools', 'toplevel_page_acme' )`. Use the
  screen id from `get_current_screen()->id`.
- Anywhere else you print it: `echo $plugin->supportBox()?->render( $plugin );`

Return false from `{prefix}_show_support_box` to hide it, for example for one screen.

## Without registration

Leave out `->registration()` and the box only asks for support. It has no form and sends nothing.

## What the box says

The heading defaults to "{Plugin Name} is free", with the line "If it saves you time, you can help
keep it going." Change both with `->withText( $heading, $text )`. `->author()` names who
registrations go to, in the form's consent and privacy lines; without it they say "the developer".

The support button links to your support URL with `?plugin={slug}` added, so you can see which
plugin sent each supporter.

## Registration

When the form is submitted, the framework checks the nonce and capability, validates the email
address and passes a `Registration` to your handler. The registration is stored on the site only
if the handler returns true. The user sees a success or error notice either way. After that, the
form is replaced by "Thanks for registering". If your receiving end emails a confirmation link
(double opt-in), pass `confirmByEmail: true` to `registration()`: the notice and the box then
tell people to click it, and to check their spam folder. The thanks also has a **Wrong address? Register with a
different email** link, which forgets the registration on the site (`forget()`) so the form shows
again.

### Sending to your own endpoint

`RemoteRegistrationHandler` POSTs the registration as JSON and waits for the answer. Any 2xx
response counts as delivered:

```json
{
	"email": "rosa@example.com",
	"name": "Rosa",
	"marketing": false,
	"plugin": "acme-bookings",
	"plugin_version": "1.2.0",
	"site_url": "https://example.com",
	"wp_version": "6.7",
	"locale": "en_GB",
	"registered_at": 1764633600
}
```

The plugin ships to everyone, so nothing in it is secret, including any header you add. Treat
every request as untrusted on the receiving end. Before adding anyone to a list, send a
confirmation email (double opt-in). Change the request with `{prefix}_registration_request`.

### Your own handler

```php
use Bignall\WPFoundation\Plugin;
use Bignall\WPFoundation\Support\Registration;
use Bignall\WPFoundation\Support\RegistrationHandler;

final class MailingListHandler implements RegistrationHandler {
	public function send( Registration $registration, Plugin $plugin ): bool {
		// Deliver it; return true only if it arrived.
	}
}
```

Exceptions are caught and count as a failure.

### One registration for several plugins

Plugins with the same `->group()` share one registration, stored in the option
`wp_foundation_registration_{group}`. Someone who registered in one isn't asked again in the
others. Without a group, each plugin keeps its own in `{prefix}_registration`.

### Reading it

```php
$registered = $plugin->supportBox()?->registered( $plugin ); // null, or email, name, marketing, plugin, registered_at
```

`forget( $plugin )` deletes it from the site. It doesn't unsubscribe anyone: that's up to the
unsubscribe link in each email.

## Hooks

| Hook | Type | Arguments |
| --- | --- | --- |
| `{prefix}_registered` | action | `Registration $registration, Plugin $plugin` |
| `{prefix}_show_support_box` | filter | `bool $show, string $screenId, Plugin $plugin` |
| `{prefix}_registration_request` | filter | `array $args, Registration $registration, Plugin $plugin` |

## Data

| Where | Name | Removed on uninstall |
| --- | --- | --- |
| Option | `{prefix}_registration` (no group) | Yes, when data deletion is on |
| Option | `wp_foundation_registration_{group}` | No: other plugins in the group may use it |
| User meta | `{prefix}_support_dismissed` | No |
