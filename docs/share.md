# Share links and share tags

Two small pieces for sharing content: a row of **share links**, and **share tags** (Open Graph and
X cards) so shared links show a title, description and image.

## Share links

```php
use Bignall\WPFoundation\Share\ShareLinks;

echo ( new ShareLinks() )
	->networks( [ 'facebook', 'x', 'bluesky', 'threads', 'linkedin', 'pinterest', 'email' ] )
	->label( __( 'Share this post', 'acme' ) )
	->render( get_permalink(), get_the_title(), $image_url );
```

- **Plain links** to each network's share page. No third-party scripts, nothing loaded from the
  networks and no tracking until someone clicks.
- **Networks:** `facebook`, `x`, `bluesky`, `threads`, `linkedin`, `pinterest` (uses the image),
  `whatsapp`, `reddit` and `email` (`ShareLinks::NETWORKS`). Unknown keys are dropped.
- **Copy link** and the phone's own **share sheet** (shown only where the browser has one) are on by
  default: `->copyLink( false )`, `->nativeShare( false )`.
- **Icons or text:** round icons in each network's colour with the name as hover text (default),
  or `->icons( false )` for text buttons. A network without an icon (Reddit) keeps its text.
- `->addClass( 'acme-share' )` adds a class to the wrapper.
- `ShareLinks::urls( $url, $title, $image, $text )` returns the share addresses without HTML.

The styles and the copy/share script are inlined (handles `wpf-share`) and added only on pages
that show share links. Restyle with these custom properties on `.wpf-share`:

| Property | Default |
| --- | --- |
| `--wpf-share-accent` | `var(--primary, #1e1e1e)` (Automatic.css's primary colour when present) |
| `--wpf-share-size` | `2.5rem` |
| `--wpf-share-gap` | `0.5rem` |
| `--wpf-share-tip-bg` | `#1e1e1e` |
| `--wpf-share-bg` | each network's colour, set on `.wpf-share__link--{network}` |

Filter: `wp_foundation_share_links( $links, $url )`: key => `[ label, url ]`, to add, remove or
reorder links. A prefixed copy of the library keeps the same filter name.

`Icons::svg( $key, $class, $size )` gives the same icons for other uses (profile links, support
buttons): the networks above plus `mastodon`, `email`, `link`, `share`, `heart`, `coffee`, `star`
and `rss`.

## Share tags

```php
use Bignall\WPFoundation\Share\ShareTags;

( new ShareTags(
	fn () => is_singular( [ 'post', 'acme_item' ] ) ? ShareTags::forPost( get_queried_object_id() ) : null,
	'Acme'
) )->register();
```

The resolver returns the data for the current page, or `null` for none:

```php
[
	'title'       => 'Post title',
	'description' => 'A sentence or two.',
	'url'         => 'https://example.com/post/',
	'type'        => 'article',            // og:type, default 'website'.
	'image'       => [ 'url' => '…', 'width' => 1200, 'height' => 630, 'alt' => '…' ],
]
```

`ShareTags::forPost( $id )` builds it from a post's title, excerpt (or the start of its content),
address and featured image.

- **SEO plugins come first.** With Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO
  Framework or Slim SEO active, nothing is printed. Yoast and Rank Math are given the image when
  the page has none of their own. Use the `wp_foundation_seo_plugin` filter to name another SEO
  plugin that writes its own tags.
