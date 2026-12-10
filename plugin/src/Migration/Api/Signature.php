<?php

namespace Enigmic\SiteTools\Migration\Api;

/**
 * HMAC request signing between destination and source. The signed route is the REST route
 * ("/enigmic/v1/db/rows"), not the URL path, so pretty permalinks and ?rest_route= sign alike.
 * Pure (no WordPress).
 */
final class Signature {

	public const MAX_SKEW = 300;

	/**
	 * @param array<string, scalar> $query
	 */
	public static function canonical( string $method, string $route, array $query, int $timestamp, string $nonce ): string {
		unset( $query['rest_route'] );
		$query = array_map( 'strval', $query );
		ksort( $query, SORT_STRING );

		return implode(
			"\n",
			[
				strtoupper( $method ),
				'/' . ltrim( $route, '/' ),
				http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ),
				(string) $timestamp,
				$nonce,
			]
		);
	}

	/**
	 * @param array<string, scalar> $query
	 */
	public static function sign( string $secret, string $method, string $route, array $query, int $timestamp, string $nonce ): string {
		return hash_hmac( 'sha256', self::canonical( $method, $route, $query, $timestamp, $nonce ), $secret );
	}

	/**
	 * Checks the signature and timestamp window. Replay protection (nonce reuse) is the caller's job.
	 *
	 * @param array<string, scalar> $query
	 */
	public static function verify( string $secret, string $signature, string $method, string $route, array $query, int $timestamp, string $nonce, int $now ): bool {
		if ( abs( $now - $timestamp ) > self::MAX_SKEW || ! preg_match( '/^[a-f0-9]{32}$/', $nonce ) ) {
			return false;
		}
		return hash_equals( self::sign( $secret, $method, $route, $query, $timestamp, $nonce ), $signature );
	}

	public static function nonce(): string {
		return bin2hex( random_bytes( 16 ) );
	}
}
