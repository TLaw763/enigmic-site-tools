<?php

namespace Enigmic\SiteTools\Migration\Files;

use Enigmic\SiteTools\Core\Plugin;

/**
 * Which wp-content entries the source sends. Paths are relative to wp-content, with
 * forward slashes. Pure (no WordPress).
 */
final class Exclusions {

	/** Directories never sent: caches, backups, logs, host and job data. */
	private const DIRS = [
		'cache',
		'upgrade',
		'upgrade-temp-backup',
		'ai1wm-backups',
		'updraft',
		'backups-dup-lite',
		'backups-dup-pro',
		'backupwordpress-*',
		'backup',
		'backups',
		'backup-db',
		'wpvividbackups',
		'wflogs',
		'litespeed',
		'et-cache',
		'w3tc-config',
		'wp-rocket-config',
		'enigmic-data-*',
		'plugins/enigmic-migration', // the pre-Site Tools plugin; this plugin's own folder is added in excluded()
		'uploads/elementor/css',
		'uploads/wc-logs',
		'uploads/backwpup-*',
		'uploads/backup-guard',
	];

	/** Files in the wp-content root never sent. Drop-ins are host-specific; the destination keeps its own. */
	private const FILES = [
		'object-cache.php',
		'advanced-cache.php',
		'db.php',
		'db-error.php',
		'debug.log',
		'error_log',
	];

	/** File names never sent, at any depth. */
	private const ANY_DEPTH = [
		'.DS_Store',
		'*.wpress',
	];

	/** WP Engine and other host-installed must-use plugins. The destination's own mu-plugins stay. */
	private const MU_PLUGINS = [
		'mu-plugins/mu-plugin.php',
		'mu-plugins/wpengine-*',
		'mu-plugins/wpe-*',
		'mu-plugins/slt-force-strong-passwords*',
		'mu-plugins/force-strong-passwords*',
		'mu-plugins/stop-long-comments*',
		'mu-plugins/local-by-flywheel*',
		'mu-plugins/enigmic-*',
	];

	/** Archives larger than this in the uploads root are treated as stray backups. */
	public const STRAY_ARCHIVE_BYTES = 100 * 1024 * 1024;

	public static function excluded( string $rel, bool $is_dir, int $size = 0 ): bool {
		$rel = trim( $rel, '/' );

		$patterns = $is_dir ? array_merge( self::DIRS, [ 'plugins/' . Plugin::folder() ], self::MU_PLUGINS ) : array_merge( self::FILES, self::MU_PLUGINS );
		foreach ( $patterns as $pattern ) {
			if ( fnmatch( $pattern, $rel, FNM_PATHNAME ) ) {
				return true;
			}
		}

		if ( ! $is_dir ) {
			foreach ( self::ANY_DEPTH as $pattern ) {
				if ( fnmatch( $pattern, basename( $rel ) ) ) {
					return true;
				}
			}
		}

		if ( ! $is_dir && $size > self::STRAY_ARCHIVE_BYTES && preg_match( '#^uploads/[^/]+\.(zip|tar|gz|tgz|sql)$#i', $rel ) ) {
			return true;
		}

		return false;
	}
}
