<?php

namespace Enigmic\SiteTools\Core;

use Enigmic\SiteTools\Core\Admin\Shell;
use Enigmic\SiteTools\Core\Cli\ModulesCommand;
use Enigmic\SiteTools\Monitor\Monitor;

/**
 * Boots the parts every site gets (updates, admin shell, module switches), then each module
 * that is switched on and supported here.
 */
final class Plugin {

	public const SLUG = 'enigmic-site-tools';

	public static function boot(): void {
		// Updates run everywhere (cron included) so sites pick up fixes even when nobody opens wp-admin.
		Updater::register();
		Upgrade::register();

		if ( is_admin() ) {
			Shell::register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'enigmic modules', ModulesCommand::class );
		}

		Monitor::boot(); // Always on.

		if ( Modules::active( Modules::MIGRATION ) ) {
			\Enigmic\SiteTools\Migration\Plugin::boot();
		}
	}

	public static function activate(): void {
		Monitor::activate();
		// Replace the old plugins only once WordPress has saved this activation: some versions
		// write back the active_plugins list they read before the activation hook ran.
		add_action(
			'activated_plugin',
			static function ( $plugin ): void {
				if ( self::basename() === $plugin ) {
					Upgrade::run();
				}
			}
		);
	}

	/**
	 * This plugin's "folder/file.php" as WordPress knows it (respects symlinked installs and a
	 * renamed folder). Outside WordPress (unit tests) it falls back to the default slug.
	 */
	public static function basename(): string {
		if ( defined( 'ENIGMIC_ST_FILE' ) && function_exists( 'plugin_basename' ) ) {
			return plugin_basename( ENIGMIC_ST_FILE );
		}
		return self::SLUG . '/' . self::SLUG . '.php';
	}

	/** This plugin's folder under wp-content/plugins. */
	public static function folder(): string {
		return dirname( self::basename() );
	}

	/** The Site Tools admin screen, optionally on one tab. Built from admin_url(): works on admin-post.php too. */
	public static function admin_url( string $tab = '' ): string {
		$args = [ 'page' => self::SLUG ];
		if ( '' !== $tab ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}
}
