<?php
/**
 * A tabbed settings page.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Settings;

/**
 * An admin page for one `Settings` option, with a tab per section and one Save button for all of
 * them.
 *
 *     $page = ( new SettingsPage( $settings, 'acme-settings', __( 'Acme Settings', 'acme' ) ) )
 *         ->tab( 'general', __( 'General', 'acme' ), function ( Fields $f ): void {
 *             $f->text( 'label', __( 'Label', 'acme' ) );
 *         } )
 *         ->tab( 'api', __( 'API', 'acme' ), function ( Fields $f ): void {
 *             $f->secret( 'api_key', __( 'API key', 'acme' ) );
 *         } );
 *
 *     Plugin::create( __FILE__ )->settingsPage( $page );
 *
 * What the page does:
 *
 * - The tabs switch without reloading. Every tab is in one form, so Save saves them all: an
 *   option can't be split across forms, because an unticked checkbox isn't submitted and would
 *   be saved as off. After saving, the page comes back to the tab you were on.
 * - Tabs with unsaved changes get a dot, the save bar lists them, leaving the page asks first,
 *   and Cmd/Ctrl+S saves.
 * - A link to `#{tab id}`, or to the id of anything inside a tab, opens that tab.
 * - Secret fields, and text fields marked as guarded, can't be filled in by browsers or password
 *   managers (see `Fields::secret()`).
 * - Without JavaScript, every tab is shown, one after another.
 *
 * Scripts and styles are inlined, so the page works wherever the library is installed or
 * prefixed.
 */
final class SettingsPage {

	/**
	 * Tabs, by id.
	 *
	 * @var array<string, array{label: string, title: string, build: callable(Fields): void}>
	 */
	private array $tabs = array();

	private string $parent = 'options-general.php';

	private string $capability = 'manage_options';

	private string $menuTitle = '';

	private bool $topLevel = false;

	private string $icon = '';

	private ?float $position = null;

	/**
	 * Prints content above the tabs.
	 *
	 * @var (callable(SettingsPage): void)|null
	 */
	private $before = null;

	/**
	 * Prints content after the form.
	 *
	 * @var (callable(SettingsPage): void)|null
	 */
	private $after = null;

	private string $hook = '';

	/**
	 * The page body, printed early (on `load-{hook}`) so the scripts it needs are known before
	 * the admin header is printed.
	 *
	 * @var string|null
	 */
	private ?string $body = null;

	/**
	 * Field types the body used.
	 *
	 * @var list<string>
	 */
	private array $used = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings The option the page edits.
	 * @param string   $slug     Page slug (`?page=`).
	 * @param string   $title    Page title, shown as its heading.
	 */
	public function __construct( private Settings $settings, private string $slug, private string $title ) {}

	/**
	 * Add a tab.
	 *
	 * @param string                 $id    Id: the tab's `#anchor` and its panel's HTML id. Keep it
	 *                                      unique on the page, e.g. `acme-general`.
	 * @param string                 $label Tab label.
	 * @param callable(Fields): void $build Prints the tab's rows, with `Fields` helpers or as plain
	 *                                      `<tr>` HTML.
	 * @param string                 $title Heading inside the tab. Defaults to the label.
	 */
	public function tab( string $id, string $label, callable $build, string $title = '' ): self {
		$this->tabs[ sanitize_html_class( $id ) ] = array(
			'label' => $label,
			'title' => '' !== $title ? $title : $label,
			'build' => $build,
		);
		return $this;
	}

	/**
	 * Put the page in the menu under another one. The default is Settings
	 * (`options-general.php`); use e.g. `edit.php?post_type=acme_item` for a post type's menu.
	 *
	 * @param string $parent    Parent menu slug.
	 * @param string $menuTitle Menu label. Defaults to the page title.
	 */
	public function parent( string $parent, string $menuTitle = '' ): self {
		$this->parent    = $parent;
		$this->menuTitle = $menuTitle;
		$this->topLevel  = false;
		return $this;
	}

	/**
	 * Give the page its own top-level menu item.
	 *
	 * @param string     $menuTitle Menu label. Defaults to the page title.
	 * @param string     $icon      Dashicon class, data URI or URL.
	 * @param float|null $position  Menu position.
	 */
	public function topLevel( string $menuTitle = '', string $icon = '', ?float $position = null ): self {
		$this->topLevel  = true;
		$this->menuTitle = $menuTitle;
		$this->icon      = $icon;
		$this->position  = $position;
		return $this;
	}

	/**
	 * Who may see and save the page. Saving also needs this capability: the option's group is
	 * given it through the `option_page_capability_{group}` filter.
	 *
	 * @param string $capability Capability.
	 */
	public function capability( string $capability ): self {
		$this->capability = $capability;
		return $this;
	}

	/**
	 * Print something above the tabs, such as a setup checklist.
	 *
	 * @param callable(SettingsPage): void $content Prints it.
	 */
	public function before( callable $content ): self {
		$this->before = $content;
		return $this;
	}

	/**
	 * Print something below the settings form, such as another form. A field or button inside a
	 * tab can belong to that form with the HTML `form` attribute:
	 *
	 *     <button type="submit" form="acme-make-page">Create the page</button>
	 *
	 * @param callable(SettingsPage): void $content Prints it.
	 */
	public function after( callable $content ): self {
		$this->after = $content;
		return $this;
	}

	/**
	 * The option the page edits.
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Page slug.
	 */
	public function slug(): string {
		return $this->slug;
	}

	/**
	 * Hook suffix WordPress gave the page, once it's in the menu.
	 */
	public function hook(): string {
		return $this->hook;
	}

	/**
	 * HTML id of the settings form.
	 */
	public function formId(): string {
		return sanitize_html_class( $this->settings->name() ) . '-form';
	}

	/**
	 * The page's address, optionally opening a tab or scrolling to a field in one.
	 *
	 * @param string $anchor A tab id, or the id of anything inside a tab.
	 */
	public function url( string $anchor = '' ): string {
		$base = $this->topLevel || '' === $this->parent || ! str_contains( $this->parent, '.php' )
			? 'admin.php'
			: $this->parent;
		$url  = admin_url( $base . ( str_contains( $base, '?' ) ? '&' : '?' ) . 'page=' . rawurlencode( $this->slug ) );
		return $url . ( '' !== $anchor ? '#' . rawurlencode( $anchor ) : '' );
	}

	/**
	 * Hook into WordPress.
	 *
	 * Called by `Plugin::boot()` for pages passed to `Plugin::settingsPage()`.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'addMenu' ) );
		add_filter( 'option_page_capability_' . $this->settings->group(), array( $this, 'capabilityName' ) );
	}

	/**
	 * Add the page to the admin menu.
	 *
	 * @internal Hooked to `admin_menu`.
	 */
	public function addMenu(): void {
		$menuTitle = '' !== $this->menuTitle ? $this->menuTitle : $this->title;
		$hook      = $this->topLevel
			? add_menu_page( $this->title, $menuTitle, $this->capability, $this->slug, array( $this, 'render' ), $this->icon, $this->position )
			: add_submenu_page( $this->parent, $this->title, $menuTitle, $this->capability, $this->slug, array( $this, 'render' ) );
		if ( is_string( $hook ) && '' !== $hook ) {
			$this->hook = $hook;
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * The capability needed to save the page's option.
	 *
	 * @internal Hooked to `option_page_capability_{group}`.
	 */
	public function capabilityName(): string {
		return $this->capability;
	}

	/**
	 * Build the page before the admin header, and add the scripts it needs.
	 *
	 * @internal Hooked to `load-{hook}`.
	 */
	public function load(): void {
		if ( ! current_user_can( $this->capability ) ) {
			return;
		}
		ob_start();
		$this->printBody();
		$this->body = (string) ob_get_clean();
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the page's script and styles.
	 *
	 * @internal Hooked to `admin_enqueue_scripts` on the page.
	 */
	public function enqueue(): void {
		$script = self::readAsset( 'settings-page.js' );
		if ( '' === $script ) {
			return;
		}
		$deps = array();
		if ( in_array( 'color', $this->used, true ) ) {
			wp_enqueue_style( 'wp-color-picker' );
			$deps = array( 'jquery', 'wp-color-picker' );
		}
		if ( in_array( 'media', $this->used, true ) ) {
			wp_enqueue_media();
		}

		$handle  = 'wpf-settings-' . sanitize_key( $this->slug );
		$version = substr( md5( $script ), 0, 10 );
		wp_register_script( $handle, false, $deps, $version, true );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, $script . '(' . wp_json_encode( $this->scriptConfig() ) . ');' );

		wp_register_style( $handle, false, array(), $version );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, self::readAsset( 'settings-page.css' ) );
	}

	/**
	 * Configuration passed to the page's script.
	 *
	 * @return array<string, mixed>
	 */
	public function scriptConfig(): array {
		return array(
			'form'    => $this->formId(),
			'strings' => array(
				/* translators: %s: names of the tabs with unsaved changes, e.g. "General, Email". */
				'unsaved' => __( 'Unsaved changes: %s', 'wp-foundation' ),
				'choose'  => __( 'Choose', 'wp-foundation' ),
			),
		);
	}

	/**
	 * Print the page.
	 *
	 * @internal The admin menu calls this.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capability ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'wp-foundation' ), 403 );
		}
		echo '<div class="wrap wpf-settings-wrap"><h1>' . esc_html( $this->title ) . '</h1>';
		if ( null !== $this->body ) {
			echo $this->body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by printBody(), which escapes.
		} else {
			$this->printBody();
		}
		echo '</div>';
	}

	/**
	 * Print the notices, the tabs and the form.
	 */
	private function printBody(): void {
		// Settings pages under Settings get WordPress's "Settings saved." notice already.
		if ( $this->topLevel || 'options-general.php' !== $this->parent ) {
			settings_errors();
		}
		if ( null !== $this->before ) {
			( $this->before )( $this );
		}

		$fields  = new Fields( $this->settings );
		$several = count( $this->tabs ) > 1;
		printf(
			'<form method="post" action="%1$s" id="%2$s" class="wpf-settings%3$s">',
			esc_url( admin_url( 'options.php' ) ),
			esc_attr( $this->formId() ),
			$several ? '' : ' wpf-settings--single'
		);
		settings_fields( $this->settings->group() );

		if ( $several ) {
			echo '<nav class="wpf-settings__tabs" role="tablist" aria-label="' . esc_attr__( 'Settings sections', 'wp-foundation' ) . '">';
			foreach ( $this->tabs as $id => $tab ) {
				printf(
					'<a class="wpf-settings__tab" role="tab" id="%1$s-tab" href="#%1$s" aria-controls="%1$s">%2$s<span class="wpf-settings__dot" aria-hidden="true"></span></a>',
					esc_attr( $id ),
					esc_html( $tab['label'] )
				);
			}
			echo '</nav>';
		}

		echo '<div class="wpf-settings__frame">';
		foreach ( $this->tabs as $id => $tab ) {
			printf(
				'<section class="wpf-settings__panel" id="%1$s"%2$s><h2 class="wpf-settings__title">%3$s</h2><table class="form-table" role="presentation">',
				esc_attr( $id ),
				$several ? ' role="tabpanel" aria-labelledby="' . esc_attr( $id ) . '-tab"' : '',
				esc_html( $tab['title'] )
			);
			( $tab['build'] )( $fields );
			echo '</table></section>';
		}
		echo '<div class="wpf-settings__bar">';
		submit_button( __( 'Save changes', 'wp-foundation' ), 'primary', 'submit', false );
		echo '<span class="wpf-settings__status" aria-live="polite"></span></div>';
		echo '</div></form>';

		if ( null !== $this->after ) {
			( $this->after )( $this );
		}
		$this->used = $fields->used();
	}

	/**
	 * Absolute path to one of the page's assets. Assets live under src/ so tools that copy a
	 * package's autoloaded directories, such as Strauss, include them.
	 *
	 * @param string $file File name.
	 */
	public static function assetPath( string $file ): string {
		return __DIR__ . '/assets/' . $file;
	}

	/**
	 * Read an asset, or '' if it's missing.
	 *
	 * @param string $file File name.
	 */
	private static function readAsset( string $file ): string {
		$path     = self::assetPath( $file );
		$contents = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		return false === $contents ? '' : $contents;
	}
}
