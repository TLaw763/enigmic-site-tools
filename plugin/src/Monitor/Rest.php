<?php

namespace Enigmic\SiteTools\Monitor;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET enigmic/v1/health (public) and GET enigmic/v1/audit (API key), as served by Enigmic
 * Audit Helper: same routes, headers and response shapes.
 */
final class Rest {

	public const NAMESPACE = 'enigmic/v1';

	public static function register(): void {
		// After the default priority, so a still-active Audit Helper (registered at 10) can be detected.
		add_action( 'rest_api_init', [ self::class, 'routes' ], 20 );
	}

	public static function routes(): void {
		if ( self::taken() ) {
			return; // Enigmic Audit Helper is still active and serves the same routes; the Monitoring tab says so.
		}
		register_rest_route(
			self::NAMESPACE,
			'/health',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ self::class, 'health' ],
				'permission_callback' => '__return_true',
			]
		);
		register_rest_route(
			self::NAMESPACE,
			'/audit',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ self::class, 'audit' ],
				'permission_callback' => [ self::class, 'permission' ],
			]
		);
	}

	/** Public: confirms the endpoint is installed. Only `installed` and `version` are read by Enigmic Monitor. */
	public static function health(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'installed' => true,
				'version'   => ENIGMIC_ST_VERSION,
				'plugin'    => 'enigmic-site-tools',
			],
			200
		);
	}

	public static function audit(): WP_REST_Response {
		return new WP_REST_Response( Collector::collect(), 200 );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function permission( WP_REST_Request $request ) {
		$key = Auth::extract( $request->get_header( 'X-Enigmic-Audit-Key' ), $request->get_header( 'Authorization' ) );
		switch ( Auth::verify( $key, get_option( Auth::OPTION ) ) ) {
			case Auth::OK:
				return true;
			case Auth::MISSING:
				return new WP_Error( 'enigmic_missing_key', 'Missing API key. Send X-Enigmic-Audit-Key header.', [ 'status' => 401 ] );
			default:
				return new WP_Error( 'enigmic_invalid_key', 'Invalid API key.', [ 'status' => 403 ] );
		}
	}

	/** True when another plugin (the old Audit Helper) already registered the routes. */
	public static function taken(): bool {
		return isset( rest_get_server()->get_routes()[ '/' . self::NAMESPACE . '/health' ] );
	}
}
