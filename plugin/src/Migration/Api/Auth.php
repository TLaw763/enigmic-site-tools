<?php

namespace Enigmic\SiteTools\Migration\Api;

use WP_Error;
use WP_REST_Request;

/**
 * Verifies signed requests from a destination (see Signature). Used as the REST
 * permission_callback for every source route.
 */
final class Auth {

	/**
	 * @return true|WP_Error
	 */
	public static function check( WP_REST_Request $request ) {
		$key_id    = (string) $request->get_header( 'x_enigmic_key' );
		$timestamp = (int) $request->get_header( 'x_enigmic_ts' );
		$nonce     = (string) $request->get_header( 'x_enigmic_nonce' );
		$signature = (string) $request->get_header( 'x_enigmic_sig' );

		$key = '' === $key_id ? null : Keys::find( $key_id );
		if ( null === $key ) {
			return self::deny( 'Unknown or expired connection key. Generate a new key on the source site.' );
		}

		/** @var array<string, scalar> $query */
		$query = $request->get_query_params();
		if ( ! Signature::verify( $key['secret'], $signature, $request->get_method(), $request->get_route(), $query, $timestamp, $nonce, time() ) ) {
			return self::deny( 'Invalid request signature. Check that both servers have the correct time.' );
		}

		$seen = 'enigmic_nonce_' . $nonce;
		if ( false !== get_transient( $seen ) ) {
			return self::deny( 'Replayed request.' );
		}
		set_transient( $seen, 1, Signature::MAX_SKEW * 2 );

		return true;
	}

	private static function deny( string $message ): WP_Error {
		return new WP_Error( 'enigmic_auth', $message, [ 'status' => 401 ] );
	}
}
