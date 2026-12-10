<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Maintenance;
use Enigmic\SiteTools\Migration\Job\Step;

final class MaintenanceOff implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		Maintenance::off();
		$job->set( 'maintenance', false );
		$job->log( 'Maintenance mode off.' );
		return true;
	}
}
