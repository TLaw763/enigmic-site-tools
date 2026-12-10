<?php

namespace Enigmic\SiteTools\Migration\Transport;

use Enigmic\SiteTools\Migration\Api\ConnectionKey;
use Enigmic\SiteTools\Migration\Api\Signature;

/**
 * Destination side: signed GETs to the source's REST API, with retries.
 *
 * `mode` is how REST URLs are built on the source: "pretty" (/wp-json/...) or "query"
 * (?rest_route=...) for hosts where /wp-json/ is blocked or rewritten.
 */
final class Client {

	/** @var callable(string): string|null */
	private $url_filter;

	public function __construct( private ConnectionKey $key, private string $mode = 'pretty' ) {
		$this->url_filter = static fn( string $url ): string => (string) apply_filters( 'enigmic_request_url', $url );
	}

	/**
	 * Tries pretty REST URLs, then ?rest_route=, and returns a client using whichever works.
	 *
	 * @return array{0: self, 1: array<string, mixed>} Client and handshake data.
	 */
	public static function connect( ConnectionKey $key ): array {
		$errors = [];
		foreach ( [ 'pretty', 'query' ] as $mode ) {
			$client = new self( $key, $mode );
			try {
				return [ $client, $client->json( '/handshake', [], 20 ) ];
			} catch ( TransportException $e ) {
				// Same host either way: a second URL style only adds to the rate limit.
				if ( in_array( $e->status, [ 401, RateLimit::STATUS ], true ) ) {
					throw $e;
				}
				$errors[] = "$mode: " . $e->getMessage();
			}
		}
		throw new TransportException( 'Cannot reach the source site. ' . implode( ' | ', $errors ) );
	}

	public function mode(): string {
		return $this->mode;
	}

	/**
	 * @param array<string, scalar> $query
	 * @return array<string, mixed>
	 */
	public function json( string $route, array $query = [], int $timeout = 30 ): array {
		$response = $this->request( $route, $query, $timeout );
		$data     = json_decode( $response['body'], true );
		if ( ! is_array( $data ) ) {
			throw new TransportException( "Unexpected response from source ($route)." );
		}
		return $data;
	}

	/**
	 * Raw response written to $file (for bulk endpoints).
	 *
	 * @param array<string, scalar> $query
	 * @return array{headers: array<string, string>, seconds: float, bytes: int}
	 */
	public function download( string $route, array $query, string $file, int $timeout = 60 ): array {
		$response = $this->request( $route, $query, $timeout, $file );
		$bytes    = (int) filesize( $file );
		if ( isset( $response['headers']['x-enigmic-length'] ) && (int) $response['headers']['x-enigmic-length'] !== $bytes ) {
			throw new TransportException( "Truncated response from source ($route)." );
		}
		return [
			'headers' => $response['headers'],
			'seconds' => $response['seconds'],
			'bytes'   => $bytes,
		];
	}

	/**
	 * @param array<string, scalar> $query
	 * @return array{body: string, headers: array<string, string>, seconds: float}
	 */
	private function request( string $route, array $query, int $timeout, ?string $file = null ): array {
		$attempts = 3;
		$last     = null;

		for ( $attempt = 1; $attempt <= $attempts; $attempt++ ) {
			$started = microtime( true );
			$nonce   = Signature::nonce();
			$ts      = time();
			$route   = '/' . ltrim( $route, '/' );
			$full    = '/enigmic/v1' . $route;
			$params  = $query + [ '_n' => $nonce ]; // Unique URL per request: defeats REST caching on the source host.

			$args = [
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => [
					'X-Enigmic-Key'   => $this->key->key_id,
					'X-Enigmic-Ts'    => (string) $ts,
					'X-Enigmic-Nonce' => $nonce,
					'X-Enigmic-Sig'   => Signature::sign( $this->key->secret, 'GET', $full, $params, $ts, $nonce ),
					'Cache-Control'   => 'no-cache',
				],
				'user-agent'  => 'EnigmicMigration/' . ENIGMIC_ST_VERSION . '; ' . home_url(),
			];
			if ( null !== $file ) {
				$args['stream']   = true;
				$args['filename'] = $file;
			}

			$response = wp_remote_get( $this->url( $full, $params ), $args );

			if ( is_wp_error( $response ) ) {
				$last = new TransportException( $response->get_error_message() );
			} else {
				$status = (int) wp_remote_retrieve_response_code( $response );
				if ( $status >= 200 && $status < 300 ) {
					$headers = [];
					foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
						$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? (string) end( $value ) : (string) $value;
					}
					return [
						'body'    => null === $file ? (string) wp_remote_retrieve_body( $response ) : '',
						'headers' => $headers,
						'seconds' => microtime( true ) - $started,
					];
				}

				$body    = null === $file ? (string) wp_remote_retrieve_body( $response ) : (string) @file_get_contents( $file, false, null, 0, 4096 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$decoded = json_decode( $body, true );
				if ( is_array( $decoded ) && isset( $decoded['message'] ) ) {
					$message = (string) $decoded['message'];
				} else {
					// Not WordPress answering (a host firewall, proxy or error page): say who did.
					$detail  = RateLimit::describe( (string) wp_remote_retrieve_header( $response, 'server' ), $body );
					$message = "HTTP $status" . ( '' !== $detail ? " ($detail)" : '' );
				}

				if ( RateLimit::STATUS === $status ) {
					// Retrying within seconds keeps a rate limit tripped; the job runner waits instead.
					$retry_after = RateLimit::retry_after( (string) wp_remote_retrieve_header( $response, 'retry-after' ), time() );
					throw new TransportException( "Source error ($route): $message", $status, $retry_after );
				}

				$last = new TransportException( "Source error ($route): $message", $status );

				// Auth and missing-route errors won't fix themselves.
				if ( in_array( $status, [ 401, 403, 404, 410 ], true ) ) {
					throw $last;
				}
			}

			if ( $attempt < $attempts ) {
				sleep( $attempt );
			}
		}

		throw $last;
	}

	/**
	 * @param array<string, scalar> $params
	 */
	private function url( string $route, array $params ): string {
		$base  = rtrim( $this->key->source_url, '/' );
		$query = http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		$url   = 'pretty' === $this->mode
			? $base . '/wp-json' . $route . '?' . $query
			: $base . '/?rest_route=' . rawurlencode( $route ) . '&' . $query;
		return ( $this->url_filter )( $url );
	}
}
