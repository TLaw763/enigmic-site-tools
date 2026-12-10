<?php

namespace Enigmic\SiteTools\Shared;

/**
 * What is installed on this site: WordPress, PHP, theme, plugins. One source for the Monitor
 * collector, Migration's /inventory and its readiness report. Read-only; works on WordPress 5.8+.
 */
final class Inventory {

	/**
	 * @return array{version: string, update_available: bool, update_version: string|null, multisite: bool, language: string, home_url: string, site_url: string}
	 */
	public static function core(): array {
		self::load_admin_functions();
		$updates   = get_core_updates();
		$update    = is_array( $updates ) && isset( $updates[0] ) ? $updates[0] : null;
		$available = is_object( $update ) && ! empty( $update->response ) && 'upgrade' === $update->response;

		return [
			'version'          => (string) get_bloginfo( 'version' ),
			'update_available' => $available,
			'update_version'   => $available && isset( $update->version ) ? (string) $update->version : null,
			'multisite'        => is_multisite(),
			'language'         => get_locale(),
			'home_url'         => home_url( '/' ),
			'site_url'         => site_url( '/' ),
		];
	}

	/**
	 * The active theme (child theme if any).
	 *
	 * @return array{name: string, version: string, stylesheet: string, template: string, parent: string|null, update_available: bool, update_version: string|null}
	 */
	public static function theme(): array {
		self::load_admin_functions();
		$theme      = wp_get_theme();
		$parent     = $theme->parent();
		$updates    = get_theme_updates();
		$stylesheet = $theme->get_stylesheet();
		$has_update = isset( $updates[ $stylesheet ] );

		return [
			'name'             => (string) $theme->get( 'Name' ),
			'version'          => (string) $theme->get( 'Version' ),
			'stylesheet'       => $stylesheet,
			'template'         => $theme->get_template(),
			'parent'           => $parent ? (string) $parent->get( 'Name' ) : null,
			'update_available' => $has_update,
			'update_version'   => $has_update ? ( $updates[ $stylesheet ]->update['new_version'] ?? null ) : null,
		];
	}

	/**
	 * Installed plugins, sorted by name.
	 *
	 * @return list<array{file: string, name: string, version: string, active: bool, author: string, update_available: bool, update_version: string|null}>
	 */
	public static function plugins(): array {
		self::load_admin_functions();
		$active  = (array) get_option( 'active_plugins', [] );
		$updates = get_plugin_updates();
		$plugins = [];
		foreach ( get_plugins() as $file => $data ) {
			$plugins[] = [
				'file'             => (string) $file,
				'name'             => (string) ( $data['Name'] ?? $file ),
				'version'          => (string) ( $data['Version'] ?? '' ),
				'active'           => in_array( $file, $active, true ),
				'author'           => wp_strip_all_tags( $data['Author'] ?? '' ),
				'update_available' => isset( $updates[ $file ] ),
				'update_version'   => $updates[ $file ]->update->new_version ?? null,
			];
		}
		usort( $plugins, static fn( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] ) );
		return $plugins;
	}

	/**
	 * Every entry of active_plugins => its name; the file itself when the plugin's files are missing.
	 *
	 * @return array<string, string>
	 */
	public static function active_plugins(): array {
		self::load_admin_functions();
		$all    = get_plugins();
		$active = [];
		foreach ( (array) get_option( 'active_plugins', [] ) as $file ) {
			$active[ (string) $file ] = (string) ( $all[ $file ]['Name'] ?? $file );
		}
		return $active;
	}

	/**
	 * @return list<array{file: string, name: string, version: string}>
	 */
	public static function mu_plugins(): array {
		self::load_admin_functions();
		$result = [];
		foreach ( get_mu_plugins() as $file => $data ) {
			$result[] = [
				'file'    => (string) $file,
				'name'    => (string) ( $data['Name'] ?? $file ),
				'version' => (string) ( $data['Version'] ?? '' ),
			];
		}
		return $result;
	}

	/** get_plugins() and the update functions live in wp-admin includes, not loaded on REST/cron requests. */
	private static function load_admin_functions(): void {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'get_core_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
	}
}
