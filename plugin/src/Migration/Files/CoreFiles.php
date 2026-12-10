<?php

namespace Enigmic\SiteTools\Migration\Files;

/**
 * Which files under ABSPATH are WordPress core, for moving core along with a migration.
 * An allowlist: anything not listed (wp-config.php, wp-content, host files, other apps in
 * the web root) is never sent and never replaced. Paths are relative to ABSPATH, with
 * forward slashes. Pure (no WordPress).
 */
final class CoreFiles {

	/** Core directories, moved whole. */
	public const DIRS = [ 'wp-admin', 'wp-includes' ];

	/**
	 * Core files in the ABSPATH root. index.php is left out on purpose: it hasn't changed in
	 * years and is the file hosts and subdirectory installs most often customise.
	 */
	public const ROOT_FILES = [
		'license.txt',
		'readme.html',
		'wp-activate.php',
		'wp-blog-header.php',
		'wp-comments-post.php',
		'wp-config-sample.php',
		'wp-cron.php',
		'wp-links-opml.php',
		'wp-load.php',
		'wp-login.php',
		'wp-mail.php',
		'wp-settings.php',
		'wp-signup.php',
		'wp-trackback.php',
		'xmlrpc.php',
	];

	/**
	 * Host or server configuration that can sit inside the core directories (e.g. a password
	 * on wp-admin). Never sent; the destination's own copies are carried into the new core.
	 */
	public const HOST_FILES = [ '.htaccess', '.user.ini', 'php.ini' ];

	/** Never sent, at any depth (logs left by the server, OS clutter). */
	private const JUNK = [ 'error_log', 'php_errorlog', '*.log', '.DS_Store' ];

	public static function included( string $rel, bool $is_dir ): bool {
		$rel   = trim( $rel, '/' );
		$parts = explode( '/', $rel );

		if ( 1 === count( $parts ) ) {
			return $is_dir ? in_array( $rel, self::DIRS, true ) : in_array( $rel, self::ROOT_FILES, true );
		}
		if ( ! in_array( $parts[0], self::DIRS, true ) ) {
			return false;
		}
		if ( $is_dir ) {
			return true;
		}

		$name = (string) end( $parts );
		if ( 2 === count( $parts ) && in_array( $name, self::HOST_FILES, true ) ) {
			return false;
		}
		foreach ( self::JUNK as $pattern ) {
			if ( fnmatch( $pattern, $name ) ) {
				return false;
			}
		}
		return true;
	}
}
