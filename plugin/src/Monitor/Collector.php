<?php

namespace Enigmic\SiteTools\Monitor;

use Enigmic\SiteTools\Shared\Disk;
use Enigmic\SiteTools\Shared\Inventory;

/**
 * Read-only facts about the site for Enigmic Monitor. The payload keys are those of Enigmic
 * Audit Helper 1.0 (Enigmic Monitor parses them); add new facts under new keys only.
 */
final class Collector {

	/** Files counted towards the uploads size, so a huge library can't time the request out. */
	private const UPLOADS_FILE_CAP = 1000;

	/**
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled on some hosts.
		}
		return [
			'generated_at'   => gmdate( 'c' ),
			'plugin_version' => ENIGMIC_ST_VERSION,
			'core'           => Inventory::core(),
			'php'            => [ 'version' => PHP_VERSION ],
			'theme'          => Inventory::theme(),
			'plugins'        => Inventory::plugins(),
			'mu_plugins'     => Inventory::mu_plugins(),
			'users'          => self::users(),
			'content'        => self::content(),
			'settings'       => self::settings(),
			'security'       => self::security(),
			'cron'           => self::cron(),
			'uploads'        => self::uploads(),
			'site_tools'     => SiteToolsFacts::collect(), // Added by Site Tools; older Enigmic Monitor versions ignore it.
		];
	}

	/**
	 * @return array{total: int, roles: array<string, int>}
	 */
	private static function users(): array {
		$counts = count_users();
		return [
			'total' => (int) $counts['total_users'],
			'roles' => array_map( 'intval', $counts['avail_roles'] ),
		];
	}

	/**
	 * @return array<string, array<string, int>>
	 */
	private static function content(): array {
		$posts    = wp_count_posts( 'post' );
		$pages    = wp_count_posts( 'page' );
		$comments = wp_count_comments();

		return [
			'posts'    => [
				'publish' => (int) ( $posts->publish ?? 0 ),
				'draft'   => (int) ( $posts->draft ?? 0 ),
				'pending' => (int) ( $posts->pending ?? 0 ),
			],
			'pages'    => [
				'publish' => (int) ( $pages->publish ?? 0 ),
				'draft'   => (int) ( $pages->draft ?? 0 ),
				'pending' => (int) ( $pages->pending ?? 0 ),
			],
			'comments' => [
				'approved' => (int) ( $comments->approved ?? 0 ),
				'pending'  => (int) ( $comments->moderated ?? 0 ),
				'spam'     => (int) ( $comments->spam ?? 0 ),
			],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function settings(): array {
		return [
			'permalink_structure' => get_option( 'permalink_structure' ),
			'blog_public'         => (bool) get_option( 'blog_public' ),
			'timezone'            => get_option( 'timezone_string' ) ?: get_option( 'gmt_offset' ),
			'site_title'          => get_bloginfo( 'name' ),
			'tagline'             => get_bloginfo( 'description' ),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function security(): array {
		$on = static fn( string $constant ): bool => defined( $constant ) && constant( $constant );
		return [
			'wp_debug'              => $on( 'WP_DEBUG' ),
			'wp_debug_display'      => $on( 'WP_DEBUG_DISPLAY' ),
			'wp_debug_log'          => $on( 'WP_DEBUG_LOG' ),
			'disallow_file_edit'    => $on( 'DISALLOW_FILE_EDIT' ),
			'disallow_file_mods'    => $on( 'DISALLOW_FILE_MODS' ),
			'force_ssl_admin'       => $on( 'FORCE_SSL_ADMIN' ),
			'xmlrpc_enabled'        => apply_filters( 'xmlrpc_enabled', true ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, read only.
			'file_editor_available' => ! $on( 'DISALLOW_FILE_EDIT' ),
		];
	}

	/**
	 * Scheduled events, and how many timestamp/hook pairs are overdue (as Audit Helper 1.0 counted them).
	 *
	 * @return array{event_count: int, overdue_hooks: int, wp_cron_disabled: bool}
	 */
	private static function cron(): array {
		$cron    = (array) _get_cron_array(); // false on WordPress < 6.1 when empty.
		$count   = 0;
		$overdue = 0;
		$now     = time();
		foreach ( $cron as $timestamp => $hooks ) {
			foreach ( (array) $hooks as $instances ) {
				$count += count( (array) $instances );
				if ( (int) $timestamp < $now ) {
					++$overdue;
				}
			}
		}
		return [
			'event_count'      => $count,
			'overdue_hooks'    => $overdue,
			'wp_cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		];
	}

	/**
	 * @return array{size_bytes: int|null, size_human: string|null}
	 */
	private static function uploads(): array {
		$base = (string) wp_upload_dir()['basedir'];
		if ( '' === $base || ! is_dir( $base ) ) {
			return [
				'size_bytes' => null,
				'size_human' => null,
			];
		}
		$size = Disk::size( $base, self::UPLOADS_FILE_CAP )['bytes'];
		return [
			'size_bytes' => $size,
			'size_human' => (string) size_format( $size, 2 ),
		];
	}
}
