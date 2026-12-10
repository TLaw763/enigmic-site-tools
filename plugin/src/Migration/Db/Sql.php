<?php

namespace Enigmic\SiteTools\Migration\Db;

use RuntimeException;

/**
 * Direct statements on WordPress's connection. Bulk inserts and DDL go straight to mysqli
 * (skipping wpdb's per-query charset scanning, which is slow on multi-megabyte inserts);
 * the session keeps the sql_mode WordPress set, so zero dates still import.
 */
final class Sql {

	public static function exec( string $sql ): void {
		global $wpdb;
		$dbh = $wpdb->dbh;
		if ( $dbh instanceof \mysqli ) {
			if ( false === mysqli_query( $dbh, $sql ) ) {
				throw new RuntimeException( 'Database error: ' . mysqli_error( $dbh ) . ' [' . substr( $sql, 0, 200 ) . ']' );
			}
			return;
		}
		if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Callers build SQL from quoted identifiers and escaped values.
			throw new RuntimeException( 'Database error: ' . $wpdb->last_error . ' [' . substr( $sql, 0, 200 ) . ']' );
		}
	}

	public static function escape( string $value ): string {
		global $wpdb;
		$dbh = $wpdb->dbh;
		if ( $dbh instanceof \mysqli ) {
			return mysqli_real_escape_string( $dbh, $value );
		}
		return $wpdb->remove_placeholder_escape( $wpdb->_real_escape( $value ) );
	}

	/**
	 * All table names in the database starting with $prefix.
	 *
	 * @return list<string>
	 */
	public static function tables( string $prefix ): array {
		global $wpdb;
		return array_values( array_map( 'strval', $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) ) ?: [] ) );
	}

	public static function exists( string $table ): bool {
		return in_array( $table, self::tables( $table ), true );
	}

	public static function quote( string $identifier ): string {
		return Exporter::quote( $identifier );
	}

	/**
	 * One atomic multi-table RENAME.
	 *
	 * @param array<string, string> $renames from => to
	 */
	public static function rename( array $renames ): void {
		if ( ! $renames ) {
			return;
		}
		$parts = [];
		foreach ( $renames as $from => $to ) {
			$parts[] = self::quote( $from ) . ' TO ' . self::quote( $to );
		}
		self::exec( 'RENAME TABLE ' . implode( ', ', $parts ) );
	}

	public static function supports_collation( string $collation ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( 'SHOW COLLATION LIKE %s', $collation ) );
	}

	public static function max_packet(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT @@max_allowed_packet' ) ?: 1048576;
	}
}
