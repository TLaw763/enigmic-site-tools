<?php

namespace Enigmic\SiteTools\Migration\Job;

use Enigmic\SiteTools\Migration\Api\ConnectionKey;
use RuntimeException;

/**
 * Starts a migration into this site from a pasted connection key.
 */
final class Starter {

	public static function start( string $encoded_key, int $operator_id ): Job {
		global $wpdb;

		$current = Job::current();
		if ( null !== $current && in_array( $current->status(), [ Job::RUNNING, Job::WAITING, Job::FAILED ], true ) ) {
			throw new RuntimeException( 'A migration is already in progress here. Finish or cancel it first.' );
		}
		if ( null !== $current && Job::DONE === $current->status() && ! $current->get( 'discarded' ) ) {
			throw new RuntimeException( 'The previous migration still has a snapshot. Delete its snapshot (or undo it) before starting another.' );
		}

		$key = ConnectionKey::decode( $encoded_key );
		if ( $key->expired( time() ) ) {
			throw new RuntimeException( 'This connection key has expired. Generate a new one on the source site.' );
		}
		if ( untrailingslashit( $key->source_url ) === untrailingslashit( home_url() ) ) {
			throw new RuntimeException( 'This key belongs to this site. Paste it into the destination site instead.' );
		}

		$job = Job::create(
			[
				'key'  => $key->encode(),
				'dest' => [
					'home'        => untrailingslashit( home_url() ),
					'siteurl'     => untrailingslashit( site_url() ),
					'prefix'      => $wpdb->prefix,
					'abspath'     => untrailingslashit( ABSPATH ),
					'content_dir' => untrailingslashit( WP_CONTENT_DIR ),
					'blog_public' => (int) get_option( 'blog_public' ),
					'operator'    => $operator_id,
				],
			]
		);
		$job->log( 'Migration started from ' . $key->source_url . '.' );
		return $job;
	}

	/**
	 * Marks the job confirmed and prepares the operator's maintenance-mode bypass.
	 */
	public static function confirm( Job $job ): void {
		if ( Job::WAITING !== $job->status() ) {
			throw new RuntimeException( 'This migration is not waiting for confirmation.' );
		}
		if ( '' === (string) $job->get( 'bypass' ) ) {
			$job->set( 'bypass', bin2hex( random_bytes( 24 ) ) );
		}
		$job->set( 'confirmed', true );
		$job->set( 'status', Job::RUNNING );
		$job->log( 'Go-live confirmed.' );
		$job->save();
	}
}
