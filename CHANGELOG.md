# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.11] - 2026-12-05

### Added

- `Admin\Tabs`: the settings page's tabs, for any admin form, such as a post's edit screen. A tab
  can have a badge ("3", "on") and a "needs attention" mark. Saving comes back to the same tab even
  when the save redirects and drops the `#anchor`, as a post's Update does. `warnOnLeave()` asks
  before leaving with unsaved changes. Scripts talk to it through DOM events (`wpf-tabs:show`,
  `wpf-tabs:change`, `wpf-tabs:open`, `wpf-tabs:check`, `wpf-tabs:reset`), so it works whichever
  prefixed copy printed it. See docs/tabs.md.
- `Settings\SettingsPage::tabsId()`: the id of the page's tabs container.

### Changed

- `Settings\SettingsPage` is built on `Admin\Tabs`. It works as before. Its tab markup now uses
  the `wpf-tabs__` classes (`wpf-tabs__tab`, `wpf-tabs__panel`, `wpf-tabs__strip`,
  `wpf-tabs__frame`) instead of `wpf-settings__tab`, `__panel`, `__tabs` and `__frame`.

## [0.1.10] - 2026-12-02

### Added

- `Support\Support`: once registered, the box offers **Wrong address? Register with a different
  email**, which forgets the registration on the site so the form shows again.

## [0.1.9] - 2026-12-02

### Added

- `Support\Support`: once a user hides the box, the admin footer line on the plugin's screens
  offers **Show the support box** to bring it back. `undismiss()` does the same in code.
- `Support\Support::registration()`: `confirmByEmail: true` for receivers that send a
  confirmation link. The success notice and the box then tell people to click it and to check
  their spam folder.

### Changed

- `Support\Support`: the registration form now says registering means occasional emails about
  plugin updates, and the marketing checkbox asks for regular tips and news on top of that.

## [0.1.8] - 2026-12-02

### Added

- `Support\Support`: a box on the plugin's own admin screens asking for support, with optional free
  registration, and a footer line linking to the support page and the WordPress.org review form.
  Nothing is sent until the form is submitted; marketing email has its own unticked checkbox; each
  user can hide the box. Plugins can share one registration with `group()`. Add it with
  `Plugin::support()`. See [Support box and registration](docs/support.md).
- `Support\Handlers\RemoteRegistrationHandler`: POSTs registrations as JSON and waits for a 2xx.
- `Plugin::settingsPageList()` and `Plugin::supportBox()`.

### Changed

- Uninstall also deletes `{prefix}_registration` when data deletion is on.

## [0.1.7] - 2026-11-28

### Added

- `Schedule\DailyJob`: runs a task once a day at a set time, queued on WP-Cron when a request
  notices it's due, with an hourly backup check and a lock.
- `Http\Webhook`: signed JSON posts (`sha256=` HMAC header) and `verify()` for receivers.
- `Content\Rotation`: picks the next item to feature, never-shared first, nothing repeated within a
  set number of days. See [Daily jobs, webhooks and rotation](docs/daily-webhook-rotation.md).

## [0.1.6] - 2026-11-28

### Added

- `Share\ShareLinks`: a row of share links (Facebook, X, Bluesky, Threads, LinkedIn, Pinterest,
  WhatsApp, Reddit, email), with Copy link and the phone's share sheet. Plain links, no
  third-party scripts; inlined styles and script. Filter `wp_foundation_share_links`.
- `Share\ShareTags`: Open Graph and X card tags from a resolver, which step aside for SEO plugins
  and hand Yoast SEO and Rank Math the image. `ShareTags::forPost()` builds the data for a post.
- `Share\Icons`: the share icons plus profile and support icons (Mastodon, heart, coffee, star,
  RSS), as inline SVG in `currentColor`. See [Share links and share tags](docs/share.md).

## [0.1.5] - 2026-11-27

### Added

- `SettingsPage`: a tabbed admin page for a `Settings` option. Every tab is in one form with one
  sticky Save button; tabs with unsaved changes are marked, leaving asks first, Cmd/Ctrl+S saves,
  and saving comes back to the same tab. `#anchor` links open the tab holding the target. Add it
  with `Plugin::settingsPage()`; `Plugin::settingsPageFor( $slug )` returns it.
  See [Settings page](docs/settings-page.md).
- `Fields`: rows for a settings page (text, textarea, number, checkbox, radio, select, time,
  colour, media, secret, custom HTML and raw rows). Secret fields, and text fields with
  `guard: true`, can't be filled in by browsers or password managers such as LastPass.
- `Settings::secret()`: the sanitize rule for secret fields (blank keeps the saved value, the
  "remove" box clears it).

## [0.1.4] - 2026-11-18

### Added

- `Settings`: a plugin's settings in one array option, with defaults, a per-request cache (per
  site on multisite), `get()`, `update()`, a sanitize callback, Settings API registration and
  `field()` for form field names. Pass it to `Plugin::settings()` to add its defaults on
  activation, merge new defaults on upgrade, register it and delete it on uninstall.
  `Plugin::setting( $option )` returns it again. See [Settings](docs/settings.md).

## [0.1.3] - 2026-11-10

### Added

- Flash notice items can be links: pass `array( 'text' => ..., 'url' => ... )` instead of a string,
  and it's printed as `<a>` with the text escaped by `esc_html()` and the URL by `esc_url()`.
  String items stay plain text.

### Fixed

- `taxonomies()` uninstall left WordPress's `{taxonomy}_children` option behind for hierarchical
  taxonomies. It's now deleted with the terms.

## [0.1.2] - 2026-11-09

### Added

- `legacyVersion()`: recognise installs from before a plugin adopted the framework (by an option
  name or a callback), and upgrade them from that version so their migrations run, rather than
  treating them as fresh installs.
- `options( ..., merge: true )`: fill in keys added to array option defaults on existing sites,
  without changing stored values.
- `postTypes()` and `taxonomies()`: on uninstall, delete the plugin's posts in every status
  (including `auto-draft` and `trash`) with their meta, and its terms, registering each taxonomy
  temporarily. Runs before custom tables are dropped.
- `Plugin::requestRewriteFlush()`: rebuild rewrite rules at the end of the next `init`, whether or
  not `flushRewriteRules()` is used.
- `Plugin::notices()->flash()`: per-user admin notices that survive a redirect.
- Release build guide and `bin/build-release.sh` in the example plugin, producing a small zip
  without Composer's dev tools and failing if any reference is left unprefixed.
- Guidance on how Strauss rewrites a plugin's own `use` statements, and how to re-run it.
- Project website with all guides and a live deactivation survey demo: https://bignall.github.io/wp-foundation/
- `homepage` in `composer.json`, linking Packagist to the website.

### Fixed

- The deactivation survey never appeared in plugins that prefix the library with Strauss: its
  script and styles were outside `src/`, so they weren't copied. They now live in
  `src/Feedback/assets/`, and the survey is skipped rather than half-loaded if they're missing.
- The prefixing guide required `^1.0`, which no release satisfies. It now uses `^0.1`.
- The example plugin built its survey inline and never used its `survey()` method, so the
  `ACME_BOOKINGS_FEEDBACK_URL` handler never took effect.

## [0.1.1] - 2026-11-09

### Fixed

- Default options now pass a boolean `autoload` to `add_option()`, matching the WordPress 6.6+ signature (still supported on 6.4).
- The filtered list of deactivation reasons still drops anything that isn't a `Reason`, with static analysis passing.

### Changed

- CI uses `actions/checkout@v7`, `actions/setup-node@v7` and `ramsey/composer-install@v4`, which run on Node 24.

## [0.1.0] - 2026-11-09

### Added

- `Plugin` builder with activation, deactivation, upgrade and uninstall handling.
- Requirement checks for PHP and WordPress versions, PHP extensions, other plugins and custom conditions.
- Built-in tasks: options, roles and capabilities, cron events and schedules, rewrite rules, custom tables.
- Versioned migrations with resumable progress, an upgrade lock and an admin notice when a migration fails.
- Multisite support: network activation and uninstall, new-site setup, table cleanup on site deletion.
- Deactivation survey with configurable reasons, local storage, a remote handler and consent for the site URL.

[Unreleased]: https://github.com/bignall/wp-foundation/compare/0.1.11...HEAD
[0.1.11]: https://github.com/bignall/wp-foundation/compare/0.1.10...0.1.11
[0.1.10]: https://github.com/bignall/wp-foundation/compare/0.1.9...0.1.10
[0.1.9]: https://github.com/bignall/wp-foundation/compare/0.1.8...0.1.9
[0.1.8]: https://github.com/bignall/wp-foundation/compare/0.1.7...0.1.8
[0.1.7]: https://github.com/bignall/wp-foundation/compare/0.1.6...0.1.7
[0.1.6]: https://github.com/bignall/wp-foundation/compare/0.1.5...0.1.6
[0.1.5]: https://github.com/bignall/wp-foundation/compare/0.1.4...0.1.5
[0.1.4]: https://github.com/bignall/wp-foundation/compare/0.1.3...0.1.4
[0.1.3]: https://github.com/bignall/wp-foundation/compare/0.1.2...0.1.3
[0.1.2]: https://github.com/bignall/wp-foundation/compare/v0.1.1...0.1.2
[0.1.1]: https://github.com/bignall/wp-foundation/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/bignall/wp-foundation/releases/tag/v0.1.0
