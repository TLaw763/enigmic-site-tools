<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Core\Plugin;
use Enigmic\SiteTools\Migration\Db\ActivePlugins;
use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;

/**
 * Copies what this site keeps into the temp tables, so the swap puts it back alongside the
 * imported data: its user accounts (whole tables) and its own Enigmic Site Tools settings
 * (enigmic_* options, e.g. the monitoring key and module switches; the source's are never
 * imported). Runs in maintenance mode so nothing changes after the copy. The originals stay
 * untouched in the snapshot.
 */
final class KeepTables implements Step {

	/** This site's options that survive the swap: LIKE pattern, and exceptions. */
	public const OWN_OPTIONS = 'enigmic\\_%';

	/** A freshly launched site must not keep serving as a migration source. */
	public const NOT_KEPT = [ 'enigmic_source_keys' ];

	public function run( Job $job, Deadline $deadline ): bool {
		$prefix = (string) ( (array) $job->get( 'dest' ) )['prefix'];
		$names  = $job->names();

		foreach ( (array) ( (array) $job->get( 'plan' ) )['keep'] as $suffix ) {
			$live = $prefix . $suffix;
			$temp = $names->temp( (string) $suffix );
			Sql::exec( 'DROP TABLE IF EXISTS ' . Sql::quote( $temp ) );
			Sql::exec( 'CREATE TABLE ' . Sql::quote( $temp ) . ' LIKE ' . Sql::quote( $live ) );
			Sql::exec( 'INSERT INTO ' . Sql::quote( $temp ) . ' SELECT * FROM ' . Sql::quote( $live ) );
			$job->log( "Kept this site's $live." );
		}

		$kept = self::keep_own_options( $prefix . 'options', $names->temp( 'options' ) );
		$job->log( sprintf( 'Kept %d Enigmic Site Tools setting(s) of this site.', $kept ) );

		self::keep_self_active( $names->temp( 'options' ) );
		return true;
	}

	/**
	 * The staged active_plugins (the source's) must name this plugin, or the request after the
	 * swap wouldn't load it and the migration couldn't finish. Family entries whose files don't
	 * exist here (e.g. a source running Enigmic Migration) are dropped.
	 */
	public static function keep_self_active( string $temp ): void {
		global $wpdb;
		$value  = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM ' . Sql::quote( $temp ) . ' WHERE option_name = %s', ActivePlugins::OPTION ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Identifier quoted.
		$staged = ActivePlugins::for_dest(
			(string) $value,
			Plugin::basename(),
			ActivePlugins::FAMILY,
			static fn( string $file ): bool => is_file( WP_PLUGIN_DIR . '/' . $file )
		);
		if ( null === $value ) {
			$wpdb->insert(
				$temp,
				[
					'option_name'  => ActivePlugins::OPTION,
					'option_value' => $staged,
					'autoload'     => 'yes',
				]
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$wpdb->update( $temp, [ 'option_value' => $staged ], [ 'option_name' => ActivePlugins::OPTION ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Replaces the staged copies of this site's own enigmic_* options with the live ones.
	 * Idempotent (a killed request can rerun it). option_id is left to AUTO_INCREMENT so it
	 * can't collide with imported rows.
	 */
	public static function keep_own_options( string $live, string $temp ): int {
		global $wpdb;
		$where = self::own_options_where();
		Sql::exec( 'DELETE FROM ' . Sql::quote( $temp ) . " WHERE $where" );
		Sql::exec( 'INSERT INTO ' . Sql::quote( $temp ) . ' (option_name, option_value, autoload) SELECT option_name, option_value, autoload FROM ' . Sql::quote( $live ) . " WHERE $where" );
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Sql::quote( $temp ) . " WHERE $where" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifier quoted; constant condition.
	}

	public static function own_options_where(): string {
		$not = implode( ', ', array_map( static fn( string $name ): string => "'" . Sql::escape( $name ) . "'", self::NOT_KEPT ) );
		return "option_name LIKE '" . self::OWN_OPTIONS . "' AND option_name NOT IN ($not)";
	}
}
