<?php
/**
 * Tabs for any admin form.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Admin;

/**
 * A strip of tabs over panels, one panel showing at a time. It works in any admin form: a
 * settings page (`SettingsPage` is built on it), a post's edit screen, a term screen or your own
 * page. All the panels stay in the form, so saving saves every tab.
 *
 *     // On admin_enqueue_scripts for the screen:
 *     Tabs::enqueue();
 *
 *     // Inside the form:
 *     ( new Tabs( 'acme-item', __( 'Item sections', 'acme' ) ) )
 *         ->tab( 'acme-item-details', __( 'Details', 'acme' ), function (): void { ... } )
 *         ->tab( 'acme-item-prices', __( 'Prices', 'acme' ), function (): void { ... }, badge: '3' )
 *         ->tab( 'acme-item-stock', __( 'Stock', 'acme' ), function (): void { ... }, attention: true )
 *         ->warnOnLeave()
 *         ->render();
 *
 * What the tabs do:
 *
 * - They switch without reloading, and are an accessible tab list: arrow keys, Home and End move
 *   between them. On narrow screens the strip scrolls sideways.
 * - A link to `#{tab id}`, or to the id of anything inside a tab, opens that tab.
 * - Saving the form comes back to the tab you were on, even when the save redirects (as a post's
 *   Update does) and drops the address's `#anchor`.
 * - A tab whose fields changed gets a dot. With `warnOnLeave()`, leaving with changes asks first.
 * - A tab can show a short badge ("3", "on") and a "needs attention" mark.
 * - Without JavaScript, every panel is shown, one after another.
 *
 * Your script can talk to the tabs through the container element (`#{id}`), which works whichever
 * prefixed copy of the library printed them:
 *
 * - Listen for `wpf-tabs:show` (`detail.id`) and `wpf-tabs:change` (`detail.changed`: the labels of
 *   tabs with changes).
 * - Dispatch `wpf-tabs:open` with `detail.id` to open a tab, `wpf-tabs:check` after changing
 *   fields without input or change events, and `wpf-tabs:reset` to count the fields as they are
 *   now as unchanged.
 * - Set a tab's badge by changing the text of its `.wpf-tabs__badge`, and its mark by toggling
 *   `wpf-tabs__tab--attention` on the tab.
 */
final class Tabs {

	/**
	 * Tabs, by id.
	 *
	 * @var array<string, array{label: string, build: callable(): void, badge: string, attention: bool}>
	 */
	private array $tabs = array();

	/**
	 * Prints content inside the frame, below the panels.
	 *
	 * @var (callable(): void)|null
	 */
	private $footer = null;

	private bool $warn = false;

	private string $label;

	/**
	 * Constructor.
	 *
	 * @param string $id    HTML id of the container. Unique on the screen, e.g. `acme-item`.
	 * @param string $label What the tab strip is, for screen readers. Default "Sections".
	 */
	public function __construct( private string $id, string $label = '' ) {
		$this->id    = sanitize_html_class( $id );
		$this->label = $label;
	}

	/**
	 * Add a tab.
	 *
	 * @param string           $id        Id: the tab's `#anchor` and its panel's HTML id. Unique on
	 *                                    the screen, e.g. `acme-item-prices`.
	 * @param string           $label     Tab label.
	 * @param callable(): void $build     Prints the panel.
	 * @param string           $badge     Short text after the label, such as a count or "on".
	 * @param bool             $attention Show a "needs attention" mark on the tab.
	 */
	public function tab( string $id, string $label, callable $build, string $badge = '', bool $attention = false ): self {
		$this->tabs[ sanitize_html_class( $id ) ] = array(
			'label'     => $label,
			'build'     => $build,
			'badge'     => $badge,
			'attention' => $attention,
		);
		return $this;
	}

	/**
	 * Print something inside the frame, below the panels, such as a save bar.
	 *
	 * @param callable(): void $content Prints it.
	 */
	public function footer( callable $content ): self {
		$this->footer = $content;
		return $this;
	}

	/**
	 * Ask before leaving the screen with unsaved changes in the tabs. Saving the form doesn't ask.
	 *
	 * @param bool $on Whether to ask.
	 */
	public function warnOnLeave( bool $on = true ): self {
		$this->warn = $on;
		return $this;
	}

	/**
	 * HTML id of the container.
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * The tabs' ids, in order.
	 *
	 * @return list<string>
	 */
	public function ids(): array {
		return array_keys( $this->tabs );
	}

	/**
	 * Print the tabs and panels. With a single tab there is no strip.
	 */
	public function render(): void {
		$several = count( $this->tabs ) > 1;
		printf(
			'<div class="wpf-tabs%1$s" id="%2$s" data-wpf-tabs%3$s>',
			$several ? '' : ' wpf-tabs--single',
			esc_attr( $this->id ),
			$this->warn ? ' data-wpf-tabs-warn' : ''
		);

		if ( $several ) {
			printf(
				'<nav class="wpf-tabs__strip" role="tablist" aria-label="%s">',
				esc_attr( '' !== $this->label ? $this->label : __( 'Sections', 'wp-foundation' ) )
			);
			foreach ( $this->tabs as $id => $tab ) {
				printf(
					'<a class="wpf-tabs__tab%1$s" role="tab" id="%2$s-tab" href="#%2$s" aria-controls="%2$s"><span class="wpf-tabs__label">%3$s</span><span class="wpf-tabs__badge">%4$s</span><span class="wpf-tabs__attention" role="img" aria-label="%5$s" title="%5$s"></span><span class="wpf-tabs__dot" aria-hidden="true"></span></a>',
					$tab['attention'] ? ' wpf-tabs__tab--attention' : '',
					esc_attr( $id ),
					esc_html( $tab['label'] ),
					esc_html( $tab['badge'] ),
					esc_attr__( 'Needs attention', 'wp-foundation' )
				);
			}
			echo '</nav>';
		}

		echo '<div class="wpf-tabs__frame">';
		foreach ( $this->tabs as $id => $tab ) {
			printf(
				'<section class="wpf-tabs__panel" id="%1$s" data-wpf-label="%2$s"%3$s>',
				esc_attr( $id ),
				esc_attr( $tab['label'] ),
				$several ? ' role="tabpanel" aria-labelledby="' . esc_attr( $id ) . '-tab"' : ''
			);
			( $tab['build'] )();
			echo '</section>';
		}
		if ( null !== $this->footer ) {
			( $this->footer )();
		}
		echo '</div></div>';
	}

	/**
	 * Add the tabs' script and styles to the screen. Call it on `admin_enqueue_scripts` for any
	 * screen that prints tabs. Calling it more than once is fine.
	 *
	 * @return string The script handle, for scripts that should run after the tabs are set up.
	 */
	public static function enqueue(): string {
		$script = self::readAsset( 'tabs.js' );
		$handle = 'wpf-tabs-' . substr( md5( $script ), 0, 10 );
		if ( wp_script_is( $handle, 'registered' ) ) {
			wp_enqueue_script( $handle );
			wp_enqueue_style( $handle );
			return $handle;
		}
		$version = substr( md5( $script ), 0, 10 );
		wp_register_script( $handle, false, array(), $version, true );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, $script );

		wp_register_style( $handle, false, array(), $version );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, self::readAsset( 'tabs.css' ) );
		return $handle;
	}

	/**
	 * Absolute path to one of the tabs' assets. Assets live under src/ so tools that copy a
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
