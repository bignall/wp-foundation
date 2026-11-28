<?php
/**
 * Share links: round icon links to each network's share page, plus "Copy link" and the phone's
 * own share sheet.
 *
 * Plain links: no third-party scripts, nothing loaded from the networks and no tracking until
 * someone clicks. The styles and the small copy/share script are inlined, so this works wherever
 * the library is installed or prefixed.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Share;

/**
 * Builds a row of share links for a URL. See docs/share.md.
 */
final class ShareLinks {

	/**
	 * Every network this class knows, in the default order.
	 */
	public const NETWORKS = array( 'facebook', 'x', 'bluesky', 'threads', 'linkedin', 'pinterest', 'whatsapp', 'reddit', 'email' );

	/**
	 * Networks to show.
	 *
	 * @var list<string>
	 */
	private array $networks = array( 'facebook', 'x', 'bluesky', 'linkedin', 'pinterest', 'email' );

	private string $label = '';

	private bool $copy = true;

	private bool $native = true;

	private bool $iconsOnly = true;

	private string $class = '';

	/**
	 * Whether the styles and script were added on this request.
	 *
	 * @var bool
	 */
	private static bool $assetsAdded = false;

	/**
	 * Choose the networks and their order. Unknown keys are dropped unless a filter added them.
	 *
	 * @param list<string> $networks Keys from NETWORKS.
	 */
	public function networks( array $networks ): self {
		$this->networks = array_values( array_unique( array_map( 'strval', $networks ) ) );
		return $this;
	}

	/**
	 * Text in front of the links, such as "Share this post". Empty for none.
	 *
	 * @param string $label Label.
	 */
	public function label( string $label ): self {
		$this->label = $label;
		return $this;
	}

	/**
	 * Show the "Copy link" button.
	 *
	 * @param bool $show Show it.
	 */
	public function copyLink( bool $show = true ): self {
		$this->copy = $show;
		return $this;
	}

	/**
	 * Show the phone's own share sheet button where the browser has one.
	 *
	 * @param bool $show Show it.
	 */
	public function nativeShare( bool $show = true ): self {
		$this->native = $show;
		return $this;
	}

	/**
	 * Round icons with the name as hover text (true), or text buttons (false).
	 *
	 * @param bool $icons Icons.
	 */
	public function icons( bool $icons = true ): self {
		$this->iconsOnly = $icons;
		return $this;
	}

	/**
	 * Extra class on the wrapper.
	 *
	 * @param string $class Class names.
	 */
	public function addClass( string $class ): self {
		$this->class = $class;
		return $this;
	}

	/**
	 * Share page addresses for a URL, for every known network.
	 *
	 * @param string $url   Address to share.
	 * @param string $title Title (plain text).
	 * @param string $image Image address, for Pinterest. Optional.
	 * @param string $text  Text to post with the link. Defaults to the title.
	 * @return array<string, array{0: string, 1: string}> key => array( label, share URL ).
	 */
	public static function urls( string $url, string $title, string $image = '', string $text = '' ): array {
		$text = trim( (string) preg_replace( '/\s+/', ' ', '' !== $text ? $text : $title ) );
		$u    = rawurlencode( $url );
		$t    = rawurlencode( $text );
		return array(
			'facebook'  => array( 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u ),
			'x'         => array( 'X', 'https://x.com/intent/post?text=' . $t . '&url=' . $u ),
			'bluesky'   => array( 'Bluesky', 'https://bsky.app/intent/compose?text=' . rawurlencode( $text . ' ' . $url ) ),
			'threads'   => array( 'Threads', 'https://www.threads.net/intent/post?text=' . rawurlencode( $text . ' ' . $url ) ),
			'linkedin'  => array( 'LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u ),
			'pinterest' => array( 'Pinterest', 'https://pinterest.com/pin/create/button/?url=' . $u . ( '' !== $image ? '&media=' . rawurlencode( $image ) : '' ) . '&description=' . $t ),
			'whatsapp'  => array( 'WhatsApp', 'https://wa.me/?text=' . rawurlencode( $text . ' ' . $url ) ),
			'reddit'    => array( 'Reddit', 'https://www.reddit.com/submit?url=' . $u . '&title=' . rawurlencode( $title ) ),
			'email'     => array( __( 'Email', 'wp-foundation' ), 'mailto:?subject=' . rawurlencode( $title ) . '&body=' . rawurlencode( $text . "\n\n" . $url ) ),
		);
	}

	/**
	 * The share links as HTML.
	 *
	 * @param string $url   Address to share.
	 * @param string $title Title (plain text or HTML; tags are removed).
	 * @param string $image Image address, for Pinterest. Optional.
	 * @param string $text  Text to post with the link. Defaults to the title.
	 */
	public function render( string $url, string $title, string $image = '', string $text = '' ): string {
		if ( '' === $url ) {
			return '';
		}
		$title = trim( html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' ) );
		$all   = self::urls( $url, $title, $image, $text );
		$links = array();
		foreach ( $this->networks as $key ) {
			if ( isset( $all[ $key ] ) ) {
				$links[ $key ] = $all[ $key ];
			}
		}
		/**
		 * The share links to show: key => array( label, url ).
		 *
		 * @param array<string, array{0: string, 1: string}> $links Links.
		 * @param string                                     $url   Address being shared.
		 */
		$links = (array) apply_filters( 'wp_foundation_share_links', $links, $url );

		self::addAssets();

		$html = '<div class="wpf-share' . ( $this->iconsOnly ? ' wpf-share--icons' : ' wpf-share--text' ) . ( '' !== $this->class ? ' ' . esc_attr( $this->class ) : '' ) . '" data-wpf-share-url="' . esc_attr( $url ) . '" data-wpf-share-title="' . esc_attr( $title ) . '">';
		if ( '' !== $this->label ) {
			$html .= '<span class="wpf-share__label">' . esc_html( $this->label ) . '</span>';
		}
		if ( $this->native ) {
			$html .= $this->button( 'wpf-share__native', __( 'Share…', 'wp-foundation' ), 'share', ' data-wpf-share-native hidden' );
		}
		foreach ( $links as $key => $link ) {
			$key              = (string) $key;
			[ $label, $href ] = $link;
			if ( '' === $href ) {
				continue;
			}
			$external = ! str_starts_with( $href, 'mailto:' );
			$icon     = $this->iconsOnly ? Icons::svg( $key ) : '';
			$name     = $external
				/* translators: %s: a network, such as Facebook. */
				? sprintf( __( 'Share on %s (opens in a new tab)', 'wp-foundation' ), $label )
				: __( 'Share by email', 'wp-foundation' );
			$html .= '<a class="wpf-share__link wpf-share__link--' . esc_attr( $key ) . ( '' !== $icon ? ' wpf-share__link--icon' : '' ) . '" href="' . esc_url( $href, array( 'https', 'mailto' ) ) . '"'
				. ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' )
				. ( '' !== $icon
					? ' aria-label="' . esc_attr( $name ) . '" data-wpf-tip="' . esc_attr( $label ) . '">' . $icon
					: '>' . esc_html( $label ) . ( $external ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wp-foundation' ) . '</span>' : '' ) )
				. '</a>';
		}
		if ( $this->copy ) {
			$html .= $this->button( 'wpf-share__copy', __( 'Copy link', 'wp-foundation' ), 'link', ' data-wpf-copy data-copied="' . esc_attr__( 'Link copied', 'wp-foundation' ) . '"' );
			$html .= '<span class="wpf-share__copied" role="status" aria-live="polite"></span>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * A button (copy link, share sheet), as an icon with hover text or as a text button.
	 *
	 * @param string $class Class.
	 * @param string $label Name.
	 * @param string $icon  Icon key.
	 * @param string $attrs Extra attributes, already escaped.
	 */
	private function button( string $class, string $label, string $icon, string $attrs ): string {
		if ( ! $this->iconsOnly ) {
			return '<button type="button" class="wpf-share__link ' . esc_attr( $class ) . '"' . $attrs . '>' . esc_html( $label ) . '</button>';
		}
		return '<button type="button" class="wpf-share__link wpf-share__link--icon ' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '" data-wpf-tip="' . esc_attr( $label ) . '"' . $attrs . '>' . Icons::svg( $icon ) . '</button>';
	}

	/**
	 * Add the styles and script once per request. Styles enqueued after wp_head are printed in
	 * the footer, which is fine for these.
	 */
	public static function addAssets(): void {
		if ( self::$assetsAdded || ! function_exists( 'wp_register_style' ) ) {
			return;
		}
		self::$assetsAdded = true;
		if ( ! wp_style_is( 'wpf-share', 'registered' ) ) {
			wp_register_style( 'wpf-share', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Inline only.
			wp_add_inline_style( 'wpf-share', self::readAsset( 'share.css' ) );
		}
		if ( ! wp_script_is( 'wpf-share', 'registered' ) ) {
			wp_register_script( 'wpf-share', false, array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Inline only.
			wp_add_inline_script( 'wpf-share', self::readAsset( 'share.js' ) );
		}
		wp_enqueue_style( 'wpf-share' );
		wp_enqueue_script( 'wpf-share' );
	}

	/**
	 * Forget that the assets were added (for tests).
	 */
	public static function reset(): void {
		self::$assetsAdded = false;
	}

	/**
	 * Absolute path to an asset.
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
