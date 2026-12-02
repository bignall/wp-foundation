<?php
/**
 * Sends registrations to a URL.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Support\Handlers;

use Bignall\WPFoundation\Plugin;
use Bignall\WPFoundation\Support\Registration;
use Bignall\WPFoundation\Support\RegistrationHandler;

/**
 * POSTs each registration as JSON to an endpoint you control, and waits for the answer so the
 * user is told whether it worked. Any 2xx response counts as delivered.
 *
 * The plugin ships to everyone, so a key in `$headers` is not a secret: the endpoint should treat
 * every request as untrusted, and send a confirmation email before adding anyone to a list.
 */
final class RemoteRegistrationHandler implements RegistrationHandler {

	/**
	 * Constructor.
	 *
	 * @param string                $url     Endpoint URL (HTTPS).
	 * @param array<string, string> $headers Extra request headers.
	 * @param int                   $timeout Timeout in seconds.
	 */
	public function __construct(
		private string $url,
		private array $headers = array(),
		private int $timeout = 10,
	) {}

	/**
	 * {@inheritDoc}
	 *
	 * @param Registration $registration Registration.
	 * @param Plugin       $plugin       The plugin.
	 */
	public function send( Registration $registration, Plugin $plugin ): bool {
		$args = array(
			'body'     => (string) wp_json_encode( $registration->toArray() ),
			'headers'  => array_merge( array( 'Content-Type' => 'application/json' ), $this->headers ),
			'blocking' => true,
			'timeout'  => $this->timeout,
		);

		/**
		 * Filters the request sent for a registration.
		 *
		 * @param array<string, mixed> $args         Arguments for wp_remote_post().
		 * @param Registration         $registration Registration.
		 * @param Plugin               $plugin       The plugin.
		 */
		$args = (array) apply_filters( "{$plugin->prefix()}_registration_request", $args, $registration, $plugin );

		$response = wp_remote_post( $this->url, $args );
		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300;
	}
}
