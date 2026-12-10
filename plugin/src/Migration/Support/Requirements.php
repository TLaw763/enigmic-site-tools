<?php

namespace Enigmic\SiteTools\Migration\Support;

/**
 * Environment checks shown on the admin page. evaluate() is pure so it can be tested
 * against host profiles; environment() reads the running site.
 */
final class Requirements {

	public const PASS = 'pass';
	public const WARN = 'warn';
	public const FAIL = 'fail';

	private const MIN_PHP    = '8.0';
	private const MIN_WP     = '6.4';
	private const MIN_MEMORY = 128 * 1024 * 1024;

	/**
	 * @return array{php_version: string, wp_version: string, extensions: list<string>, multisite: bool, memory_limit: string, max_execution_time: int, disk_free_space: bool}
	 */
	public static function environment(): array {
		return [
			'php_version'        => PHP_VERSION,
			'wp_version'         => get_bloginfo( 'version' ),
			'extensions'         => array_map( 'strtolower', get_loaded_extensions() ),
			'multisite'          => is_multisite(),
			'memory_limit'       => (string) ini_get( 'memory_limit' ),
			'max_execution_time' => (int) ini_get( 'max_execution_time' ),
			'disk_free_space'    => function_exists( 'disk_free_space' ) && false !== @disk_free_space( WP_CONTENT_DIR ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled or restricted on some shared hosts.
		];
	}

	/**
	 * @param array{php_version: string, wp_version: string, extensions: list<string>, multisite: bool, memory_limit: string, max_execution_time: int, disk_free_space: bool} $env
	 * @return list<array{id: string, label: string, status: string, detail: string}>
	 */
	public static function evaluate( array $env ): array {
		$has = static fn( string $ext ): bool => in_array( $ext, $env['extensions'], true );

		$checks   = [];
		$checks[] = self::check(
			'php',
			'PHP version',
			version_compare( $env['php_version'], self::MIN_PHP, '>=' ) ? self::PASS : self::FAIL,
			$env['php_version'] . ' (requires ' . self::MIN_PHP . '+)'
		);
		$checks[] = self::check(
			'wp',
			'WordPress version',
			version_compare( $env['wp_version'], self::MIN_WP, '>=' ) ? self::PASS : self::FAIL,
			$env['wp_version'] . ' (requires ' . self::MIN_WP . '+)'
		);
		$checks[] = self::check(
			'single_site',
			'Single site',
			$env['multisite'] ? self::FAIL : self::PASS,
			$env['multisite'] ? 'Multisite is not supported' : 'Yes'
		);
		$checks[] = self::check(
			'zlib',
			'zlib extension',
			$has( 'zlib' ) ? self::PASS : self::FAIL,
			$has( 'zlib' ) ? 'Loaded' : 'Required to compress transfer chunks'
		);
		$checks[] = self::check(
			'curl',
			'cURL extension',
			$has( 'curl' ) ? self::PASS : self::WARN,
			$has( 'curl' ) ? 'Loaded' : 'Missing; WordPress falls back to PHP streams, which are slower'
		);
		$checks[] = self::check(
			'sodium',
			'Sodium extension',
			$has( 'sodium' ) ? self::PASS : self::WARN,
			$has( 'sodium' ) ? 'Loaded' : 'Missing; needed for encrypted offline packages'
		);

		$memory   = Ini::to_bytes( $env['memory_limit'] );
		$checks[] = self::check(
			'memory',
			'PHP memory limit',
			( -1 === $memory || $memory >= self::MIN_MEMORY ) ? self::PASS : self::WARN,
			-1 === $memory ? 'Unlimited' : $env['memory_limit'] . ( $memory < self::MIN_MEMORY ? ' (chunks will be smaller below 128M)' : '' )
		);

		$time     = $env['max_execution_time'];
		$checks[] = self::check(
			'time_limit',
			'Max execution time',
			( 0 === $time || $time >= 30 ) ? self::PASS : self::WARN,
			0 === $time ? 'Unlimited' : $time . 's' . ( $time < 30 ? ' (steps will be shorter and the migration slower)' : '' )
		);

		$checks[] = self::check(
			'disk_free_space',
			'Disk space reporting',
			$env['disk_free_space'] ? self::PASS : self::WARN,
			$env['disk_free_space'] ? 'Available' : 'Unavailable; preflight will use a write probe instead'
		);

		return $checks;
	}

	/**
	 * @param list<array{status: string}> $checks
	 */
	public static function passes( array $checks ): bool {
		foreach ( $checks as $check ) {
			if ( self::FAIL === $check['status'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	private static function check( string $id, string $label, string $status, string $detail ): array {
		return [
			'id'     => $id,
			'label'  => $label,
			'status' => $status,
			'detail' => $detail,
		];
	}
}
