<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Db\Importer;
use Enigmic\SiteTools\Migration\Db\Replacer;
use Enigmic\SiteTools\Migration\Db\RowTransformer;
use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Transport\Client;

/**
 * Imports each source table into a temp table (emt_<short>_<suffix>), page by page, with
 * search & replace applied on the way in. Live tables are not touched.
 */
final class Database implements Step {

	private const MIN_BYTES = 256 * 1024;
	private const MAX_BYTES = 16 * 1024 * 1024;

	public function run( Job $job, Deadline $deadline ): bool {
		$client = new Client( $job->source_key(), (string) $job->get( 'mode' ) );
		$plan   = (array) $job->get( 'plan' );
		$dest   = (array) $job->get( 'dest' );
		$names  = $job->names();

		/** @var list<string> $import */
		$import = (array) $plan['import'];
		/** @var array<string, array{table: string, pk: list<string>}> $source_tables */
		$source_tables = (array) $plan['source_tables'];

		$cursor = (array) $job->get( 'cursor', [] ) + [
			'index'     => 0,
			'created'   => false,
			'after'     => null,
			'dirty'     => false,
			'max_bytes' => 2 * 1024 * 1024,
		];

		$transformer = new RowTransformer(
			Replacer::for_migration( (array) $plan['urls'], (array) $plan['paths'] ),
			(string) $plan['source_prefix'],
			(string) $dest['prefix']
		);
		$importer    = new Importer( (int) $job->get( 'max_packet', 1048576 ) );

		while ( $deadline->has( 6 ) ) {
			if ( $cursor['index'] >= count( $import ) ) {
				$job->log( 'All tables imported.' );
				return true;
			}

			$suffix = $import[ $cursor['index'] ];
			$temp   = $names->temp( $suffix );

			if ( ! $cursor['created'] ) {
				$schema = $client->json( '/db/schema', [ 'suffix' => $suffix ] );
				$importer->create( $temp, $source_tables[ $suffix ]['table'], (string) $schema['create'] );
				$cursor['created'] = true;
				$cursor['after']   = null;
				$job->set( 'cursor', $cursor );
				$job->save();
			}

			// A request killed mid-page leaves rows past the cursor: remove them (or, without a
			// primary key to find them by, start the table over) so the page can be re-imported.
			if ( $cursor['dirty'] ) {
				$pk = $source_tables[ $suffix ]['pk'];
				if ( ! $pk ) {
					$cursor['created'] = false;
					$cursor['dirty']   = false;
					continue;
				}
				self::delete_after( $temp, $pk, $cursor['after'] );
			}
			$cursor['dirty'] = true;
			$job->set( 'cursor', $cursor );
			$job->save();

			$started  = microtime( true );
			$tmp      = $job->dir() . '/rows.gz';
			$response = $client->download(
				'/db/rows',
				[
					'suffix'    => $suffix,
					'after'     => (string) wp_json_encode( $cursor['after'] ),
					'limit'     => 5000,
					'max_bytes' => (int) $cursor['max_bytes'],
				],
				$tmp,
				90
			);
			$rows     = $importer->insert_page( $tmp, $temp, $suffix, $transformer );
			unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

			$progress = (array) $job->get( 'progress' );
			$job->progress( [ 'rows_done' => (int) ( $progress['rows_done'] ?? 0 ) + $rows ] );

			$cursor['dirty'] = false;
			$cursor['after'] = json_decode( (string) ( $response['headers']['x-enigmic-last'] ?? 'null' ), true );
			if ( '1' === ( $response['headers']['x-enigmic-eof'] ?? '0' ) ) {
				++$cursor['index'];
				$cursor['created'] = false;
				$cursor['after']   = null;
				$job->progress( [ 'tables_done' => $cursor['index'] ] );
			}

			$elapsed             = max( 0.2, microtime( true ) - $started );
			$cursor['max_bytes'] = (int) max( self::MIN_BYTES, min( self::MAX_BYTES, $cursor['max_bytes'] * max( 0.5, min( 2.0, 4.0 / $elapsed ) ) ) );

			$report                                     = (array) $job->get( 'report', [] );
			$report['broken_serialized']                = (int) ( $report['broken_serialized'] ?? 0 ) + $transformer->replacer()->broken_serialized;
			$transformer->replacer()->broken_serialized = 0;
			$job->set( 'report', $report );

			$job->set( 'cursor', $cursor );
			$job->save();
			$deadline->worked();
		}
		return false;
	}

	/**
	 * @param list<string>     $pk
	 * @param list<string>|null $after
	 */
	private static function delete_after( string $temp, array $pk, $after ): void {
		$sql = 'DELETE FROM ' . Sql::quote( $temp );
		if ( is_array( $after ) && count( $after ) === count( $pk ) ) {
			$cols   = implode( ', ', array_map( [ Sql::class, 'quote' ], $pk ) );
			$values = implode( ', ', array_map( static fn( $v ) => "'" . Sql::escape( (string) $v ) . "'", $after ) );
			$sql   .= " WHERE ($cols) > ($values)";
		}
		Sql::exec( $sql );
	}
}
