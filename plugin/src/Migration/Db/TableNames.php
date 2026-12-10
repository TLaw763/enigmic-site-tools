<?php

namespace Enigmic\SiteTools\Migration\Db;

/**
 * Table naming for a job: which tables belong to a site, and their temp/snapshot names.
 * Pure (no WordPress).
 *
 *   live      <prefix><suffix>          wp_posts
 *   temp      emt_<short>_<suffix>      emt_a1b2c3_posts      imported from the source
 *   snapshot  rb_<short>_<suffix>       rb_a1b2c3_posts       the destination before the swap
 *   undone    rbn_<short>_<suffix>      rbn_a1b2c3_posts      the migrated site after an undo
 */
final class TableNames {

	public const MAX_LENGTH = 64;

	public function __construct( private string $short ) {
		if ( ! preg_match( '/^[a-z0-9]{6}$/', $short ) ) {
			throw new \InvalidArgumentException( 'Job short id must be 6 lowercase alphanumerics.' );
		}
	}

	public function temp( string $suffix ): string {
		return self::fit( 'emt_' . $this->short . '_', $suffix );
	}

	public function snapshot( string $suffix ): string {
		return self::fit( 'rb_' . $this->short . '_', $suffix );
	}

	public function undone( string $suffix ): string {
		return self::fit( 'rbn_' . $this->short . '_', $suffix );
	}

	/**
	 * Tables in $all that belong to the site using $prefix, as suffix => table name.
	 *
	 * Excludes our own job tables, other installs sharing the database whose prefix starts
	 * with ours (wp_ vs wp_staging_: detected by their own <prefix>options table), and
	 * multisite subsite tables (wp_2_posts).
	 *
	 * @param list<string> $all
	 * @return array<string, string>
	 */
	public static function belonging( string $prefix, array $all ): array {
		$other_prefixes = [];
		foreach ( $all as $table ) {
			if ( str_starts_with( $table, $prefix ) && str_ends_with( $table, '_options' ) && $table !== $prefix . 'options' ) {
				$other_prefixes[] = substr( $table, 0, -strlen( 'options' ) );
			}
		}

		$tables = [];
		foreach ( $all as $table ) {
			if ( ! str_starts_with( $table, $prefix ) || self::is_job_table( $table ) ) {
				continue;
			}
			foreach ( $other_prefixes as $other ) {
				if ( str_starts_with( $table, $other ) ) {
					continue 2;
				}
			}
			$suffix = substr( $table, strlen( $prefix ) );
			if ( '' === $suffix || preg_match( '/^\d+_/', $suffix ) ) {
				continue;
			}
			$tables[ $suffix ] = $table;
		}
		ksort( $tables );
		return $tables;
	}

	public static function is_job_table( string $table ): bool {
		return 1 === preg_match( '/^(?:emt|rb|rbn)_[a-z0-9]{6}_/', $table );
	}

	/**
	 * Keeps names within MySQL's 64-character limit by hashing the tail of long suffixes.
	 */
	private static function fit( string $head, string $suffix ): string {
		$name = $head . $suffix;
		if ( strlen( $name ) <= self::MAX_LENGTH ) {
			return $name;
		}
		$keep = self::MAX_LENGTH - strlen( $head ) - 9;
		return $head . substr( $suffix, 0, $keep ) . '_' . substr( md5( $suffix ), 0, 8 );
	}
}
