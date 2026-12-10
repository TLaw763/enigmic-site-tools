<?php

namespace Enigmic\SiteTools\Migration\Db;

use RuntimeException;

/**
 * Destination side: creates temp tables from the source schema and inserts exported pages.
 */
final class Importer {

	private const FALLBACK_COLLATION = 'utf8mb4_unicode_520_ci';

	/** @var array<string, bool> */
	private array $collations = [];

	public function __construct( private int $max_packet ) {}

	/**
	 * Rewrites a source CREATE TABLE for the temp name and this server, then runs it.
	 */
	public function create( string $temp, string $source_table, string $create_sql ): void {
		$sql = self::rewrite_create( $temp, $source_table, $create_sql, fn( string $c ): bool => $this->supports( $c ) );
		Sql::exec( 'DROP TABLE IF EXISTS ' . Sql::quote( $temp ) );
		Sql::exec( $sql );
	}

	/**
	 * Pure part of create(), exposed for tests.
	 *
	 * @param callable(string): bool $supports Whether this server knows a collation.
	 */
	public static function rewrite_create( string $temp, string $source_table, string $create_sql, callable $supports ): string {
		$quoted = Sql::quote( $source_table );
		$pos    = strpos( $create_sql, $quoted );
		if ( false === $pos || ! str_starts_with( ltrim( $create_sql ), 'CREATE TABLE' ) ) {
			throw new RuntimeException( "Unexpected schema for $source_table." );
		}
		$sql = substr_replace( $create_sql, Sql::quote( $temp ), $pos, strlen( $quoted ) );

		// Constraint names are unique per database; the live table still has them during import.
		$sql = (string) preg_replace( '/CONSTRAINT `[^`]+` /', '', $sql );

		// MySQL 8 collations that MariaDB and older MySQL lack.
		return (string) preg_replace_callback(
			'/\butf8mb4_0900_\w+|\butf8mb4_uca1400_\w+/',
			static fn( array $m ): string => $supports( $m[0] ) ? $m[0] : self::FALLBACK_COLLATION,
			$sql
		);
	}

	/**
	 * Inserts one exported page (gzip NDJSON, see Exporter::rows) into $temp.
	 */
	public function insert_page( string $file, string $temp, string $suffix, RowTransformer $transformer ): int {
		$in = gzopen( $file, 'rb' );
		if ( false === $in ) {
			throw new RuntimeException( 'Cannot read downloaded rows.' );
		}

		$head = json_decode( (string) gzgets( $in ), true );
		if ( ! is_array( $head ) || ! isset( $head['columns'] ) || ! is_array( $head['columns'] ) ) {
			gzclose( $in );
			throw new RuntimeException( "Corrupt row page for $suffix." );
		}
		/** @var list<string> $columns */
		$columns = array_map( 'strval', $head['columns'] );
		if ( ! $columns ) {
			gzclose( $in );
			return 0;
		}

		$prefix = 'INSERT INTO ' . Sql::quote( $temp ) . ' (' . implode( ', ', array_map( [ Sql::class, 'quote' ], $columns ) ) . ') VALUES ';
		$limit  = max( 64 * 1024, (int) ( $this->max_packet * 0.5 ) );
		$values = [];
		$size   = strlen( $prefix );
		$count  = 0;

		while ( false !== ( $line = gzgets( $in ) ) && '' !== $line ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$row = json_decode( $line, true );
			if ( ! is_array( $row ) || count( $row ) !== count( $columns ) ) {
				gzclose( $in );
				throw new RuntimeException( "Corrupt row in $suffix." );
			}
			foreach ( $row as $i => $value ) {
				if ( is_array( $value ) && isset( $value['b'] ) ) {
					$row[ $i ] = [ 'b' => (string) base64_decode( (string) $value['b'] ) ];
				}
			}

			$row = $transformer->transform( $suffix, $columns, $row );
			if ( null === $row ) {
				continue;
			}

			$tuple = '(' . implode( ',', array_map( [ self::class, 'literal' ], $row ) ) . ')';
			if ( $values && $size + strlen( $tuple ) + 1 > $limit ) {
				Sql::exec( $prefix . implode( ',', $values ) );
				$values = [];
				$size   = strlen( $prefix );
			}
			$values[] = $tuple;
			$size    += strlen( $tuple ) + 1;
			++$count;
		}
		gzclose( $in );

		if ( $values ) {
			Sql::exec( $prefix . implode( ',', $values ) );
		}
		return $count;
	}

	/**
	 * @param string|null|array{b: string} $value
	 */
	private static function literal( $value ): string {
		if ( null === $value ) {
			return 'NULL';
		}
		if ( is_array( $value ) ) {
			return '' === $value['b'] ? "''" : '0x' . bin2hex( $value['b'] );
		}
		return "'" . Sql::escape( $value ) . "'";
	}

	private function supports( string $collation ): bool {
		return $this->collations[ $collation ] ??= Sql::supports_collation( $collation );
	}
}
