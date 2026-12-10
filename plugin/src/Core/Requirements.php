<?php

namespace Enigmic\SiteTools\Core;

/**
 * What each module needs from WordPress. The plugin itself installs on WordPress 5.8+ so
 * monitoring works on older sites; modules with higher needs are switched off with a reason.
 */
final class Requirements {

	public const MIGRATION_MIN_WP = '6.4';

	/**
	 * Why the Migration module can't run here; empty when it can. Pure, for tests.
	 *
	 * @return list<string>
	 */
	public static function migration_blockers( string $wp_version, bool $multisite ): array {
		$blockers = [];
		if ( version_compare( $wp_version, self::MIGRATION_MIN_WP, '<' ) ) {
			$blockers[] = 'Needs WordPress ' . self::MIGRATION_MIN_WP . ' or newer (this site runs ' . $wp_version . ').';
		}
		if ( $multisite ) {
			$blockers[] = 'Supports single-site WordPress only; this is a multisite network.';
		}
		return $blockers;
	}

	/**
	 * @return list<string>
	 */
	public static function blockers( string $module ): array {
		if ( Modules::MIGRATION === $module ) {
			return self::migration_blockers( (string) get_bloginfo( 'version' ), is_multisite() );
		}
		return [];
	}
}
