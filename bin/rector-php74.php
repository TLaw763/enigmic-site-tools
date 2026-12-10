<?php
/**
 * Rector config for the PHP 7.4 build (bin/downgrade-php74.sh). Paths come from the command line.
 */

use Rector\Config\RectorConfig;

return RectorConfig::configure()->withDowngradeSets( php74: true );
