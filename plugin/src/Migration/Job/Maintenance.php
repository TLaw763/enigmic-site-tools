<?php

namespace Enigmic\SiteTools\Migration\Job;

/**
 * Maintenance mode as a must-use plugin (not WordPress's .maintenance file, which also
 * blocks admin-ajax and so would stop the migration's own requests).
 *
 * mu-plugins load before regular plugins and are never swapped, so it works while the
 * site's plugins and database are being replaced. The operator's browser passes through
 * with a bypass cookie; WP-CLI always passes. It expires on its own after 4 hours so a
 * closed tab can't leave the site down indefinitely.
 */
final class Maintenance {

	public const COOKIE   = 'enigmic_bypass';
	private const FILE    = 'enigmic-maintenance.php';
	private const MAX_AGE = 4 * HOUR_IN_SECONDS;

	public static function file(): string {
		return WPMU_PLUGIN_DIR . '/' . self::FILE;
	}

	public static function on( Job $job ): void {
		$token = (string) $job->get( 'bypass' );
		if ( '' === $token ) {
			$token = bin2hex( random_bytes( 24 ) );
			$job->set( 'bypass', $token );
			$job->save();
		}

		if ( ! is_dir( WPMU_PLUGIN_DIR ) && ! mkdir( WPMU_PLUGIN_DIR, 0755, true ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			throw new \RuntimeException( 'Cannot create the mu-plugins directory for maintenance mode.' );
		}

		$hash    = hash( 'sha256', $token );
		$expires = time() + self::MAX_AGE;
		$cookie  = self::COOKIE;
		$code    = <<<PHP
<?php
/**
 * Enigmic Site Tools maintenance mode, added while a migration swaps this site.
 * Delete this file to end maintenance mode. It stops working on its own at {$expires} (unix time).
 */
if ( ( defined( 'WP_CLI' ) && WP_CLI ) || time() > {$expires} ) {
	return;
}
if ( isset( \$_COOKIE['{$cookie}'] ) && hash_equals( '{$hash}', hash( 'sha256', (string) \$_COOKIE['{$cookie}'] ) ) ) {
	return;
}
http_response_code( 503 );
header( 'Retry-After: 300' );
header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
header( 'Content-Type: text/html; charset=utf-8' );
echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Scheduled maintenance</title>'
	. '<div style="font:16px/1.5 system-ui,sans-serif;max-width:32em;margin:15vh auto;padding:0 16px">'
	. '<h1 style="font-size:1.5em">Briefly unavailable for scheduled maintenance</h1><p>Please check back in a few minutes.</p></div>';
exit;

PHP;

		\Enigmic\SiteTools\Migration\Support\DataDir::write_atomic( self::file(), $code );
		$job->set( 'maintenance', true );
	}

	public static function off(): void {
		if ( is_file( self::file() ) ) {
			unlink( self::file() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}

	/**
	 * Lets the operator's browser through maintenance mode (and view the site during it).
	 */
	public static function send_cookie( Job $job ): void {
		$token = (string) $job->get( 'bypass' );
		if ( '' === $token || headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$token,
			[
				'expires'  => time() + self::MAX_AGE,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
	}
}
