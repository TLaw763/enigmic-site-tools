<?php

namespace Enigmic\SiteTools\Migration\Api;

use Enigmic\SiteTools\Migration\Db\Exporter;
use Enigmic\SiteTools\Migration\Files\ManifestBuilder;
use Enigmic\SiteTools\Migration\Transport\Bundle;
use Enigmic\SiteTools\Shared\Inventory;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Source-side REST API (enigmic/v1), pulled by the destination. Registered only while this
 * site has an unexpired connection key, so it is invisible (404) the rest of the time.
 *
 * Bulk responses (manifest pages, bundles, ranges, rows) are raw bytes with metadata in
 * X-Enigmic-* headers, not JSON.
 */
final class SourceController {

	public const NAMESPACE = 'enigmic/v1';
	public const PROTOCOL  = 2;

	/** Upper bound on work per request, whatever the destination asks for. */
	private const MAX_SECONDS = 20;

	/** Range requests are capped at this many bytes. */
	private const MAX_RANGE = 16 * 1024 * 1024;

	/** Bundles are capped at this many uncompressed bytes. */
	private const MAX_BUNDLE = 32 * 1024 * 1024;

	public static function register(): void {
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
		add_filter( 'rest_pre_serve_request', [ self::class, 'serve_raw' ], 10, 3 );
	}

	public static function routes(): void {
		if ( ! Keys::has_active() ) {
			return;
		}

		$routes = [
			'/handshake'      => 'handshake',
			'/inventory'      => 'inventory',
			'/manifest/build' => 'manifest_build',
			'/manifest'       => 'manifest_page',
			'/files/bundle'   => 'files_bundle',
			'/files/range'    => 'files_range',
			'/db/schema'      => 'db_schema',
			'/db/rows'        => 'db_rows',
		];
		foreach ( $routes as $route => $method ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ self::class, 'dispatch' ],
					'permission_callback' => [ Auth::class, 'check' ],
					'enigmic_method'      => $method,
				]
			);
		}
	}

	/**
	 * Wraps every handler: no caching (WP Engine caches REST GETs), errors as JSON.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function dispatch( WP_REST_Request $request ) {
		$attrs  = $request->get_attributes();
		$method = (string) ( $attrs['enigmic_method'] ?? '' );

		@set_time_limit( self::MAX_SECONDS + 30 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled on some hosts.
		try {
			$response = call_user_func( [ self::class, $method ], $request );
		} catch ( \Throwable $e ) {
			$response = new WP_Error( 'enigmic_source', $e->getMessage(), [ 'status' => 500 ] );
		}

		if ( $response instanceof WP_Error ) {
			return $response;
		}
		$response->header( 'Cache-Control', 'no-store, no-cache, private, max-age=0' );
		$response->header( 'X-Enigmic-Protocol', (string) self::PROTOCOL );
		return $response;
	}

	/**
	 * @param mixed $served
	 * @param mixed $result
	 */
	public static function serve_raw( $served, $result, WP_REST_Request $request ): bool {
		if ( $served || ! $result instanceof WP_HTTP_Response || ! str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/' ) ) {
			return (bool) $served;
		}
		$data = $result->get_data();
		if ( ! $data instanceof RawBody ) {
			return false;
		}
		echo $data->bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary payload for the destination, served as application/octet-stream.
		return true;
	}

	public static function handshake(): WP_REST_Response {
		global $wpdb, $required_php_version, $required_mysql_version;
		return new WP_REST_Response(
			[
				'protocol'    => self::PROTOCOL,
				'plugin'      => ENIGMIC_ST_VERSION,
				'php'         => PHP_VERSION,
				'wp'          => get_bloginfo( 'version' ),
				// What this WordPress version needs, so a destination can check it can run it
				// before core is moved (wp-includes/version.php).
				'wp_php'      => (string) $required_php_version,
				'wp_mysql'    => (string) $required_mysql_version,
				'db_version'  => (int) get_option( 'db_version' ),
				'mysql'       => $wpdb->db_version(),
				'prefix'      => $wpdb->prefix,
				'home'        => home_url(),
				'siteurl'     => site_url(),
				'abspath'     => untrailingslashit( ABSPATH ),
				'content_dir' => untrailingslashit( WP_CONTENT_DIR ),
				'multisite'   => is_multisite(),
				'time'        => time(),
			]
		);
	}

	public static function inventory(): WP_REST_Response {
		// Wire format of PROTOCOL 2: plugins keyed by file with name/version/active; theme = stylesheet.
		$plugins = [];
		foreach ( Inventory::plugins() as $plugin ) {
			$plugins[ $plugin['file'] ] = [
				'name'    => $plugin['name'],
				'version' => $plugin['version'],
				'active'  => $plugin['active'],
			];
		}
		$theme = Inventory::theme();

		$data                = self::handshake()->get_data();
		$data['tables']      = Exporter::inventory();
		$data['plugins']     = $plugins;
		$data['theme']       = $theme['stylesheet'];
		$data['template']    = $theme['template'];
		$data['blog_public'] = (int) get_option( 'blog_public' );

		return new WP_REST_Response( $data );
	}

	public static function manifest_build( WP_REST_Request $request ): WP_REST_Response {
		$seconds = max( 2, min( self::MAX_SECONDS, (int) $request->get_param( 'budget' ) ) );
		$builder = new ManifestBuilder( (string) $request->get_param( 'id' ), (string) ( $request->get_param( 'scope' ) ?? 'content' ) );
		if ( 0 === (int) $request->get_param( 'resume' ) ) {
			ManifestBuilder::purge_old();
		}
		return new WP_REST_Response( $builder->step( microtime( true ) + $seconds ) );
	}

	public static function manifest_page( WP_REST_Request $request ): WP_REST_Response {
		$builder = new ManifestBuilder( (string) $request->get_param( 'id' ) );
		$page    = $builder->page( max( 0, (int) $request->get_param( 'offset' ) ), max( 1, min( 20000, (int) $request->get_param( 'lines' ) ) ) );

		return self::raw(
			(string) gzencode( $page['body'], 6 ),
			[
				'X-Enigmic-Next' => (string) $page['next'],
				'X-Enigmic-Eof'  => $page['eof'] ? '1' : '0',
			]
		);
	}

	public static function files_bundle( WP_REST_Request $request ): WP_REST_Response {
		$builder = new ManifestBuilder( (string) $request->get_param( 'id' ) );
		$entries = $builder->entries( max( 0, (int) $request->get_param( 'offset' ) ), max( 1, min( 5000, (int) $request->get_param( 'count' ) ) ) );

		$files = [];
		$total = 0;
		foreach ( $entries as [ $rel, $size, , $abs ] ) {
			if ( $total > 0 && $total + $size > self::MAX_BUNDLE ) {
				break;
			}
			$files[] = [ $rel, $abs ];
			$total  += $size;
		}
		$bundle = Bundle::encode( $files );

		return self::raw(
			$bundle['body'],
			[
				'X-Enigmic-Files'   => (string) count( $files ),
				'X-Enigmic-Missing' => (string) wp_json_encode( $bundle['missing'] ),
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function files_range( WP_REST_Request $request ) {
		$builder = new ManifestBuilder( (string) $request->get_param( 'id' ) );
		$entry   = $builder->entries( max( 0, (int) $request->get_param( 'offset' ) ), 1 )[0] ?? null;
		if ( null === $entry ) {
			return new WP_Error( 'enigmic_range', 'No such manifest entry.', [ 'status' => 404 ] );
		}

		[ $rel, , , $abs ] = $entry;
		$start             = max( 0, (int) $request->get_param( 'start' ) );
		$length            = max( 1, min( self::MAX_RANGE, (int) $request->get_param( 'length' ) ) );

		$size = is_file( $abs ) ? (int) filesize( $abs ) : -1;
		if ( $size < 0 ) {
			return new WP_Error( 'enigmic_range', "File disappeared: $rel", [ 'status' => 410 ] );
		}
		$in    = fopen( $abs, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$bytes = '';
		if ( false !== $in ) {
			fseek( $in, $start );
			$bytes = (string) fread( $in, $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}

		return self::raw(
			$bytes,
			[
				'X-Enigmic-Size'  => (string) $size,
				'X-Enigmic-Mtime' => (string) filemtime( $abs ),
				'X-Enigmic-Sha1'  => sha1( $bytes ),
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function db_schema( WP_REST_Request $request ) {
		$table = self::table( $request );
		if ( null === $table ) {
			return new WP_Error( 'enigmic_table', 'Unknown table.', [ 'status' => 404 ] );
		}
		return new WP_REST_Response(
			[
				'create' => Exporter::schema( $table['table'] ),
				'pk'     => $table['pk'],
			]
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public static function db_rows( WP_REST_Request $request ) {
		$table = self::table( $request );
		if ( null === $table ) {
			return new WP_Error( 'enigmic_table', 'Unknown table.', [ 'status' => 404 ] );
		}

		$after = json_decode( (string) $request->get_param( 'after' ), true );
		if ( ! is_array( $after ) && ! is_int( $after ) ) {
			$after = null;
		}
		$page = Exporter::rows(
			$table['table'],
			$table['pk'],
			is_array( $after ) ? array_map( 'strval', $after ) : $after,
			(int) $request->get_param( 'limit' ) ?: 1000,
			max( 64 * 1024, min( 32 * 1024 * 1024, (int) $request->get_param( 'max_bytes' ) ?: 4 * 1024 * 1024 ) )
		);

		return self::raw(
			$page['body'],
			[
				'X-Enigmic-Rows' => (string) $page['rows'],
				'X-Enigmic-Last' => (string) wp_json_encode( $page['last'] ),
				'X-Enigmic-Eof'  => $page['eof'] ? '1' : '0',
			]
		);
	}

	/**
	 * Only tables in this site's inventory can be read, looked up by suffix.
	 *
	 * @return array{table: string, pk: list<string>}|null
	 */
	private static function table( WP_REST_Request $request ): ?array {
		return Exporter::table( (string) $request->get_param( 'suffix' ) );
	}

	/**
	 * @param array<string, string> $headers
	 */
	private static function raw( string $bytes, array $headers ): WP_REST_Response {
		$response = new WP_REST_Response( new RawBody( $bytes ) );
		// No Content-Length: hosts with zlib.output_compression would make it wrong.
		$response->header( 'Content-Type', 'application/octet-stream' );
		$response->header( 'X-Enigmic-Length', (string) strlen( $bytes ) );
		foreach ( $headers as $name => $value ) {
			$response->header( $name, $value );
		}
		return $response;
	}
}
