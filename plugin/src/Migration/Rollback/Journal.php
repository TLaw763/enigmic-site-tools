<?php

namespace Enigmic\SiteTools\Migration\Rollback;

use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Transport\Bundle;
use RuntimeException;

/**
 * Journaled file moves. Each move is recorded (and saved) before rename() runs, and both
 * applying and reversing check the filesystem, so either can resume after a killed request.
 */
final class Journal {

	public static function move( Job $job, string $from, string $to ): void {
		$journal = (array) $job->get( 'journal', [] );
		$entry   = [ $from, $to ];
		if ( ! in_array( $entry, $journal, true ) ) {
			$journal[] = $entry;
			$job->set( 'journal', $journal );
			$job->save();
		}

		if ( self::exists( $to ) && ! self::exists( $from ) ) {
			return; // Done by an earlier, interrupted request.
		}
		Bundle::ensure_dir( dirname( $to ) );
		if ( ! @rename( $from, $to ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			throw new RuntimeException( "Cannot move $from to $to." );
		}
	}

	/**
	 * Reverses every journaled move, newest first.
	 */
	public static function reverse( Job $job ): void {
		Emergency::reverse_moves( (array) $job->get( 'journal', [] ) );
	}

	private static function exists( string $path ): bool {
		return file_exists( $path ) || is_link( $path );
	}
}
