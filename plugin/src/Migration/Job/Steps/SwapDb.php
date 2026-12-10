<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Db\TableNames;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Runner;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Rollback\Emergency;
use RuntimeException;

/**
 * One atomic RENAME TABLE: every live table moves to the snapshot (rb_<short>_*) and every
 * temp table takes its live name. Either all of it happens or none of it does.
 */
final class SwapDb implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		Runner::preload();

		if ( self::already_swapped( $job ) ) {
			$job->set( 'db_swapped', true );
			return true;
		}

		$prefix = (string) ( (array) $job->get( 'dest' ) )['prefix'];
		$names  = $job->names();
		$plan   = (array) $job->get( 'plan' );

		$renames = [];
		foreach ( TableNames::belonging( $prefix, Sql::tables( $prefix ) ) as $suffix => $live ) {
			$renames[ $live ] = $names->snapshot( $suffix );
		}

		$existing = Sql::tables( 'emt_' . $job->get( 'short' ) . '_' );
		foreach ( array_merge( (array) $plan['import'], (array) $plan['keep'] ) as $suffix ) {
			$temp = $names->temp( (string) $suffix );
			if ( ! in_array( $temp, $existing, true ) ) {
				throw new RuntimeException( "Staged table $temp is missing." );
			}
			$renames[ $temp ] = $prefix . $suffix;
		}

		$job->set( 'db_swap', $renames );
		$job->save();

		Sql::rename( $renames );

		$job->set( 'db_swapped', true );
		$job->save();
		wp_cache_flush();
		$job->log( sprintf( 'Database swapped: %d tables now live; the previous ones are kept in the snapshot.', count( (array) $plan['import'] ) + count( (array) $plan['keep'] ) ) );
		return true;
	}

	/**
	 * A request killed right after the RENAME (before saving) left db_swapped unset; the
	 * snapshot tables existing is proof the swap happened.
	 */
	public static function already_swapped( Job $job ): bool {
		if ( $job->get( 'db_swapped' ) ) {
			return true;
		}
		if ( ! $job->get( 'db_swap' ) ) {
			return false;
		}
		return Emergency::db_swapped( $job->data, Sql::tables( 'rb_' . $job->get( 'short' ) . '_' ) );
	}
}
