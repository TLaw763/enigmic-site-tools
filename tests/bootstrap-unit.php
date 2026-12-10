<?php
/**
 * Unit suite bootstrap: the plugin's autoloader only. Units under test must not call WordPress.
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';
require dirname( __DIR__ ) . '/plugin/src/autoload.php';
