<?php
/**
 * Small SVG icons for share links and social profiles.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Share;

/**
 * 24px icons drawn with currentColor, so they take the colour of the text around them.
 */
final class Icons {

	/**
	 * Filled icons (brand marks).
	 *
	 * @var array<string, string>
	 */
	private const FILL = array(
		'facebook'  => 'M14 8h3V4h-3c-2.8 0-4 1.7-4 4.3V10H7v4h3v8h4v-8h3l1-4h-4V8.6c0-.4.3-.6.6-.6z',
		'x'         => 'M4 4l6.6 8.8L4.3 20h1.9l5.3-6.1L15.8 20H20l-6.9-9.2L19 4h-1.9l-4.9 5.6L8.2 4zm2.4 1.3h1.2l9.9 13.4h-1.2z',
		'linkedin'  => 'M6.5 8.8H3.6V20h2.9zM5 3.6a1.7 1.7 0 1 0 0 3.4 1.7 1.7 0 0 0 0-3.4zM20.4 13.6c0-3-1.6-4.9-4.2-4.9-1.4 0-2.4.8-2.8 1.5V8.8h-2.8V20h2.9v-5.6c0-1.5.3-2.9 2.1-2.9s1.9 1.7 1.9 3V20h2.9z',
		'pinterest' => 'M12 2a10 10 0 0 0-3.6 19.3c-.1-.8-.2-2 0-2.9l1.2-5s-.3-.6-.3-1.5c0-1.4.8-2.4 1.8-2.4.9 0 1.3.6 1.3 1.4 0 .9-.6 2.1-.8 3.3-.2 1 .5 1.8 1.5 1.8 1.8 0 3.1-1.9 3.1-4.6 0-2.4-1.7-4.1-4.2-4.1-2.9 0-4.5 2.2-4.5 4.4 0 .9.3 1.8.8 2.3.1.1.1.2.1.3l-.3 1.2c0 .2-.2.2-.4.1-1.3-.6-2.1-2.5-2.1-4 0-3.3 2.4-6.3 6.9-6.3 3.6 0 6.4 2.6 6.4 6 0 3.6-2.3 6.5-5.4 6.5-1.1 0-2.1-.6-2.4-1.2l-.7 2.5c-.2.9-.9 2.1-1.3 2.8A10 10 0 1 0 12 2z',
		'bluesky'   => 'M6.3 4.6C8.6 6.3 11 9.8 12 11.8c1-2 3.4-5.5 5.7-7.2 1.6-1.2 4.3-2.2 4.3.9 0 .6-.4 5.2-.6 5.9-.7 2.6-3.3 3.2-5.6 2.8 4 .7 5 2.9 2.8 5.2-4.2 4.3-6-1.1-6.5-2.5l-.1-.3-.1.3c-.5 1.4-2.3 6.8-6.5 2.5-2.2-2.3-1.2-4.5 2.8-5.2-2.3.4-4.9-.2-5.6-2.8C2.4 10.7 2 6.1 2 5.5c0-3.1 2.7-2.1 4.3-.9z',
	);

	/**
	 * Outline icons.
	 *
	 * @var array<string, string>
	 */
	private const STROKE = array(
		'threads'  => 'M16.5 11.5c-.4-2.6-2-3.8-4.3-3.8-2.6 0-4.2 1.9-4.2 4.3s1.6 4.1 3.9 4.1c2.4 0 3.9-1.6 3.9-4.6 0-4.4-2.5-7.5-6.8-7.5S2.5 7.3 2.5 12s2.9 8.5 7.5 8.5c3.7 0 6.6-1.6 7.6-4.4 M15.8 12c3.4.6 5 2.2 4.5 4.6',
		'whatsapp' => 'M3.5 20.5l1.3-4.3A8.5 8.5 0 1 1 8 19.3z M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 1c-1.2-.5-2.5-1.8-3-3l1-1-1-2z',
		'mastodon' => 'M20 9.5c0-3.6-2.4-4.7-2.4-4.7C16.4 4.3 14.3 4 12 4s-4.4.3-5.6.8c0 0-2.4 1.1-2.4 4.7 0 4.3-.3 9.6 4 10.7 1.6.4 3 .5 4.1.4 2-.1 3.1-.7 3.1-.7l-.1-1.4s-1.4.4-3 .4c-1.6-.1-3.3-.2-3.6-2.1 2 .5 5 .6 7.6.1 2.4-.5 3.9-1.9 3.9-6.4z M8.5 14V9.5c0-1 .7-1.8 1.7-1.8s1.8.8 1.8 1.8V12 M12 12V9.5c0-1 .8-1.8 1.8-1.8s1.7.8 1.7 1.8V14',
		'email'    => 'M3 6h18v12H3z M3 7l9 6 9-6',
		'link'     => 'M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7 M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7',
		'share'    => 'M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7 M12 3v12 M7 8l5-5 5 5',
		'heart'    => 'M12 20s-7.5-4.6-7.5-10A4.3 4.3 0 0 1 12 7.3 4.3 4.3 0 0 1 19.5 10C19.5 15.4 12 20 12 20z',
		'coffee'   => 'M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z M16 10h1.5a2.5 2.5 0 0 1 0 5H16 M8 3.5v2 M12 3.5v2',
		'star'     => 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z',
		'rss'      => 'M5 5a14 14 0 0 1 14 14 M5 11a8 8 0 0 1 8 8 M5.5 18.5h.01',
	);

	/**
	 * Whether there's an icon for a key.
	 *
	 * @param string $key Network or action, such as 'facebook' or 'link'.
	 */
	public static function has( string $key ): bool {
		return isset( self::FILL[ $key ] ) || isset( self::STROKE[ $key ] );
	}

	/**
	 * The keys that have icons.
	 *
	 * @return list<string>
	 */
	public static function keys(): array {
		return array_merge( array_keys( self::FILL ), array_keys( self::STROKE ) );
	}

	/**
	 * An inline SVG icon, hidden from screen readers, or '' when there's no icon for the key.
	 *
	 * @param string $key   Network or action.
	 * @param string $class Class on the svg element.
	 * @param int    $size  Width and height in pixels.
	 */
	public static function svg( string $key, string $class = 'wpf-share__icon', int $size = 20 ): string {
		$open = sprintf(
			'<svg class="%1$s" viewBox="0 0 24 24" width="%2$d" height="%2$d" aria-hidden="true" focusable="false">',
			esc_attr( $class ),
			$size
		);
		if ( isset( self::FILL[ $key ] ) ) {
			return $open . '<path fill="currentColor" d="' . self::FILL[ $key ] . '"/></svg>';
		}
		if ( isset( self::STROKE[ $key ] ) ) {
			return $open . '<path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="' . self::STROKE[ $key ] . '"/></svg>';
		}
		return '';
	}
}
