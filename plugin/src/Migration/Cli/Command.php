<?php

namespace Enigmic\SiteTools\Migration\Cli;

use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Runner;
use Enigmic\SiteTools\Migration\Job\Starter;
use Enigmic\SiteTools\Migration\Rollback\EmergencyPage;
use Enigmic\SiteTools\Migration\Rollback\Restorer;
use WP_CLI;

/**
 * Enigmic Site Tools migrations from the command line. Each `tick` is a separate unit of work exactly
 * like one wizard request, so `migrate` behaves the same as the browser.
 */
final class Command {

	/**
	 * Creates a connection key on this (source) site.
	 *
	 * ## OPTIONS
	 *
	 * [--label=<label>]
	 * : Where the key will be used.
	 *
	 * [--hours=<hours>]
	 * : Hours until it expires.
	 * ---
	 * default: 24
	 * ---
	 *
	 * @subcommand key-create
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function key_create( array $args, array $assoc ): void {
		$key = Keys::create( (string) ( $assoc['label'] ?? 'WP-CLI' ), (int) ( $assoc['hours'] ?? 24 ) );
		WP_CLI::line( $key->encode() );
	}

	/**
	 * Lists active connection keys on this (source) site.
	 *
	 * @subcommand key-list
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function key_list( array $args, array $assoc ): void {
		$rows = [];
		foreach ( Keys::all() as $id => $key ) {
			$rows[] = [
				'id'      => $id,
				'label'   => $key['label'],
				'expires' => gmdate( 'Y-m-d H:i', $key['expires'] ) . ' UTC',
			];
		}
		WP_CLI\Utils\format_items( 'table', $rows, [ 'id', 'label', 'expires' ] );
	}

	/**
	 * Revokes a connection key.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Key id from key-list.
	 *
	 * @subcommand key-revoke
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function key_revoke( array $args, array $assoc ): void {
		Keys::revoke( $args[0] );
		WP_CLI::success( 'Revoked.' );
	}

	/**
	 * Starts a migration into this site from a connection key.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : Connection key generated on the source.
	 *
	 * [--operator=<user>]
	 * : User (ID, login or email) to reassign orphaned content to.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function start( array $args, array $assoc ): void {
		$operator = 0;
		if ( isset( $assoc['operator'] ) ) {
			$user = get_user_by( is_numeric( $assoc['operator'] ) ? 'id' : ( is_email( $assoc['operator'] ) ? 'email' : 'login' ), $assoc['operator'] );
			if ( ! $user ) {
				WP_CLI::error( 'No such user.' );
			}
			$operator = $user->ID;
		}
		$job = self::guard( static fn() => Starter::start( $args[0], $operator ) );
		WP_CLI::success( "Started job {$job->id}." );
	}

	/**
	 * Runs one tick of the current migration.
	 *
	 * ## OPTIONS
	 *
	 * [--seconds=<seconds>]
	 * : Time budget for the tick.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function tick( array $args, array $assoc ): void {
		$job = self::current();
		Runner::tick( $job, isset( $assoc['seconds'] ) ? new Deadline( (float) $assoc['seconds'] ) : null );
		self::print_status( Job::load( $job->id ) ?? $job );
	}

	/**
	 * Runs the current migration until it needs confirmation, finishes, or fails.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Confirm the go-live without asking.
	 *
	 * [--seconds=<seconds>]
	 * : Time budget per tick (simulates a host's request limit).
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function run( array $args, array $assoc ): void {
		$seconds  = isset( $assoc['seconds'] ) ? (float) $assoc['seconds'] : null;
		$failures = 0;
		while ( true ) {
			$job = self::current();
			if ( Job::WAITING === $job->status() ) {
				self::print_status( $job );
				WP_CLI::confirm( 'Everything is staged. Swap this site now?', $assoc );
				Starter::confirm( $job );
				continue;
			}
			if ( Job::RUNNING !== $job->status() ) {
				break;
			}
			// Each tick in its own process: the swap needs fresh code loaded afterwards.
			$result = WP_CLI::runcommand(
				'enigmic tick' . ( null !== $seconds ? ' --seconds=' . $seconds : '' ),
				[
					'return'     => 'all',
					'launch'     => true,
					'exit_error' => false,
				]
			);
			WP_CLI::log( trim( (string) $result->stdout ) );
			if ( 0 !== $result->return_code ) {
				WP_CLI::warning( 'Tick process failed: ' . trim( (string) $result->stderr ) );
				// After the swap, a tick runs the migrated site's code: if that fatals, every tick will.
				if ( ++$failures >= 5 ) {
					$url = EmergencyPage::url( self::current() );
					WP_CLI::error( 'Ticks keep failing.' . ( null !== $url ? " If the migrated site is broken, restore the previous one at $url" : '' ) );
				}
				sleep( 2 );
				continue;
			}
			$failures = 0;
			$wait     = Runner::wait_seconds( self::current() );
			if ( $wait > 0 ) {
				WP_CLI::log( "The source host is limiting requests (HTTP 429). Waiting {$wait}s." );
				sleep( $wait );
			}
		}
		$job = self::current();
		self::print_status( $job );
		if ( Job::DONE !== $job->status() ) {
			WP_CLI::error( 'Migration ended with status ' . $job->status() . '.' );
		}
		WP_CLI::success( 'Migration complete.' );
	}

	/**
	 * Shows the current migration.
	 *
	 * [--format=<format>]
	 * : table or json.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function status( array $args, array $assoc ): void {
		$job = self::current();
		if ( 'json' === ( $assoc['format'] ?? '' ) ) {
			WP_CLI::line( (string) wp_json_encode( $job->data ) );
			return;
		}
		self::print_status( $job );
	}

	/**
	 * Confirms the go-live of a staged migration.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function confirm( array $args, array $assoc ): void {
		self::guard( static fn() => Starter::confirm( self::current() ) );
		WP_CLI::success( 'Confirmed. Run `wp enigmic run` to continue.' );
	}

	/**
	 * Retries a failed step.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function retry( array $args, array $assoc ): void {
		Runner::retry( self::current() );
		WP_CLI::success( 'Marked for retry.' );
	}

	/**
	 * Cancels a migration that hasn't swapped the site yet.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function abort( array $args, array $assoc ): void {
		self::guard( static fn() => Restorer::abort( self::current() ) );
		WP_CLI::success( 'Cancelled.' );
	}

	/**
	 * Puts the previous site back (from the snapshot).
	 *
	 * [--yes]
	 * : Don't ask.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function undo( array $args, array $assoc ): void {
		WP_CLI::confirm( 'Restore the site as it was before the migration?', $assoc );
		self::guard( static fn() => Restorer::undo( self::current() ) );
		WP_CLI::success( 'Restored.' );
	}

	/**
	 * Permanently deletes the snapshot of the previous site.
	 *
	 * [--yes]
	 * : Don't ask.
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc
	 */
	public function discard( array $args, array $assoc ): void {
		WP_CLI::confirm( 'Permanently delete the snapshot? Undo will no longer be possible.', $assoc );
		self::guard( static fn() => Restorer::discard( self::current() ) );
		WP_CLI::success( 'Snapshot deleted.' );
	}

	private static function current(): Job {
		$job = Job::current();
		if ( null === $job ) {
			WP_CLI::error( 'No current migration on this site.' );
		}
		return $job;
	}

	/**
	 * @template T
	 * @param callable(): T $action
	 * @return T
	 */
	private static function guard( callable $action ) {
		try {
			return $action();
		} catch ( \Throwable $e ) {
			WP_CLI::error( $e->getMessage() );
			throw $e; // Not reached: error() exits.
		}
	}

	private static function print_status( Job $job ): void {
		$p     = (array) $job->get( 'progress', [] );
		$parts = [ "{$job->id}", 'status=' . $job->status(), 'step=' . $job->step() ];
		if ( isset( $p['files_total'] ) ) {
			$parts[] = sprintf( 'files=%d/%d (%s/%s)', $p['files_done'] ?? 0, $p['files_total'], size_format( (int) ( $p['bytes_done'] ?? 0 ) ), size_format( (int) ( $p['bytes_total'] ?? 0 ) ) );
		}
		if ( isset( $p['tables_total'] ) ) {
			$parts[] = sprintf( 'tables=%d/%d rows=%d', $p['tables_done'] ?? 0, $p['tables_total'], $p['rows_done'] ?? 0 );
		}
		WP_CLI::log( implode( '  ', $parts ) );
		$url = EmergencyPage::url( $job );
		if ( null !== $url && in_array( $job->status(), [ Job::WAITING, Job::RUNNING, Job::DONE ], true ) ) {
			WP_CLI::log( "Emergency restore (works even if WordPress can't load): $url" );
		}
		$error = $job->get( 'error' );
		if ( is_array( $error ) ) {
			WP_CLI::warning( "{$error['step']}: {$error['message']}" );
		}
	}
}
