<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

/**
 * Lists the source's WordPress core (see CoreFiles) when this migration moves core.
 */
final class CoreManifest extends Manifest {

	protected const SCOPE = 'core';
}
