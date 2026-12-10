<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Api\SourceController;
use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Support\DataDir;
use Enigmic\SiteTools\Migration\Support\Requirements;
use Enigmic\SiteTools\Migration\Transport\Client;
use RuntimeException;

/**
 * Checks both sites can do this migration before anything is downloaded.
 */
final class Preflight implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		$checks = Requirements::evaluate( Requirements::environment() );
		foreach ( $checks as $check ) {
			if ( Requirements::FAIL === $check['status'] ) {
				throw new RuntimeException( "This site fails a requirement: {$check['label']} — {$check['detail']}." );
			}
		}

		[ $client, $source ] = Client::connect( $job->source_key() );
		$job->set( 'mode', $client->mode() );
		$job->set( 'source', $source );
		$job->log( 'Connected to ' . $job->source_key()->source_url . ' (' . $client->mode() . ' REST URLs).' );

		if ( (int) ( $source['protocol'] ?? 0 ) !== SourceController::PROTOCOL ) {
			throw new RuntimeException( 'The source runs an incompatible Enigmic Site Tools / Enigmic Migration version (' . ( $source['plugin'] ?? '?' ) . '). Update the plugin on both sites.' );
		}
		if ( ! empty( $source['multisite'] ) ) {
			throw new RuntimeException( 'The source is a multisite network, which is not supported.' );
		}

		$this->plan_core( $job, $source );

		// Not a blocker: an old PHP is often why the site is being replaced. But the new site's
		// code runs on this PHP right after the swap, so the operator must know before going live.
		$source_php = self::major_minor( (string) ( $source['php'] ?? '0' ) );
		$dest_php   = self::major_minor( PHP_VERSION );
		if ( version_compare( $source_php, $dest_php, '>' ) ) {
			$report        = (array) $job->get( 'report', [] );
			$report['php'] = [
				'source' => $source_php,
				'dest'   => $dest_php,
			];
			$job->set( 'report', $report );
			$job->log( "The source runs PHP $source_php but this site runs PHP $dest_php. The migrated site will run on PHP $dest_php until this host's PHP is upgraded.", 'warn' );
		}

		$skew = abs( (int) ( $source['time'] ?? time() ) - time() );
		if ( $skew > 120 ) {
			$job->log( "Server clocks differ by {$skew}s; requests may be rejected near the 300s limit.", 'warn' );
		}

		$this->probe_database( $job );
		$this->probe_filesystem( $job, WP_CONTENT_DIR );
		if ( $job->moves_core() ) {
			$this->probe_filesystem( $job, untrailingslashit( ABSPATH ) );
		}

		$job->set( 'max_packet', Sql::max_packet() );
		return true;
	}

	/**
	 * The database comes from the source, so this site must end up on the source's WordPress
	 * too. When the versions differ (either way), core moves with the migration; this site
	 * must be able to run that version, which is checked now, before anything is downloaded.
	 *
	 * @param array<string, mixed> $source Handshake data.
	 */
	private function plan_core( Job $job, array $source ): void {
		$source_wp = (string) ( $source['wp'] ?? '' );
		$dest_wp   = get_bloginfo( 'version' );
		$plan      = (array) $job->get( 'plan', [] );

		if ( '' === $source_wp || $source_wp === $dest_wp ) {
			$plan['core'] = false;
			$job->set( 'plan', $plan );
			return;
		}

		$needs_php   = (string) ( $source['wp_php'] ?? '' );
		$needs_mysql = (string) ( $source['wp_mysql'] ?? '' );
		if ( '' !== $needs_php && version_compare( PHP_VERSION, $needs_php, '<' ) ) {
			throw new RuntimeException( "The source runs WordPress $source_wp, which needs PHP $needs_php or newer. This site runs PHP " . PHP_VERSION . '. Upgrade PHP on this host first.' );
		}
		$mysql = (string) $GLOBALS['wpdb']->db_version();
		if ( '' !== $needs_mysql && version_compare( $mysql, $needs_mysql, '<' ) ) {
			throw new RuntimeException( "The source runs WordPress $source_wp, which needs MySQL $needs_mysql or newer. This site's database server reports $mysql." );
		}

		$plan['core'] = [
			'from' => $dest_wp,
			'to'   => $source_wp,
		];
		$job->set( 'plan', $plan );
		$job->log( "This site runs WordPress $dest_wp and the source runs $source_wp: WordPress core will be replaced too (the current core is kept in the snapshot)." );
	}

	private function probe_database( Job $job ): void {
		$a = 'emt_' . $job->get( 'short' ) . '_probe';
		$b = 'emt_' . $job->get( 'short' ) . '_probe2';
		try {
			Sql::exec( 'DROP TABLE IF EXISTS ' . Sql::quote( $a ) . ', ' . Sql::quote( $b ) );
			Sql::exec( 'CREATE TABLE ' . Sql::quote( $a ) . ' (id INT PRIMARY KEY)' );
			Sql::exec( 'ALTER TABLE ' . Sql::quote( $a ) . ' ADD COLUMN probe INT' );
			Sql::rename( [ $a => $b ] );
			Sql::exec( 'DROP TABLE ' . Sql::quote( $b ) );
		} catch ( RuntimeException $e ) {
			throw new RuntimeException( 'The database user lacks a needed privilege (CREATE, ALTER, DROP or RENAME TABLE): ' . $e->getMessage() );
		}
	}

	/**
	 * The swap moves directories with rename() between the data dir and $target (wp-content,
	 * or ABSPATH when core moves), which only works within one filesystem and with write access.
	 */
	private function probe_filesystem( Job $job, string $target ): void {
		$inside  = DataDir::sub( 'probe-' . $job->get( 'short' ) );
		$outside = $target . '/.enigmic-probe-' . $job->get( 'short' );
		$ok      = @rename( $inside, $outside ) && @rename( $outside, $inside ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
		@rmdir( $inside ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		@rmdir( $outside ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		if ( ! $ok ) {
			throw new RuntimeException(
				WP_CONTENT_DIR === $target
					? 'Cannot move directories inside wp-content (rename failed). The host may mount wp-content across filesystems or restrict permissions.'
					: "Cannot move directories into the WordPress folder ($target), so WordPress core can't be replaced. The host may restrict permissions there; update WordPress on this site to the source's version instead."
			);
		}
	}

	private static function major_minor( string $version ): string {
		return implode( '.', array_slice( explode( '.', $version ), 0, 2 ) );
	}
}
