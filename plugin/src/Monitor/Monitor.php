<?php

namespace Enigmic\SiteTools\Monitor;

use Enigmic\SiteTools\Core\Upgrade;

/**
 * The Monitor module (always on): the read-only endpoint Enigmic Monitor audits, formerly
 * the Enigmic Audit Helper plugin.
 */
final class Monitor {

	public static function boot(): void {
		Rest::register();

		if ( is_admin() ) {
			add_action(
				'admin_init',
				static function (): void {
					Auth::ensure_key();
				}
			);
			add_action( 'admin_post_enigmic_monitor_regenerate_key', [ Admin::class, 'handle_regenerate' ] );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'enigmic monitor', Cli\Command::class );
		}
	}

	public static function activate(): void {
		Auth::ensure_key();
	}

	/** True while the old Enigmic Audit Helper plugin is active alongside Site Tools. */
	public static function legacy_active(): bool {
		return Upgrade::legacy_active( Upgrade::AUDIT );
	}
}
