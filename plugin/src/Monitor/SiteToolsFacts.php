<?php

namespace Enigmic\SiteTools\Monitor;

use Enigmic\SiteTools\Core\Modules;
use Enigmic\SiteTools\Core\Requirements;
use Enigmic\SiteTools\Core\Upgrade;
use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Support\DataDir;
use Enigmic\SiteTools\Shared\Disk;

/**
 * Site Tools facts Enigmic Monitor can alert on: module state, open connection keys, a
 * migration in progress, snapshots left on the server (forgotten multi-GB rollbacks fill small
 * hosts), and emergency restore pages in the web root.
 *
 * Served only under the audit key, and still without secrets: no key labels or secrets, no
 * emergency page names. Never creates the data dir.
 */
final class SiteToolsFacts {

	/** Files counted per snapshot before its size is reported as partial. */
	private const SNAPSHOT_FILE_CAP = 20000;

	/**
	 * @return array<string, mixed>
	 */
	public static function collect(): array {
		$data = DataDir::existing();
		return [
			'version'               => ENIGMIC_ST_VERSION,
			'build'                 => ENIGMIC_ST_BUILD,
			'modules'               => [
				'monitoring' => true,
				'migration'  => Modules::active( Modules::MIGRATION ),
			],
			'migration_blockers'    => Requirements::blockers( Modules::MIGRATION ),
			'legacy_plugins_active' => array_map( static fn( string $file ): string => Upgrade::NAMES[ $file ], Upgrade::legacy() ),
			'source_keys'           => self::source_keys(),
			'current_migration'     => null === $data ? null : self::current_migration(),
			'snapshots'             => self::snapshots( $data, self::snapshot_tables() ),
			'emergency_pages'       => self::emergency_pages( untrailingslashit( ABSPATH ) ),
		];
	}

	/**
	 * @return array{active: int, next_expiry: string|null}
	 */
	private static function source_keys(): array {
		$expiries = array_map( static fn( array $key ): int => (int) $key['expires'], Keys::all() );
		return [
			'active'      => count( $expiries ),
			'next_expiry' => $expiries ? gmdate( 'c', min( $expiries ) ) : null,
		];
	}

	/**
	 * @return array{status: string, step: string, updated: string}|null
	 */
	private static function current_migration(): ?array {
		$job = Job::current();
		if ( null === $job ) {
			return null;
		}
		return [
			'status'  => $job->status(),
			'step'    => $job->step(),
			'updated' => gmdate( 'c', (int) $job->get( 'updated', 0 ) ),
		];
	}

	/**
	 * Snapshot and kept-aside tables (rb_<short>_*, rbn_<short>_*), bytes per job short id.
	 *
	 * @return array<string, int>
	 */
	private static function snapshot_tables(): array {
		global $wpdb;
		$rows  = $wpdb->get_results( "SELECT TABLE_NAME AS name, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE 'rb\\_%' OR TABLE_NAME LIKE 'rbn\\_%')", ARRAY_A ) ?: []; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$bytes = [];
		foreach ( $rows as $row ) {
			if ( preg_match( '/^rbn?_([a-z0-9]{6})_/', (string) $row['name'], $m ) ) {
				$bytes[ $m[1] ] = ( $bytes[ $m[1] ] ?? 0 ) + (int) $row['bytes'];
			}
		}
		return $bytes;
	}

	/**
	 * Pure apart from reading $data, for tests.
	 *
	 * @param array<string, int> $table_bytes Per job short id.
	 * @return array{count: int, bytes: int, partial: bool, items: list<array<string, mixed>>}
	 */
	public static function snapshots( ?string $data, array $table_bytes ): array {
		$ids  = []; // Short id => job id, from the job and snapshot folders.
		$dirs = []; // Short id => snapshot folder.
		if ( null !== $data ) {
			foreach ( [ 'jobs', 'snapshots' ] as $sub ) {
				foreach ( DataDir::subdirs( "$data/$sub" ) as $dir ) {
					$id                       = basename( $dir );
					$ids[ substr( $id, -6 ) ] = $id;
					if ( 'snapshots' === $sub ) {
						$dirs[ substr( $id, -6 ) ] = $dir;
					}
				}
			}
		}

		$items   = [];
		$total   = 0;
		$partial = false;
		foreach ( array_unique( array_merge( array_keys( $table_bytes ), array_keys( $dirs ) ) ) as $short ) {
			$files   = isset( $dirs[ $short ] ) ? Disk::size( $dirs[ $short ], self::SNAPSHOT_FILE_CAP ) : [
				'bytes'   => 0,
				'partial' => false,
			];
			$job     = isset( $ids[ $short ] ) ? Job::load( $ids[ $short ] ) : null;
			$items[] = [
				'job'         => $ids[ $short ] ?? null,
				'status'      => null !== $job ? $job->status() : null,
				'created'     => null !== $job ? gmdate( 'c', (int) $job->get( 'created', 0 ) ) : null,
				'table_bytes' => $table_bytes[ $short ] ?? 0,
				'file_bytes'  => $files['bytes'],
				'partial'     => $files['partial'],
			];
			$total  += ( $table_bytes[ $short ] ?? 0 ) + $files['bytes'];
			$partial = $partial || $files['partial'];
		}
		return [
			'count'   => count( $items ),
			'bytes'   => $total,
			'partial' => $partial,
			'items'   => $items,
		];
	}

	/**
	 * Emergency restore pages (enigmic-rollback-*.php) in the web root: how many, and the oldest.
	 *
	 * @return array{count: int, oldest: string|null}
	 */
	public static function emergency_pages( string $root ): array {
		$times = [];
		foreach ( scandir( $root ) ?: [] as $name ) {
			if ( str_starts_with( $name, 'enigmic-rollback-' ) && str_ends_with( $name, '.php' ) && is_file( "$root/$name" ) ) {
				$times[] = (int) filemtime( "$root/$name" );
			}
		}
		return [
			'count'  => count( $times ),
			'oldest' => $times ? gmdate( 'c', min( $times ) ) : null,
		];
	}
}
