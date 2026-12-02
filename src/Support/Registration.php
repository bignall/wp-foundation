<?php
/**
 * A registration.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Support;

/**
 * What a user submitted when registering, plus the plugin and site it came from. The form tells
 * the user every field that is sent.
 */
final class Registration {

	/**
	 * Constructor.
	 *
	 * @param string $email         Email address.
	 * @param string $name          Name, possibly empty.
	 * @param bool   $marketing     Whether they agreed to marketing email. Never assumed.
	 * @param string $plugin        Plugin slug.
	 * @param string $pluginVersion Plugin version.
	 * @param string $siteUrl       Site address.
	 * @param string $wpVersion     WordPress version.
	 * @param string $locale        Site locale.
	 * @param int    $registeredAt  Unix timestamp.
	 */
	public function __construct(
		public readonly string $email,
		public readonly string $name,
		public readonly bool $marketing,
		public readonly string $plugin,
		public readonly string $pluginVersion,
		public readonly string $siteUrl,
		public readonly string $wpVersion,
		public readonly string $locale,
		public readonly int $registeredAt,
	) {}

	/**
	 * Array form, for sending.
	 *
	 * @return array<string, string|int|bool>
	 */
	public function toArray(): array {
		return array(
			'email'          => $this->email,
			'name'           => $this->name,
			'marketing'      => $this->marketing,
			'plugin'         => $this->plugin,
			'plugin_version' => $this->pluginVersion,
			'site_url'       => $this->siteUrl,
			'wp_version'     => $this->wpVersion,
			'locale'         => $this->locale,
			'registered_at'  => $this->registeredAt,
		);
	}
}
