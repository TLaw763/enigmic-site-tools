<?php

namespace Enigmic\SiteTools\Migration\Rollback;

use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Maintenance;
use Enigmic\SiteTools\Migration\Job\Runner;
use Enigmic\SiteTools\Migration\Support\DataDir;

/**
 * Undo, abort, and cleanup for a job.
 *
 * Undo puts the snapshot back: files are moved back by reversing the journal (the migrated
 * site's files return to staging) and the database is swapped back in one RENAME (the
 * migrated site's tables are kept as rbn_<short>_*). Nothing is deleted.
 */
final class Restorer {

	public static function undo( Job $job ): void {
		Runner::preload();
		Maintenance::on( $job );

		Journal::reverse( $job );

		if ( \Enigmic\SiteTools\Migration\Job\Steps\SwapDb::already_swapped( $job ) ) {
			$prefix = (string) ( (array) $job->get( 'dest' ) )['prefix'];
			$short  = (string) $job->get( 'short' );
			$tables = array_merge( Sql::tables( $prefix ), Sql::tables( "rb_{$short}_" ) );
			Sql::rename( Emergency::undo_renames( $prefix, $short, (array) $job->get( 'db_swap', [] ), $tables ) );
			$job->set( 'db_swapped', false );
		}

		$job->set( 'journal', [] );
		$job->set( 'undone', time() );
		EmergencyPage::remove( $job ); // Its snapshot is live again: nothing left for it to restore.
		$job->set( 'status', Job::ROLLED_BACK );
		$job->save();

		wp_cache_flush();
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		Maintenance::off();
		$job->log( 'Undo complete: this site is back to how it was before the migration.' );
	}

	/**
	 * Abandons a job that hasn't swapped: drops temp tables, deletes staged files.
	 */
	public static function abort( Job $job ): void {
		if ( Runner::past_swap( $job ) ) {
			throw new \RuntimeException( 'This migration already changed the live site; use Undo instead.' );
		}
		foreach ( Sql::tables( 'emt_' . $job->get( 'short' ) . '_' ) as $table ) {
			Sql::exec( 'DROP TABLE IF EXISTS ' . Sql::quote( $table ) );
		}
		Maintenance::off();
		EmergencyPage::remove( $job );
		self::cleanup_staging( $job );
		$job->set( 'status', Job::ABORTED );
		$job->log( 'Migration cancelled. The live site was not changed.' );
		$job->save();
		Job::clear_current();
	}

	/**
	 * Permanently removes a job's snapshot (old site tables and files) and staging.
	 */
	public static function discard( Job $job ): void {
		$short = (string) $job->get( 'short' );
		foreach ( array_merge( Sql::tables( "rb_{$short}_" ), Sql::tables( "rbn_{$short}_" ), Sql::tables( "emt_{$short}_" ) ) as $table ) {
			Sql::exec( 'DROP TABLE IF EXISTS ' . Sql::quote( $table ) );
		}
		DataDir::remove( $job->snapshot_dir() );
		EmergencyPage::remove( $job );
		self::cleanup_staging( $job );
		$job->set( 'discarded', time() );
		$job->log( 'Snapshot deleted.' );
		$job->save();
		Job::clear_current();
	}

	public static function cleanup_staging( Job $job ): void {
		DataDir::remove( $job->staging() );
		DataDir::remove( $job->staging_core() );
		foreach ( [ 'manifest.ndjson', 'manifest-core.ndjson', 'bundle.gz', 'rows.gz', 'range.bin', 'manifest-page.gz' ] as $file ) {
			if ( is_file( $job->dir() . '/' . $file ) ) {
				unlink( $job->dir() . '/' . $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}
}
