<?php
/**
 * Share tags (Open Graph and X cards), so shared links show a title, description and image.
 *
 * When an SEO plugin that writes its own share tags is active, nothing is printed; with Yoast SEO
 * or Rank Math, the image is handed to them when the page has none of its own.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Share;

/**
 * Prints share tags for the pages a resolver returns data for. See docs/share.md.
 */
final class ShareTags {

	/**
	 * Returns the data for the current request, or null to print nothing.
	 *
	 * @var callable(): (array<string, mixed>|null)
	 */
	private $resolver;

	private string $name;

	/**
	 * Data for this request, once resolved.
	 *
	 * @var array<string, mixed>|null|false False until resolved.
	 */
	private array|null|false $data = false;

	/**
	 * @param callable $resolver Returns the tag data for the current request, or null.
	 * @param string   $name     Name in the HTML comment above the tags.
	 */
	public function __construct( callable $resolver, string $name = 'WP Foundation' ) {
		$this->resolver = $resolver;
		$this->name     = $name;
	}

	/**
	 * Hook into wp_head and the SEO plugins' image filters.
	 */
	public function register(): void {
		add_action( 'wp_head', array( $this, 'print' ), 5 );
		add_action( 'wpseo_add_opengraph_images', array( $this, 'yoastImage' ) );
		add_filter( 'wpseo_twitter_image', array( $this, 'imageUrl' ) );
		add_filter( 'rank_math/opengraph/facebook/image', array( $this, 'imageUrl' ) );
		add_filter( 'rank_math/opengraph/twitter/image', array( $this, 'imageUrl' ) );
	}

	/**
	 * The name of an active SEO plugin that writes share tags, or '' for none.
	 */
	public static function seoPlugin(): string {
		$plugins = array(
			'WPSEO_VERSION'             => 'Yoast SEO',
			'RANK_MATH_VERSION'         => 'Rank Math',
			'AIOSEO_VERSION'            => 'All in One SEO',
			'SEOPRESS_VERSION'          => 'SEOPress',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
			'SLIM_SEO_VER'              => 'Slim SEO',
		);
		foreach ( $plugins as $constant => $name ) {
			if ( defined( $constant ) ) {
				return $name;
			}
		}
		/**
		 * Name of an SEO plugin writing share tags, or '' for none.
		 *
		 * @param string $name Name.
		 */
		return (string) apply_filters( 'wp_foundation_seo_plugin', '' );
	}

	/**
	 * Tag data for a post: its title, excerpt (or the start of its content), address and
	 * featured image.
	 *
	 * @param int $post_id Post.
	 * @return array<string, mixed>|null
	 */
	public static function forPost( int $post_id ): ?array {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}
		$title = self::plain( get_the_title( $post ) );
		$desc  = self::plain( '' !== (string) $post->post_excerpt ? (string) $post->post_excerpt : strip_shortcodes( (string) $post->post_content ) );
		$data  = array(
			'title'       => $title,
			'description' => wp_html_excerpt( $desc, 200, '…' ),
			'url'         => (string) get_permalink( $post ),
			'type'        => 'article',
		);
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$src = wp_get_attachment_image_src( $thumb, 'large' );
			if ( $src ) {
				$alt           = (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true );
				$data['image'] = array(
					'url'    => (string) $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
					'alt'    => '' !== $alt ? $alt : $title,
				);
			}
		}
		return $data;
	}

	/**
	 * The data for this request.
	 *
	 * @return array<string, mixed>|null
	 */
	public function data(): ?array {
		if ( false === $this->data ) {
			$data       = ( $this->resolver )();
			$this->data = is_array( $data ) && ! empty( $data['url'] ) ? $data : null;
		}
		return $this->data;
	}

	/**
	 * Print the tags in wp_head.
	 */
	public function print(): void {
		if ( '' !== self::seoPlugin() ) {
			return;
		}
		$data = $this->data();
		if ( null === $data ) {
			return;
		}
		$title = self::plain( (string) ( $data['title'] ?? '' ) );
		$desc  = self::plain( (string) ( $data['description'] ?? '' ) );
		$image = is_array( $data['image'] ?? null ) && ! empty( $data['image']['url'] ) ? $data['image'] : null;
		$meta  = array(
			array( 'property', 'og:type', (string) ( $data['type'] ?? 'website' ) ),
			array( 'property', 'og:site_name', self::plain( (string) get_bloginfo( 'name' ) ) ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:url', (string) $data['url'] ),
			array( 'name', 'twitter:card', $image ? 'summary_large_image' : 'summary' ),
			array( 'name', 'twitter:title', $title ),
		);
		if ( '' !== $desc ) {
			$meta[] = array( 'property', 'og:description', $desc );
			$meta[] = array( 'name', 'twitter:description', $desc );
		}
		if ( $image ) {
			$meta[] = array( 'property', 'og:image', (string) $image['url'] );
			if ( ! empty( $image['width'] ) && ! empty( $image['height'] ) ) {
				$meta[] = array( 'property', 'og:image:width', (string) (int) $image['width'] );
				$meta[] = array( 'property', 'og:image:height', (string) (int) $image['height'] );
			}
			$meta[] = array( 'property', 'og:image:alt', self::plain( (string) ( $image['alt'] ?? $title ) ) );
			$meta[] = array( 'name', 'twitter:image', (string) $image['url'] );
		}
		echo "\n<!-- " . esc_html( $this->name ) . " share tags -->\n";
		foreach ( $meta as [ $attr, $key, $value ] ) {
			printf( '<meta %s="%s" content="%s" />' . "\n", esc_attr( $attr ), esc_attr( $key ), esc_attr( $value ) );
		}
	}

	/**
	 * Yoast: add the image when the page has none of its own.
	 *
	 * @param mixed $container Yoast's image container.
	 */
	public function yoastImage( $container ): void {
		$url = $this->imageFromData();
		if ( '' !== $url && is_object( $container ) && method_exists( $container, 'has_images' ) && ! $container->has_images() && method_exists( $container, 'add_image_by_url' ) ) {
			$container->add_image_by_url( $url );
		}
	}

	/**
	 * Yoast's X image and Rank Math: the image when the SEO plugin has none.
	 *
	 * @param mixed $url The SEO plugin's image address.
	 * @return mixed
	 */
	public function imageUrl( $url ) {
		if ( empty( $url ) ) {
			$mine = $this->imageFromData();
			if ( '' !== $mine ) {
				return $mine;
			}
		}
		return $url;
	}

	/**
	 * The image address from the data, or ''.
	 */
	private function imageFromData(): string {
		$data = $this->data();
		return null !== $data && is_array( $data['image'] ?? null ) ? (string) ( $data['image']['url'] ?? '' ) : '';
	}

	/**
	 * Plain text from HTML, on one line.
	 *
	 * @param string $text Text.
	 */
	private static function plain( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}
}
