<?php

namespace Enigmic\SiteTools\Monitor;

/**
 * The monitoring API key: the same option and headers as Enigmic Audit Helper, so keys
 * already saved in Enigmic Monitor keep working.
 */
final class Auth {

	public const OPTION = 'enigmic_audit_api_key';
	public const HEADER = 'X-Enigmic-Audit-Key';

	public const OK      = 200;
	public const MISSING = 401;
	public const INVALID = 403;

	/**
	 * The key a request carries: the X-Enigmic-Audit-Key header, else "Authorization: Bearer <key>".
	 */
	public static function extract( ?string $key_header, ?string $authorization ): string {
		if ( null !== $key_header && '' !== trim( $key_header ) ) {
			return trim( $key_header );
		}
		if ( null !== $authorization && str_starts_with( $authorization, 'Bearer ' ) ) {
			return trim( substr( $authorization, 7 ) );
		}
		return '';
	}

	/**
	 * OK, MISSING or INVALID. Constant-time comparison; a missing or non-string stored key never matches.
	 *
	 * @param mixed $stored The option value.
	 */
	public static function verify( string $given, $stored ): int {
		if ( '' === $given ) {
			return self::MISSING;
		}
		return is_string( $stored ) && '' !== $stored && hash_equals( $stored, $given ) ? self::OK : self::INVALID;
	}

	public static function key(): string {
		$key = get_option( self::OPTION );
		return is_string( $key ) ? $key : '';
	}

	/** Creates a key if the site has none (keeps an existing Audit Helper key). */
	public static function ensure_key(): string {
		$key = self::key();
		return '' !== $key ? $key : self::regenerate();
	}

	public static function regenerate(): string {
		$key = wp_generate_password( 32, false );
		update_option( self::OPTION, $key, false );
		return $key;
	}
}
