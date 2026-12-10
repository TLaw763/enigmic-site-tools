<?php

namespace Enigmic\SiteTools\Migration\Admin;

use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Maintenance;
use Enigmic\SiteTools\Migration\Job\Runner;
use Enigmic\SiteTools\Migration\Job\Starter;
use Enigmic\SiteTools\Migration\Rollback\Restorer;

/**
 * The wizard's requests. admin-ajax rather than REST: it is less often filtered on shared
 * hosts, and it keeps working through the swap (same URL, cookie auth survives because
 * this site's users, sessions, and salts are kept).
 */
final class Ajax {

	public const NONCE = 'enigmic_wizard';

	private const ACTIONS = [ 'start', 'tick', 'status', 'confirm', 'retry', 'abort', 'undo', 'discard' ];

	public static function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( "wp_ajax_enigmic_$action", [ self::class, $action ] );
		}
	}

	public static function start(): void {
		self::guard();
		$key = (string) wp_unslash( $_POST['key'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in guard(); key is validated by decode().
		self::respond( static fn() => Starter::start( $key, get_current_user_id() ) );
	}

	public static function tick(): void {
		self::guard();
		self::respond(
			static function (): Job {
				$job = self::job();
				Runner::tick( $job );
				return Job::load( $job->id ) ?? $job;
			}
		);
	}

	public static function status(): void {
		self::guard();
		self::respond( static fn() => self::job() );
	}

	public static function confirm(): void {
		self::guard();
		self::respond(
			static function (): Job {
				$job = self::job();
				Starter::confirm( $job );
				return $job;
			}
		);
	}

	public static function retry(): void {
		self::guard();
		self::respond(
			static function (): Job {
				$job = self::job();
				Runner::retry( $job );
				return $job;
			}
		);
	}

	public static function abort(): void {
		self::guard();
		self::respond(
			static function (): Job {
				$job = self::job();
				Restorer::abort( $job );
				return $job;
			}
		);
	}

	public static function undo(): void {
		self::guard();
		self::respond(
			static function (): Job {
				$job = self::job();
				Restorer::undo( $job );
				return $job;
			}
		);
	}

	public static function discard(): void {
		self::guard();
		self::respond(
			static function (): Job {
				$job = self::job();
				Restorer::discard( $job );
				return $job;
			}
		);
	}

	private static function guard(): void {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( Page::CAPABILITY ) ) {
			wp_send_json_error( [ 'message' => 'Not allowed.' ], 403 );
		}
	}

	private static function job(): Job {
		$job = Job::current();
		if ( null === $job ) {
			throw new \RuntimeException( 'No migration in progress.' );
		}
		return $job;
	}

	/**
	 * @param callable(): Job $action
	 */
	private static function respond( callable $action ): void {
		try {
			$job = $action();
		} catch ( \Throwable $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ], 400 );
		}
		Maintenance::send_cookie( $job );
		wp_send_json_success( View::job( $job ) );
	}
}
