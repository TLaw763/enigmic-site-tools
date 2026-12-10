<?php

namespace Enigmic\SiteTools\Core\Cli;

use Enigmic\SiteTools\Core\Modules;
use Enigmic\SiteTools\Core\Requirements;
use WP_CLI;

/**
 * Switches Enigmic Site Tools modules on and off.
 *
 * ## EXAMPLES
 *
 *     wp enigmic modules list
 *     wp enigmic modules enable migration
 *     wp enigmic modules disable migration
 */
final class ModulesCommand {

	/**
	 * Lists the modules and whether each is on.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @subcommand list
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function list_( array $args, array $assoc ): void {
		$rows = [
			[
				'module' => 'monitoring',
				'status' => 'on',
				'note'   => 'Always on',
			],
		];
		foreach ( array_keys( Modules::LABELS ) as $module ) {
			$blockers = Requirements::blockers( $module );
			$rows[]   = [
				'module' => $module,
				'status' => Modules::active( $module ) ? 'on' : 'off',
				'note'   => $blockers ? implode( ' ', $blockers ) : Modules::busy_reason( $module ),
			];
		}
		WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'module', 'status', 'note' ] );
	}

	/**
	 * Switches a module on.
	 *
	 * <module>
	 * : The module, e.g. migration.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function enable( array $args, array $assoc ): void {
		self::change( $args[0], true );
		WP_CLI::success( "Module '{$args[0]}' is on." );
	}

	/**
	 * Switches a module off.
	 *
	 * <module>
	 * : The module, e.g. migration.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function disable( array $args, array $assoc ): void {
		self::change( $args[0], false );
		WP_CLI::success( "Module '{$args[0]}' is off." );
	}

	private static function change( string $module, bool $on ): void {
		try {
			Modules::set( $module, $on );
		} catch ( \RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
	}
}
