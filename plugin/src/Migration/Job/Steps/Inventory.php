<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Db\TableNames;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Core\Plugin;
use Enigmic\SiteTools\Migration\Transport\Client;
use Enigmic\SiteTools\Shared\Inventory as SiteInventory;

/**
 * Reads the source inventory and decides what moves: tables, URL/path replacements,
 * and what the confirm screen should warn about.
 */
final class Inventory implements Step {

	/**
	 * Destination tables kept as they are: the client's accounts and passwords survive.
	 * Phase 3 replaces this with the data ownership registry.
	 */
	public const KEEP = [ 'users', 'usermeta' ];

	public function run( Job $job, Deadline $deadline ): bool {
		$client    = new Client( $job->source_key(), (string) $job->get( 'mode' ) );
		$inventory = $client->json( '/inventory', [], 60 );
		$dest      = (array) $job->get( 'dest' );

		/** @var array<string, array{table: string, rows: int, bytes: int, pk: list<string>}> $source_tables */
		$source_tables = (array) ( $inventory['tables'] ?? [] );
		$dest_tables   = TableNames::belonging( (string) $dest['prefix'], Sql::tables( (string) $dest['prefix'] ) );

		$keep   = array_values( array_intersect( self::KEEP, array_keys( $dest_tables ) ) );
		$import = array_values( array_diff( array_keys( $source_tables ), $keep ) );
		if ( ! in_array( 'options', $import, true ) || ! in_array( 'posts', $import, true ) ) {
			throw new \RuntimeException( 'The source database has no options or posts table under prefix ' . ( $inventory['prefix'] ?? '?' ) . '.' );
		}

		$db_bytes = 0;
		$no_pk    = [];
		foreach ( $import as $suffix ) {
			$db_bytes += (int) $source_tables[ $suffix ]['bytes'];
			if ( ! $source_tables[ $suffix ]['pk'] ) {
				$no_pk[] = $suffix;
			}
		}

		// Merged: preflight already put its core decision in the plan.
		$job->set(
			'plan',
			[
				'core'          => ( (array) $job->get( 'plan', [] ) )['core'] ?? false,
				'source_prefix' => (string) $inventory['prefix'],
				'source_tables' => $source_tables,
				'import'        => $import,
				'keep'          => $keep,
				'dest_only'     => array_values( array_diff( array_keys( $dest_tables ), array_keys( $source_tables ) ) ),
				'db_bytes'      => $db_bytes,
				'urls'          => self::urls( $inventory, $dest ),
				'paths'         => self::paths( $inventory, $dest ),
			]
		);

		$job->set(
			'report',
			array_merge(
				(array) $job->get( 'report', [] ),
				[
					'source_url'         => (string) $inventory['home'],
					'source_blog_public' => (int) ( $inventory['blog_public'] ?? 1 ),
					'source_theme'       => (string) ( $inventory['theme'] ?? '' ),
					'removed_plugins'    => self::removed_plugins( SiteInventory::active_plugins(), (array) ( $inventory['plugins'] ?? [] ), Plugin::basename() ),
					'tables_without_pk'  => $no_pk,
				]
			)
		);

		$job->progress(
			[
				'tables_total' => count( $import ),
				'db_bytes'     => $db_bytes,
			]
		);
		$job->log( sprintf( '%d tables to import (%s), %d kept from this site (%s).', count( $import ), size_format( $db_bytes ), count( $keep ), implode( ', ', $keep ) ) );
		return true;
	}

	/**
	 * Source URL => destination URL, for home and siteurl, plus the WP Engine domain alias
	 * (example.wpengine.com and example.wpenginepowered.com both appear in content).
	 *
	 * @param array<string, mixed> $source
	 * @param array<string, mixed> $dest
	 * @return array<string, string>
	 */
	public static function urls( array $source, array $dest ): array {
		$urls = [
			untrailingslashit( (string) $source['siteurl'] ) => untrailingslashit( (string) $dest['siteurl'] ),
			untrailingslashit( (string) $source['home'] ) => untrailingslashit( (string) $dest['home'] ),
		];
		foreach ( $urls as $from => $to ) {
			if ( preg_match( '#^(https?://[a-z0-9-]+)\.(wpengine|wpenginepowered)\.com(.*)$#i', $from, $m ) ) {
				$alias          = $m[1] . '.' . ( 'wpengine' === strtolower( $m[2] ) ? 'wpenginepowered' : 'wpengine' ) . '.com' . $m[3];
				$urls[ $alias ] = $urls[ $alias ] ?? $to;
			}
		}
		return $urls;
	}

	/**
	 * @param array<string, mixed> $source
	 * @param array<string, mixed> $dest
	 * @return array<string, string>
	 */
	public static function paths( array $source, array $dest ): array {
		$paths = [ (string) $source['abspath'] => (string) $dest['abspath'] ];
		if ( ! str_starts_with( (string) $source['content_dir'], (string) $source['abspath'] ) ) {
			$paths[ (string) $source['content_dir'] ] = (string) $dest['content_dir'];
		}
		return $paths;
	}

	/**
	 * Plugins active here but not on the source: they disappear when the source's plugins replace ours.
	 *
	 * Pure, for tests.
	 *
	 * @param array<string, string>                                                $dest_active    This site's active plugins, file => name.
	 * @param array<string, array{name?: string, version?: string, active?: bool}> $source_plugins The source's /inventory plugins.
	 * @param string                                                               $own            This plugin's file: it always stays.
	 * @return list<string> Names.
	 */
	public static function removed_plugins( array $dest_active, array $source_plugins, string $own ): array {
		$removed = [];
		foreach ( $dest_active as $file => $name ) {
			if ( $own !== $file && empty( $source_plugins[ $file ]['active'] ) ) {
				$removed[] = $name;
			}
		}
		return $removed;
	}
}
