<?php

namespace Enigmic\SiteTools\Migration\Admin;

use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Runner;
use Enigmic\SiteTools\Migration\Rollback\EmergencyPage;

/**
 * The job as the wizard sees it (no secrets).
 */
final class View {

	private const LABELS = [
		'preflight'       => 'Check both sites',
		'inventory'       => 'Read the source',
		'manifest'        => 'List files',
		'files'           => 'Download files',
		'core_manifest'   => 'List WordPress core',
		'core_files'      => 'Download WordPress core',
		'database'        => 'Import database',
		'confirm'         => 'Confirm go-live',
		'maintenance_on'  => 'Maintenance mode on',
		'keep_tables'     => 'Keep user accounts',
		'swap_db'         => 'Swap database',
		'swap_files'      => 'Swap files',
		'postflight'      => 'Post-migration fixes',
		'maintenance_off' => 'Maintenance mode off',
		'verify'          => 'Check the site',
	];

	/**
	 * @return array<string, mixed>
	 */
	public static function job( Job $job ): array {
		$plan   = (array) $job->get( 'plan', [] );
		$report = (array) $job->get( 'report', [] );
		$dest   = (array) $job->get( 'dest', [] );

		$steps = [];
		foreach ( Runner::STEPS as $step ) {
			$steps[] = [
				'id'    => $step,
				'label' => self::LABELS[ $step ],
			];
		}

		return [
			'id'        => $job->id,
			'status'    => $job->status(),
			'step'      => $job->step(),
			'steps'     => $steps,
			'progress'  => (array) $job->get( 'progress', [] ),
			'error'     => $job->get( 'error' ),
			'wait'      => Runner::wait_seconds( $job ),
			'emergency' => EmergencyPage::url( $job ),
			'past_swap' => Runner::past_swap( $job ),
			'undone'    => (bool) $job->get( 'undone' ),
			'discarded' => (bool) $job->get( 'discarded' ),
			'log'       => $job->log_tail( 40 ),
			'summary'   => [
				'source'             => (string) ( $report['source_url'] ?? '' ),
				'destination'        => (string) ( $dest['home'] ?? '' ),
				'urls'               => (array) ( $plan['urls'] ?? [] ),
				'tables'             => count( (array) ( $plan['import'] ?? [] ) ),
				'kept'               => array_values( (array) ( $plan['keep'] ?? [] ) ),
				'dest_only'          => array_values( (array) ( $plan['dest_only'] ?? [] ) ),
				'removed_plugins'    => array_values( (array) ( $report['removed_plugins'] ?? [] ) ),
				'source_blog_public' => (int) ( $report['source_blog_public'] ?? 1 ),
				'dest_blog_public'   => (int) ( $dest['blog_public'] ?? 1 ),
				'tables_without_pk'  => array_values( (array) ( $report['tables_without_pk'] ?? [] ) ),
				'broken_serialized'  => (int) ( $report['broken_serialized'] ?? 0 ),
				'php'                => isset( $report['php'] ) ? (array) $report['php'] : null,
				'core'               => is_array( $plan['core'] ?? null ) ? $plan['core'] : null,
				'verify'             => (array) ( $report['verify'] ?? [] ),
				'reassigned_posts'   => (int) ( $report['reassigned_posts'] ?? 0 ),
			],
		];
	}
}
