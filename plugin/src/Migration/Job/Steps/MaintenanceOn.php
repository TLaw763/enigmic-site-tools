<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Maintenance;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Rollback\EmergencyPage;

final class MaintenanceOn implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		// First, while nothing has changed: from the next request on, the migrated site's code may run.
		EmergencyPage::write( $job );
		Maintenance::on( $job );
		$job->log( 'Maintenance mode on: visitors see a "back in a few minutes" page.' );
		return true;
	}
}
