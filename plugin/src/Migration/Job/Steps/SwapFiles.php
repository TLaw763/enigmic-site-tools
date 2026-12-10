<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Files\CoreFiles;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Runner;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Rollback\Journal;

/**
 * Moves staged wp-content entries into place, moving what they replace into the snapshot.
 * Every move is journaled before it happens, so a rollback can reverse exactly what was done.
 *
 * Top-level entries (themes/, plugins/, uploads/, ...) are replaced whole. mu-plugins/ is
 * merged: host-installed must-use plugins on this site stay. wp-content entries the source
 * didn't send (host folders, this plugin's data dir) are left alone.
 *
 * When core moves too, wp-admin/ and wp-includes/ are replaced whole and the core root files
 * one by one (CoreFiles); wp-config.php, index.php and anything else in ABSPATH stay.
 */
final class SwapFiles implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		Runner::preload();

		$moves = $job->get( 'file_plan' );
		if ( ! is_array( $moves ) ) {
			$moves = self::plan( $job );
			$job->set( 'file_plan', $moves );
			$job->save();
		}

		foreach ( $moves as [ $from, $to ] ) {
			Journal::move( $job, (string) $from, (string) $to );
		}

		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Restricted on some hosts.
		}
		$job->log( sprintf( 'Files swapped (%d moves).', count( $moves ) ) );
		return true;
	}

	/**
	 * @return list<array{0: string, 1: string}>
	 */
	private static function plan( Job $job ): array {
		$staging  = $job->staging();
		$snapshot = $job->snapshot_dir() . '/files';
		$moves    = [];

		$add = static function ( string $rel ) use ( &$moves, $staging, $snapshot ): void {
			$live = WP_CONTENT_DIR . '/' . $rel;
			if ( file_exists( $live ) || is_link( $live ) ) {
				$moves[] = [ $live, $snapshot . '/' . $rel ];
			}
			$moves[] = [ $staging . '/' . $rel, $live ];
		};

		foreach ( scandir( $staging ) ?: [] as $entry ) {
			if ( '.' === $entry || '..' === $entry || 'mu-plugins' === $entry ) {
				continue;
			}
			$add( $entry );
		}
		foreach ( is_dir( "$staging/mu-plugins" ) ? ( scandir( "$staging/mu-plugins" ) ?: [] ) : [] as $entry ) {
			if ( '.' !== $entry && '..' !== $entry ) {
				$add( "mu-plugins/$entry" );
			}
		}

		$core = $job->staging_core();
		if ( $job->moves_core() && is_dir( $core ) ) {
			$abspath = untrailingslashit( ABSPATH );
			foreach ( array_merge( CoreFiles::DIRS, CoreFiles::ROOT_FILES ) as $rel ) {
				if ( ! file_exists( "$core/$rel" ) ) {
					continue; // E.g. a root file this WordPress version doesn't ship: this site's stays.
				}
				if ( file_exists( "$abspath/$rel" ) ) {
					$moves[] = [ "$abspath/$rel", $job->snapshot_dir() . "/core/$rel" ];
				}
				$moves[] = [ "$core/$rel", "$abspath/$rel" ];
			}
		}
		return $moves;
	}
}
