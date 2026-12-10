<?php

namespace Enigmic\SiteTools\Migration\Job;

interface Step {

	/**
	 * Does as much of the step as the deadline allows, saving progress in the job's cursor.
	 * Must be safe to re-run from the saved cursor after a killed request.
	 *
	 * @return bool True when the step is complete.
	 */
	public function run( Job $job, Deadline $deadline ): bool;
}
