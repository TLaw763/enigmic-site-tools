<?php

namespace Enigmic\SiteTools\Migration\Api;

/**
 * Connection keys issued by this site when it acts as a source. Stored in a non-autoloaded
 * option; the secret is needed in full to verify request signatures.
 */
final class Keys {

	public const OPTION = 'enigmic_source_keys';

	public const DEFAULT_HOURS = 24;

	/**
	 * @return array<string, array{secret: string, label: string, created: int, expires: int}>
	 */
	public static function all(): array {
		$keys = get_option( self::OPTION, [] );
		if ( ! is_array( $keys ) ) {
			return [];
		}
		$now = time();
		return array_filter( $keys, static fn( $k ) => is_array( $k ) && (int) ( $k['expires'] ?? 0 ) > $now );
	}

	public static function has_active(): bool {
		return [] !== self::all();
	}

	public static function create( string $label, int $hours = self::DEFAULT_HOURS ): ConnectionKey {
		$hours  = max( 1, min( 24 * 14, $hours ) );
		$id     = strtolower( wp_generate_password( 16, false ) );
		$secret = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		$keys   = self::all();

		$keys[ $id ] = [
			'secret'  => $secret,
			'label'   => sanitize_text_field( $label ),
			'created' => time(),
			'expires' => time() + $hours * HOUR_IN_SECONDS,
		];
		self::save( $keys );

		return new ConnectionKey( home_url(), $id, $secret, $keys[ $id ]['expires'] );
	}

	/**
	 * @return array{secret: string, label: string, created: int, expires: int}|null
	 */
	public static function find( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	public static function revoke( string $id ): void {
		$keys = self::all();
		unset( $keys[ $id ] );
		self::save( $keys );
	}

	/**
	 * @param array<string, array{secret: string, label: string, created: int, expires: int}> $keys
	 */
	private static function save( array $keys ): void {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, $keys, '', false );
			return;
		}
		update_option( self::OPTION, $keys, false );
	}
}
