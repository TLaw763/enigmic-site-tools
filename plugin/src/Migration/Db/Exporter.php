<?php

namespace Enigmic\SiteTools\Migration\Db;

use Enigmic\SiteTools\Core\Plugin;
use RuntimeException;

/**
 * Source side: table inventory and keyset-paginated row export.
 *
 * Rows are streamed from MySQL unbuffered (one at a time) and capped by bytes, so a page of
 * large rows (Elementor data, serialized options) can't exhaust PHP memory.
 *
 * Page format (gzip NDJSON): first line {"columns": [...]}, then one JSON array per row.
 * Values are strings or null; bytes that are not valid UTF-8 are sent as {"b": base64}.
 */
final class Exporter {

	/**
	 * Tables belonging to this site with their primary keys and approximate size.
	 *
	 * @return array<string, array{table: string, rows: int, bytes: int, pk: list<string>}>
	 */
	public static function inventory(): array {
		global $wpdb;

		$status  = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ), ARRAY_A ) ?: [];
		$by_name = [];
		foreach ( $status as $row ) {
			$by_name[ (string) $row['Name'] ] = $row;
		}

		$tables = [];
		foreach ( TableNames::belonging( $wpdb->prefix, array_keys( $by_name ) ) as $suffix => $table ) {
			$row               = $by_name[ $table ];
			$tables[ $suffix ] = [
				'table' => $table,
				'rows'  => (int) $row['Rows'],
				'bytes' => (int) $row['Data_length'] + (int) $row['Index_length'],
				'pk'    => self::primary_key( $table ),
			];
		}
		return $tables;
	}

	/**
	 * One table of this site by suffix, or null if it doesn't belong to the site.
	 *
	 * @return array{table: string, pk: list<string>}|null
	 */
	public static function table( string $suffix ): ?array {
		global $wpdb;
		$table = $wpdb->prefix . $suffix;
		$all   = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ) ?: [];
		if ( '' === $suffix || ( TableNames::belonging( $wpdb->prefix, $all )[ $suffix ] ?? null ) !== $table ) {
			return null;
		}
		return [
			'table' => $table,
			'pk'    => self::primary_key( $table ),
		];
	}

	/**
	 * @return list<string>
	 */
	public static function primary_key( string $table ): array {
		global $wpdb;
		$keys = $wpdb->get_results( 'SHOW KEYS FROM ' . self::quote( $table ) . " WHERE Key_name = 'PRIMARY'", ARRAY_A ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifier quoted; no values.
		usort( $keys, static fn( $a, $b ) => (int) $a['Seq_in_index'] <=> (int) $b['Seq_in_index'] );
		return array_map( static fn( $k ) => (string) $k['Column_name'], $keys );
	}

	public static function schema( string $table ): string {
		global $wpdb;
		$row = $wpdb->get_row( 'SHOW CREATE TABLE ' . self::quote( $table ), ARRAY_N ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifier quoted; no values.
		if ( ! is_array( $row ) || ! isset( $row[1] ) ) {
			throw new RuntimeException( "Cannot read schema of $table." );
		}
		return (string) $row[1];
	}

	/**
	 * @param list<string>           $pk    Primary key columns; empty means offset pagination.
	 * @param list<string>|int|null  $after Last primary key values (or row offset when no PK); null to start.
	 * @return array{body: string, rows: int, last: list<string>|int|null, eof: bool}
	 */
	public static function rows( string $table, array $pk, $after, int $limit, int $max_bytes ): array {
		global $wpdb;

		$limit = max( 1, min( 10000, $limit ) );
		$sql   = 'SELECT * FROM ' . self::quote( $table );

		if ( $pk ) {
			if ( is_array( $after ) && count( $after ) === count( $pk ) ) {
				$cols  = implode( ', ', array_map( [ self::class, 'quote' ], $pk ) );
				$marks = implode( ', ', array_fill( 0, count( $pk ), '%s' ) );
				$sql  .= $wpdb->prepare( " WHERE ($cols) > ($marks)", ...$after ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Identifiers quoted; values prepared.
			}
			$sql .= ' ORDER BY ' . implode( ', ', array_map( [ self::class, 'quote' ], $pk ) ) . ' LIMIT ' . $limit;
		} else {
			$offset = is_int( $after ) ? $after : 0;
			$sql   .= ' LIMIT ' . $offset . ', ' . $limit;
		}

		$ctx     = deflate_init( ZLIB_ENCODING_GZIP, [ 'level' => 6 ] );
		$body    = '';
		$bytes   = 0;
		$count   = 0;
		$last    = null;
		$columns = null;

		$family = self::plugin_files();
		foreach ( self::stream( $sql ) as $row ) {
			if ( ActivePlugins::OPTION === ( $row['option_name'] ?? null ) && isset( $row['option_value'] ) && str_ends_with( $table, 'options' ) ) {
				$row['option_value'] = ActivePlugins::for_export( (string) $row['option_value'], $family );
			}
			if ( null === $columns ) {
				$columns = array_keys( $row );
				$body   .= deflate_add( $ctx, self::json( [ 'columns' => $columns ] ) . "\n", ZLIB_NO_FLUSH );
			}
			$values = [];
			foreach ( $row as $value ) {
				$values[] = ( null === $value || mb_check_encoding( (string) $value, 'UTF-8' ) ) ? $value : [ 'b' => base64_encode( (string) $value ) ];
			}
			$line   = self::json( $values ) . "\n";
			$body  .= deflate_add( $ctx, $line, ZLIB_NO_FLUSH );
			$bytes += strlen( $line );
			++$count;
			$last = $pk ? array_map( static fn( $col ) => (string) $row[ $col ], $pk ) : null;

			if ( $bytes >= $max_bytes ) {
				break;
			}
		}

		if ( null === $columns ) {
			$body .= deflate_add( $ctx, self::json( [ 'columns' => [] ] ) . "\n", ZLIB_NO_FLUSH );
		}
		$body .= deflate_add( $ctx, '', ZLIB_FINISH );

		if ( ! $pk ) {
			$last = ( is_int( $after ) ? $after : 0 ) + $count;
		}

		return [
			'body' => $body,
			'rows' => $count,
			'last' => $last ?? $after,
			// Fewer rows than asked for, without hitting the byte cap, means the table is done.
			'eof'  => $count < $limit && $bytes < $max_bytes,
		];
	}

	/**
	 * This site's own plugin file first, then the family's other files.
	 *
	 * @return list<string>
	 */
	private static function plugin_files(): array {
		return array_values( array_unique( array_merge( [ Plugin::basename() ], ActivePlugins::FAMILY ) ) );
	}

	public static function quote( string $identifier ): string {
		return '`' . str_replace( '`', '``', $identifier ) . '`';
	}

	/**
	 * Rows one at a time: unbuffered mysqli when available, else small buffered pages.
	 *
	 * @return \Generator<int, array<string, string|null>>
	 */
	private static function stream( string $sql ): \Generator {
		global $wpdb;

		$dbh = $wpdb->dbh;
		if ( $dbh instanceof \mysqli ) {
			$result = mysqli_query( $dbh, $sql, MYSQLI_USE_RESULT );
			if ( false === $result ) {
				throw new RuntimeException( 'Export query failed: ' . mysqli_error( $dbh ) );
			}
			try {
				while ( null !== ( $row = mysqli_fetch_assoc( $result ) ) && false !== $row ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
					yield $row;
				}
			} finally {
				// Drains the rest of an unbuffered result (bounded by LIMIT) so the connection is reusable.
				mysqli_free_result( $result );
			}
			return;
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from quoted identifiers and prepared values above.
		if ( null === $rows && '' !== $wpdb->last_error ) {
			throw new RuntimeException( 'Export query failed: ' . $wpdb->last_error );
		}
		foreach ( $rows ?: [] as $row ) {
			yield $row;
		}
	}

	/**
	 * @param mixed $data
	 */
	private static function json( $data ): string {
		return (string) json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}
}
