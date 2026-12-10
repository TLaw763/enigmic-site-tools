<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;

/**
 * Loads the migrated site's front page and login page from this server. Results go in the
 * report; a failure doesn't undo anything by itself (loopback requests are blocked on some
 * hosts), but the wizard offers Undo.
 */
final class Verify implements Step {

	private const FATAL_MARKERS = [ 'There has been a critical error', 'Fatal error</b>', 'Parse error</b>', 'Error establishing a database connection' ];

	public function run( Job $job, Deadline $deadline ): bool {
		$checks = [
			'home'  => add_query_arg( 'enigmic_verify', wp_generate_password( 8, false ), home_url( '/' ) ),
			'login' => wp_login_url(),
		];

		$results = [];
		$failed  = false;
		foreach ( $checks as $name => $url ) {
			$response = wp_remote_get(
				(string) apply_filters( 'enigmic_request_url', $url ),
				[
					'timeout'     => 20,
					'sslverify'   => false,
					'redirection' => 3,
					'headers'     => [ 'Cache-Control' => 'no-cache' ],
				]
			);
			if ( is_wp_error( $response ) ) {
				$results[ $name ] = [
					'ok'     => null,
					'detail' => 'Could not check: ' . $response->get_error_message(),
				];
				continue;
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = (string) wp_remote_retrieve_body( $response );
			$fatal  = '';
			foreach ( self::FATAL_MARKERS as $marker ) {
				if ( str_contains( $body, $marker ) ) {
					$fatal = $marker;
				}
			}
			$ok               = $status < 400 && '' === $fatal;
			$failed           = $failed || ! $ok;
			$results[ $name ] = [
				'ok'     => $ok,
				'detail' => "HTTP $status" . ( $fatal ? " — page shows \"$fatal\"" : '' ),
			];
		}

		$report           = (array) $job->get( 'report', [] );
		$report['verify'] = $results;
		$job->set( 'report', $report );
		foreach ( $results as $name => $result ) {
			$job->log( "Check $name: {$result['detail']}", false === $result['ok'] ? 'error' : 'info' );
		}
		if ( $failed ) {
			$job->log( 'The migrated site shows errors. Check it now; Undo restores the previous site.', 'error' );
		}
		return true;
	}
}
