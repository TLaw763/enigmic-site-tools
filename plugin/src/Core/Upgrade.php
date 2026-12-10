<?php

namespace Enigmic\SiteTools\Core;

use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Support\DataDir;
use Enigmic\SiteTools\Monitor\Auth;

/**
 * Takes over from the plugins Site Tools replaces: Enigmic Audit Helper and Enigmic Migration.
 *
 * Runs on activation, and on admin_init while either is still active. Options, data dir and
 * tables are shared and need no conversion; the old plugins are deactivated, never deleted.
 * While an old Enigmic Migration has a migration in progress nothing is taken over, and Site
 * Tools' own Migration module stays unloaded so the two never answer the same requests.
 */
final class Upgrade {

	public const AUDIT     = 'enigmic-audit/enigmic-audit.php';
	public const MIGRATION = 'enigmic-migration/enigmic-migration.php';

	public const NAMES = [
		self::AUDIT     => 'Enigmic Audit Helper',
		self::MIGRATION => 'Enigmic Migration',
	];

	private const NOTICE = 'enigmic_upgrade_notice';

	/** The monitoring key, saved while Enigmic Audit Helper's uninstall.php deletes it. */
	private static ?string $saved_key = null;

	public static function register(): void {
		add_action( 'pre_uninstall_plugin', [ self::class, 'before_uninstall' ] );
		add_action( 'delete_plugin', [ self::class, 'after_uninstall' ] );
		if ( is_admin() ) {
			add_action( 'admin_init', [ self::class, 'maybe_run' ] );
			add_action( 'admin_notices', [ self::class, 'notices' ] );
		}
	}

	/** Listed as active and actually installed (a migration can leave a dangling entry). */
	public static function legacy_active( string $file ): bool {
		$listed = in_array( $file, (array) get_option( 'active_plugins', [] ), true )
			|| ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', [] ) )[ $file ] ) );
		return $listed && is_file( WP_PLUGIN_DIR . '/' . $file );
	}

	/**
	 * @return list<string> The replaced plugins that are still active.
	 */
	public static function legacy(): array {
		return array_values( array_filter( array_keys( self::NAMES ), [ self::class, 'legacy_active' ] ) );
	}

	/**
	 * Why the takeover has to wait; empty when it can go ahead.
	 */
	public static function blocker(): string {
		if ( ! self::legacy_active( self::MIGRATION ) || null === DataDir::existing() ) {
			return '';
		}
		$job = Job::current();
		if ( null !== $job && in_array( $job->status(), [ Job::RUNNING, Job::WAITING, Job::FAILED ], true ) ) {
			return 'Enigmic Site Tools is waiting to replace Enigmic Migration: a migration is in progress on this site. Finish or cancel it in Enigmic Migration first; Site Tools then takes over on the next admin page.';
		}
		return '';
	}

	public static function maybe_run(): void {
		if ( self::legacy() && current_user_can( 'activate_plugins' ) ) {
			self::run();
		}
	}

	/**
	 * @return list<string> Files of the plugins replaced now (empty if none, or if blocked).
	 */
	public static function run(): array {
		$legacy = self::legacy();
		if ( ! $legacy || '' !== self::blocker() ) {
			return [];
		}
		$had_migration = in_array( self::MIGRATION, $legacy, true );

		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( $legacy as $file ) {
			deactivate_plugins( $file, false, is_multisite() && is_plugin_active_for_network( $file ) );
		}

		Auth::ensure_key(); // Keeps the Audit Helper's key; creates one if there was none.
		if ( $had_migration ) {
			try {
				Modules::set( Modules::MIGRATION, true );
			} catch ( \RuntimeException $e ) {
				// Unsupported here (e.g. WordPress < 6.4): the Overview tab explains.
				unset( $e );
			}
		}

		update_option( self::NOTICE, $legacy, false );
		return $legacy;
	}

	public static function notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$blocker = self::blocker();
		if ( '' !== $blocker ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $blocker ) );
		}
		$replaced = get_option( self::NOTICE );
		if ( is_array( $replaced ) && $replaced ) {
			delete_option( self::NOTICE );
			$names = array_map( static fn( $file ): string => self::NAMES[ $file ] ?? (string) $file, $replaced );
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html( 'Enigmic Site Tools replaced ' . implode( ' and ', $names ) . '. ' . ( count( $names ) > 1 ? 'They are' : 'It is' ) . ' deactivated and can be deleted from the Plugins screen; settings, the monitoring key and any migration snapshots are kept.' )
			);
		}
	}

	/**
	 * @param string $plugin Plugin file being uninstalled.
	 */
	public static function before_uninstall( $plugin ): void {
		if ( self::AUDIT === $plugin ) {
			self::$saved_key = Auth::key();
		}
	}

	/**
	 * @param string $plugin Plugin file being deleted (its uninstall.php has run).
	 */
	public static function after_uninstall( $plugin ): void {
		if ( self::AUDIT === $plugin && null !== self::$saved_key && '' !== self::$saved_key && '' === Auth::key() ) {
			update_option( Auth::OPTION, self::$saved_key, false );
		}
		self::$saved_key = null;
	}
}
