<?php
/**
 * Sends JSON to a webhook (Zapier, Make, n8n…), signed so the receiver can check it came from
 * this site.
 *
 * @package Bignall\WPFoundation
 */

declare(strict_types=1);

namespace Bignall\WPFoundation\Http;

/**
 * The signature header is "{$header}: sha256=" followed by the HMAC-SHA256 of the raw body,
 * keyed with the shared secret.
 */
final class Webhook {

	/**
	 * Post a payload.
	 *
	 * @param string               $url     Webhook address (https).
	 * @param array<string, mixed> $payload Data, sent as JSON.
	 * @param string               $secret  Signing secret ('' for unsigned).
	 * @param string               $header  Name of the signature header.
	 * @param int                  $timeout Seconds.
	 * @return array{ok: bool, code: int, message: string}
	 */
	public static function send( string $url, array $payload, string $secret = '', string $header = 'X-Signature', int $timeout = 20 ): array {
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				'message' => __( 'The webhook address isn’t a valid URL.', 'wp-foundation' ),
			);
		}
		$body    = (string) wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$headers = array( 'Content-Type' => 'application/json' );
		if ( '' !== $secret ) {
			$headers[ $header ] = 'sha256=' . self::sign( $body, $secret );
		}
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'code'    => 0,
				/* translators: %s: error message. */
				'message' => sprintf( __( 'Couldn’t reach the webhook: %s', 'wp-foundation' ), $response->get_error_message() ),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$ok   = $code >= 200 && $code < 300;
		return array(
			'ok'      => $ok,
			'code'    => $code,
			'message' => $ok
				? __( 'The webhook accepted it.', 'wp-foundation' )
				/* translators: 1: HTTP status, 2: start of the answer. */
				: sprintf( __( 'The webhook answered HTTP %1$d: %2$s', 'wp-foundation' ), $code, wp_html_excerpt( wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) ), 160, '…' ) ),
		);
	}

	/**
	 * The signature for a body.
	 *
	 * @param string $body   Raw JSON body.
	 * @param string $secret Secret.
	 */
	public static function sign( string $body, string $secret ): string {
		return hash_hmac( 'sha256', $body, $secret );
	}

	/**
	 * Check a signature header value ("sha256=…") against a body, for receivers.
	 *
	 * @param string $body      Raw body.
	 * @param string $signature Header value.
	 * @param string $secret    Secret.
	 */
	public static function verify( string $body, string $signature, string $secret ): bool {
		return '' !== $secret && hash_equals( 'sha256=' . self::sign( $body, $secret ), $signature );
	}
}
