<?php

namespace Enigmic\SiteTools\Migration\Files;

use InvalidArgumentException;

/**
 * Validates relative paths received from the other site before they touch the filesystem.
 * Pure (no WordPress).
 */
final class PathGuard {

	public static function relative( string $path ): string {
		if ( '' === $path || str_contains( $path, "\0" ) || str_contains( $path, '\\' ) ) {
			throw new InvalidArgumentException( 'Invalid path.' );
		}
		if ( str_starts_with( $path, '/' ) || preg_match( '#^[a-z]:#i', $path ) ) {
			throw new InvalidArgumentException( 'Absolute paths are not allowed.' );
		}

		$parts = explode( '/', $path );
		foreach ( $parts as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				throw new InvalidArgumentException( 'Path traversal is not allowed.' );
			}
		}
		return $path;
	}

	public static function join( string $base, string $relative ): string {
		return rtrim( $base, '/' ) . '/' . self::relative( $relative );
	}
}
