<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

/**
 * Downloads the source's WordPress core into <job>/core/ when this migration moves core.
 */
final class CoreDownload extends Files {

	protected const SCOPE = 'core';
}
