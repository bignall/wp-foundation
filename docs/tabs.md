# Tabs

`Admin\Tabs` prints a strip of tabs over panels, one panel showing at a time, inside any admin
form: a post's edit screen, a term screen, your own page. [`SettingsPage`](settings-page.md) is
built on it. All the panels stay in the form, so saving saves every tab.

```php
use Bignall\WPFoundation\Admin\Tabs;

// Add the script and styles on the screens that print tabs.
add_action( 'admin_enqueue_scripts', function ( string $hook ): void {
	if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
		Tabs::enqueue();
	}
} );

// Print them inside the form, here right under a post's title.
add_action( 'edit_form_after_title', function ( WP_Post $post ): void {
	if ( 'acme_item' !== $post->post_type ) {
		return;
	}
	( new Tabs( 'acme-item', __( 'Item sections', 'acme' ) ) )
		->tab( 'acme-item-details', __( 'Details', 'acme' ), function () use ( $post ): void {
			Acme\Admin::printDetails( $post );
		} )
		->tab( 'acme-item-prices', __( 'Prices', 'acme' ), function () use ( $post ): void {
			Acme\Admin::printPrices( $post );
		}, badge: (string) count( Acme\prices( $post->ID ) ) )
		->tab( 'acme-item-stock', __( 'Stock', 'acme' ), function () use ( $post ): void {
			Acme\Admin::printStock( $post );
		}, attention: Acme\outOfStock( $post->ID ) )
		->warnOnLeave()
		->render();
} );
```

Each panel prints whatever you like: `form-table` rows in a `<table>`, your own layout, or both.
You save the fields as you would without tabs, for example on `save_post`.

## What the tabs do

- **Switching.** The tabs switch without reloading. The strip is an accessible tab list: arrow
  keys, Home and End move between tabs. On narrow screens it scrolls sideways and keeps the chosen
  tab in view. With a single tab there is no strip.
- **Deep links.** `#acme-item-prices`, or the id of anything inside a tab (`#acme-price-field`),
  opens that tab and scrolls to it. Choosing a tab puts it in the address.
- **Back to the same tab after saving.** When the form is submitted, the tab is remembered for the
  browser tab (in `sessionStorage`) for ten minutes, and the page that comes back opens it. This
  works when saving redirects and drops the `#anchor`, as a post's **Update** does, and when a new
  post's first save moves from `post-new.php` to `post.php`. A preview, which opens in another
  window, doesn't count as a save.
- **Unsaved changes.** A tab whose fields changed gets a dot. Only fields that belong to the form
  around the tabs count. With `warnOnLeave()`, leaving the screen with changes asks first;
  submitting the form doesn't.
- **Badges and marks.** `badge:` adds short text after a tab's label, such as a count or "on".
  `attention: true` adds a red "needs attention" mark, for a tab with a problem to fix.
- **Without JavaScript**, every panel is shown, one after another.

## Methods

| Method | What it does |
| --- | --- |
| `new Tabs( $id, $label )` | `$id` is the container's HTML id, unique on the screen. `$label` names the strip for screen readers (default "Sections"). |
| `tab( $id, $label, $build, $badge, $attention )` | Adds a tab. `$id` is its `#anchor` and its panel's HTML id. `$build` prints the panel. |
| `footer( $content )` | Prints something inside the frame, below the panels, such as a save bar. |
| `warnOnLeave()` | Asks before leaving with unsaved changes. |
| `render()` | Prints the tabs. |
| `Tabs::enqueue()` | Adds the script and styles (inlined, so it works wherever the library is installed or prefixed). Call it on `admin_enqueue_scripts`; calling it more than once is fine. Returns the script handle, for scripts that should run after the tabs are set up. |
| `id()`, `ids()` | The container's id, and the tabs' ids in order. |

## From your own script

Talk to the tabs through the container element, `document.getElementById( 'acme-item' )`. This
works whichever plugin's prefixed copy of the library printed them, so there's no global to look
for.

| To | Do |
| --- | --- |
| Know when a tab opens | Listen for `wpf-tabs:show`. `event.detail.id` is the tab's id. |
| Know what's unsaved | Listen for `wpf-tabs:change`. `event.detail.changed` lists the labels of tabs with changes. |
| Open a tab | Dispatch `wpf-tabs:open` with `detail: { id: 'acme-item-stock' }`. |
| Recount after changing fields in code | Dispatch `wpf-tabs:check`, or fire `input` or `change` on the field. |
| Count the fields as they are now as saved | Dispatch `wpf-tabs:reset`, for example after a script has set up its fields. |
| Change a badge | Set the text of the tab's `.wpf-tabs__badge`, e.g. `#acme-item-prices-tab .wpf-tabs__badge`. Empty hides it. |
| Show or clear the mark | Toggle `wpf-tabs__tab--attention` on the tab, `#acme-item-stock-tab`. |

```js
const box = document.getElementById( 'acme-item' );
box.addEventListener( 'wpf-tabs:change', ( e ) => {
	saveButton.classList.toggle( 'is-highlighted', e.detail.changed.length > 0 );
} );
box.dispatchEvent( new CustomEvent( 'wpf-tabs:open', { detail: { id: 'acme-item-stock' } } ) );
```

## Styling

The markup is `div.wpf-tabs` › `nav.wpf-tabs__strip` › `a.wpf-tabs__tab`, then
`div.wpf-tabs__frame` › `section.wpf-tabs__panel`. The frame is a white box with a border, made
for the main column of an edit screen or a page. To put tabs inside a meta box, which has its own
box, print them in `edit_form_after_title` or `edit_form_after_editor` instead, or remove the
frame's border in your styles.
