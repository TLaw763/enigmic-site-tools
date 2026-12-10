<?php

namespace Enigmic\SiteTools\Migration\Api;

use InvalidArgumentException;

/**
 * What the operator pastes into the destination: where the source is and the shared secret
 * for signing requests to it. Generated on the source (see Keys). Pure (no WordPress).
 */
final class ConnectionKey {

	private const PREFIX = 'enigmic1.';

	public function __construct(
		public string $source_url,
		public string $key_id,
		public string $secret,
		public int $expires
	) {}

	public function encode(): string {
		$json = (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Pure class, no WordPress.
			[
				'u' => $this->source_url,
				'k' => $this->key_id,
				's' => $this->secret,
				'e' => $this->expires,
			],
			JSON_UNESCAPED_SLASHES
		);
		return self::PREFIX . rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' );
	}

	public static function decode( string $encoded ): self {
		$encoded = preg_replace( '/\s+/', '', $encoded ) ?? '';
		if ( ! str_starts_with( $encoded, self::PREFIX ) ) {
			throw new InvalidArgumentException( 'This is not an Enigmic connection key.' );
		}

		$json = base64_decode( strtr( substr( $encoded, strlen( self::PREFIX ) ), '-_', '+/' ), true );
		$data = false === $json ? null : json_decode( $json, true );
		if ( ! is_array( $data ) || ! isset( $data['u'], $data['k'], $data['s'], $data['e'] ) ) {
			throw new InvalidArgumentException( 'The connection key is damaged. Copy it again from the source site.' );
		}

		$url = rtrim( (string) $data['u'], '/' );
		if ( ! preg_match( '#^https?://[^/]+#i', $url ) || ! preg_match( '/^[a-z0-9]{8,64}$/', (string) $data['k'] ) || strlen( (string) $data['s'] ) < 32 ) {
			throw new InvalidArgumentException( 'The connection key is damaged. Copy it again from the source site.' );
		}

		return new self( $url, (string) $data['k'], (string) $data['s'], (int) $data['e'] );
	}

	public function expired( int $now ): bool {
		return $this->expires <= $now;
	}
}
