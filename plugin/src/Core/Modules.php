<?php

namespace Enigmic\SiteTools\Core;

use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Support\DataDir;
use RuntimeException;

/**
 * Optional modules and their on/off switches. Monitoring has no switch (always on).
 *
 * Migration is off on a fresh install. With no stored choice it is on where the site has
 * used Enigmic Migration before (source keys or job history), and it is forced on, and can't
 * be switched off, while a migration or its snapshot exists: Undo and the emergency page
 * must stay reachable.
 */
final class Modules {

	public const MIGRATION = 'migration';
	public const OPTION    = 'enigmic_modules';

	/** @var array<string, string> */
	public const LABELS = [
		self::MIGRATION => 'Migration',
	];

	/**
	 * The decision itself, pure for tests.
	 */
	public static function resolve( ?bool $stored, bool $busy, bool $history ): bool {
		if ( $busy ) {
			return true;
		}
		return $stored ?? $history;
	}

	/** Switched on (or forced on). */
	public static function enabled( string $module ): bool {
		self::known( $module );
		$stored = self::stored();
		return self::resolve(
			array_key_exists( $module, $stored ) ? (bool) $stored[ $module ] : null,
			self::busy( $module ),
			self::history( $module )
		);
	}

	/**
	 * Switched on and supported on this site: the module loads. Not while the old Enigmic
	 * Migration plugin is still active (it would answer the same requests).
	 */
	public static function active( string $module ): bool {
		if ( self::MIGRATION === $module && Upgrade::legacy_active( Upgrade::MIGRATION ) ) {
			return false;
		}
		return self::enabled( $module ) && ! Requirements::blockers( $module );
	}

	/**
	 * @throws RuntimeException When the switch can't change now (unsupported here, or work in progress).
	 */
	public static function set( string $module, bool $on ): void {
		self::known( $module );
		if ( $on ) {
			$blockers = Requirements::blockers( $module );
			if ( $blockers ) {
				throw new RuntimeException( self::LABELS[ $module ] . ' can\'t run on this site: ' . implode( ' ', $blockers ) );
			}
		} elseif ( self::busy( $module ) ) {
			throw new RuntimeException( self::busy_reason( $module ) );
		}
		$stored            = self::stored();
		$stored[ $module ] = $on;
		update_option( self::OPTION, $stored, true );
	}

	/**
	 * Why the module can't be switched off now; empty when it can.
	 */
	public static function busy_reason( string $module ): string {
		if ( self::MIGRATION === $module && self::busy( $module ) ) {
			return 'A migration or its snapshot is still on this site. Finish, undo or cancel it, and delete the snapshot, before switching Migration off.';
		}
		return '';
	}

	private static function busy( string $module ): bool {
		// Checked without DataDir::path(), which would create a data dir on sites that never used Migration.
		return self::MIGRATION === $module && self::data_dir_exists() && null !== Job::current();
	}

	private static function history( string $module ): bool {
		if ( self::MIGRATION !== $module ) {
			return false;
		}
		$data = DataDir::existing();
		return false !== get_option( Keys::OPTION ) || ( null !== $data && is_dir( "$data/jobs" ) );
	}

	private static function data_dir_exists(): bool {
		return null !== DataDir::existing();
	}

	/**
	 * @return array<string, bool>
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION, [] );
		return is_array( $stored ) ? $stored : [];
	}

	private static function known( string $module ): void {
		if ( ! isset( self::LABELS[ $module ] ) ) {
			throw new RuntimeException( "Unknown module '$module'. Known: " . implode( ', ', array_keys( self::LABELS ) ) . '.' );
		}
	}
}
