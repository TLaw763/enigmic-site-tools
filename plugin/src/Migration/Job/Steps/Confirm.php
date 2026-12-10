<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Rollback\EmergencyPage;

/**
 * Everything is staged. Waits for the operator to review and confirm the swap.
 */
final class Confirm implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		if ( $job->get( 'confirmed' ) ) {
			return true;
		}
		if ( Job::WAITING !== $job->status() ) {
			EmergencyPage::prepare( $job ); // The operator saves the link before going live.
			$job->set( 'status', Job::WAITING );
			$job->log( 'Everything is downloaded and staged. Waiting for confirmation to go live.' );
		}
		return false;
	}
}
