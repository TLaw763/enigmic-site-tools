<?php

namespace Enigmic\SiteTools\Migration\Job;

use Enigmic\SiteTools\Migration\Rollback\Restorer;
use Enigmic\SiteTools\Migration\Transport\RateLimit;
use Enigmic\SiteTools\Migration\Transport\TransportException;

/**
 * Advances the current job one tick at a time (one HTTP request or one WP-CLI call).
 */
final class Runner {

	/** Step order. Nothing on the live site changes before maintenance_on. */
	public const STEPS = [
		'preflight',
		'inventory',
		'manifest',
		'files',
		'core_manifest',
		'core_files',
		'database',
		'confirm',
		'maintenance_on',
		'keep_tables',
		'swap_db',
		'swap_files',
		'postflight',
		'maintenance_off',
		'verify',
	];

	/** End the request after these: the next tick must load the new site's code and data. */
	private const YIELD_AFTER = [ 'swap_db', 'swap_files' ];

	private const CLASSES = [
		'preflight'       => Steps\Preflight::class,
		'inventory'       => Steps\Inventory::class,
		'manifest'        => Steps\Manifest::class,
		'files'           => Steps\Files::class,
		'core_manifest'   => Steps\CoreManifest::class,
		'core_files'      => Steps\CoreDownload::class,
		'database'        => Steps\Database::class,
		'confirm'         => Steps\Confirm::class,
		'maintenance_on'  => Steps\MaintenanceOn::class,
		'keep_tables'     => Steps\KeepTables::class,
		'swap_db'         => Steps\SwapDb::class,
		'swap_files'      => Steps\SwapFiles::class,
		'postflight'      => Steps\Postflight::class,
		'maintenance_off' => Steps\MaintenanceOff::class,
		'verify'          => Steps\Verify::class,
	];

	/**
	 * @return array{busy: bool}
	 */
	public static function tick( Job $job, ?Deadline $deadline = null ): array {
		$lock = new Lock( $job->dir() . '/lock' );
		if ( ! $lock->acquire() ) {
			return [ 'busy' => true ];
		}

		// Re-read under the lock: another tick may have just finished.
		$job      = Job::load( $job->id ) ?? $job;
		$deadline = $deadline ?? Deadline::for_tick();
		@set_time_limit( (int) ceil( $deadline->remaining() ) + 60 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled on some hosts.
		ignore_user_abort( true );

		if ( Job::WAITING === $job->status() && $job->get( 'confirmed' ) ) {
			$job->set( 'status', Job::RUNNING );
		}

		while ( Job::RUNNING === $job->status() ) {
			if ( self::rate_limited( $job, $deadline ) ) {
				break;
			}

			$name = $job->step();
			$step = self::make( $name );

			try {
				$done = $step->run( $job, $deadline );
				$deadline->worked();
				if ( null !== $job->get( 'rate_limit' ) ) {
					$job->set( 'rate_limit', null );
					$job->log( 'The source is answering again.' );
				}
			} catch ( \Throwable $e ) {
				if ( ! self::back_off( $job, $e ) ) {
					self::fail( $job, $e );
				}
				break;
			}

			if ( ! $done ) {
				break;
			}

			$job->log( "Finished $name." );
			$job->set( 'cursor', [] );
			$next = array_search( $name, self::STEPS, true ) + 1;
			if ( $next >= count( self::STEPS ) ) {
				$job->set( 'status', Job::DONE );
				$job->set( 'finished', time() );
				Restorer::cleanup_staging( $job );
				$job->log( 'Migration complete.' );
			} else {
				$job->set( 'step', self::STEPS[ $next ] );
			}
			$job->save();

			if ( in_array( $name, self::YIELD_AFTER, true ) || ! $deadline->has( 2 ) ) {
				break;
			}
		}

		$job->save();
		$lock->release();
		return [ 'busy' => false ];
	}

	public static function retry( Job $job ): void {
		if ( Job::FAILED === $job->status() ) {
			$job->set( 'status', Job::RUNNING );
			$job->set( 'error', null );
			$job->set( 'rate_limit', null );
			$job->log( 'Retrying ' . $job->step() . '.' );
			$job->save();
		}
	}

	/**
	 * Steps at or after swap_db have touched the live site; failures there are rolled back.
	 */
	public static function past_swap( Job $job ): bool {
		return Steps\SwapDb::already_swapped( $job ) || [] !== (array) $job->get( 'journal', [] );
	}

	/**
	 * Loads every class up front. During the file swap this plugin's own directory moves,
	 * so anything not yet loaded would fail to autoload for the rest of the request.
	 */
	public static function preload(): void {
		$src   = dirname( __DIR__ );
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $src, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			/** @var \SplFileInfo $file */
			$path = $file->getPathname();
			if ( 'php' === $file->getExtension() && ! str_contains( $path, '/Cli/' ) && 'autoload.php' !== $file->getFilename() ) {
				require_once $path;
			}
		}
	}

	/**
	 * Seconds until the next request to the source is allowed (after an HTTP 429), 0 if now.
	 */
	public static function wait_seconds( Job $job ): int {
		$limit = $job->get( 'rate_limit' );
		return is_array( $limit ) ? max( 0, (int) $limit['until'] - time() ) : 0;
	}

	/**
	 * True when this tick must not contact the source yet. A short wait is slept through.
	 */
	private static function rate_limited( Job $job, Deadline $deadline ): bool {
		$wait = self::wait_seconds( $job );
		if ( 0 === $wait ) {
			return false;
		}
		if ( $wait < $deadline->remaining() - 5 ) {
			sleep( $wait );
			return false;
		}
		return true;
	}

	/**
	 * Turns the source host's HTTP 429 into a wait instead of a failure, doubling the wait
	 * each time, until it has refused us for RateLimit::GIVE_UP_AFTER seconds.
	 *
	 * @return bool False if $e is any other error and should fail the job as usual.
	 */
	private static function back_off( Job $job, \Throwable $e ): bool {
		if ( ! $e instanceof TransportException || RateLimit::STATUS !== $e->status || self::past_swap( $job ) ) {
			return false;
		}

		$limit = (array) $job->get( 'rate_limit', [] );
		$since = (int) ( $limit['since'] ?? time() );
		$hits  = (int) ( $limit['hits'] ?? 0 ) + 1;
		if ( time() - $since >= RateLimit::GIVE_UP_AFTER ) {
			$job->set( 'rate_limit', null );
			$minutes = (int) round( ( time() - $since ) / 60 );
			self::fail(
				$job,
				new \RuntimeException( $e->getMessage() . " The source host has been refusing requests for $minutes minutes (rate limit or firewall). Ask the source host to allow this server's IP address, then retry." )
			);
			return true;
		}

		$wait = RateLimit::wait( $hits, $e->retry_after );
		$job->set(
			'rate_limit',
			[
				'since' => $since,
				'hits'  => $hits,
				'until' => time() + $wait,
			]
		);
		$job->log( $e->getMessage() . " The source host is limiting requests. Waiting {$wait}s before trying again.", 'warn' );
		$job->save();
		return true;
	}

	private static function make( string $name ): Step {
		$class = self::CLASSES[ $name ] ?? null;
		if ( null === $class ) {
			throw new \RuntimeException( "Unknown step $name." );
		}
		return new $class();
	}

	private static function fail( Job $job, \Throwable $e ): void {
		$job->set(
			'error',
			[
				'step'    => $job->step(),
				'message' => $e->getMessage(),
				'at'      => time(),
			]
		);
		$job->log( $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')', 'error' );

		if ( self::past_swap( $job ) ) {
			$job->log( 'The live site was already being changed. Restoring it automatically.', 'error' );
			try {
				Restorer::undo( $job );
				$job->log( 'The site was restored to how it was before the migration.' );
			} catch ( \Throwable $rollback ) {
				$job->log( 'Automatic restore failed: ' . $rollback->getMessage(), 'error' );
				$job->set( 'rollback_error', $rollback->getMessage() );
			}
			$job->set( 'status', Job::ROLLED_BACK );
		} else {
			Maintenance::off();
			$job->set( 'status', Job::FAILED );
		}
		$job->save();
	}
}
