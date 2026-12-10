<?php

namespace Enigmic\SiteTools\Migration;

use Enigmic\SiteTools\Migration\Admin\Page;
use Enigmic\SiteTools\Migration\Api\SourceController;

/**
 * The Migration module. Booted by Core\Plugin only when it is switched on and supported
 * (Core\Modules::active()): otherwise its source API, wizard requests and CLI don't exist.
 */
final class Plugin {

	public static function boot(): void {
		SourceController::register();

		if ( is_admin() ) {
			Page::register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'enigmic', Cli\Command::class );
		}
	}
}
