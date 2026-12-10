<?php

namespace Enigmic\SiteTools\Monitor\Cli;

use Enigmic\SiteTools\Monitor\Auth;
use WP_CLI;

/**
 * The Enigmic Monitor endpoint on this site.
 */
final class Command {

	/**
	 * Prints the monitoring API key (creating one if the site has none).
	 *
	 * [--regenerate]
	 * : Replace the key. Enigmic Monitor needs the new one.
	 *
	 * [--yes]
	 * : Don't ask before regenerating.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function key( array $args, array $assoc ): void {
		if ( isset( $assoc['regenerate'] ) ) {
			WP_CLI::confirm( 'Replace the API key? Enigmic Monitor stops getting audits until it has the new one.', $assoc );
			WP_CLI::line( Auth::regenerate() );
			return;
		}
		WP_CLI::line( Auth::ensure_key() );
	}
}
