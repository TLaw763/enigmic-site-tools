<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Migration\Transport\Client;
use RuntimeException;

/**
 * Has the source list its files, then downloads the list verbatim to <job>/manifest.ndjson.
 * CoreManifest does the same for WordPress core (scope `core`).
 */
class Manifest implements Step {

	protected const SCOPE = 'content';

	public function run( Job $job, Deadline $deadline ): bool {
		if ( 'core' === static::SCOPE && ! $job->moves_core() ) {
			return true;
		}
		$keys   = self::keys( static::SCOPE );
		$client = new Client( $job->source_key(), (string) $job->get( 'mode' ) );
		$cursor = (array) $job->get( 'cursor', [] ) + [
			'id'         => strtolower( wp_generate_password( 24, false ) ),
			'phase'      => 'build',
			'resume'     => 0,
			'offset'     => 0,
			'local_size' => 0,
		];

		while ( 'build' === $cursor['phase'] && $deadline->has( 6 ) ) {
			$result           = $client->json(
				'/manifest/build',
				[
					'id'     => $cursor['id'],
					'budget' => (int) max( 2, min( 15, $deadline->remaining() - 5 ) ),
					'resume' => $cursor['resume'],
					'scope'  => static::SCOPE,
				],
				45
			);
			$cursor['resume'] = 1;
			$job->progress( [ $keys['prefix'] . 'manifest_files' => (int) $result['files'] ] );
			if ( ! empty( $result['done'] ) ) {
				$cursor['phase'] = 'download';
				$job->log(
					'core' === static::SCOPE
						? sprintf( 'Source listed %d WordPress core files (%s).', $result['files'], size_format( (int) $result['bytes'] ) )
						: sprintf( 'Source listed %d files (%s); %d excluded.', $result['files'], size_format( (int) $result['bytes'] ), $result['excluded'] )
				);
			}
			$job->set( 'cursor', $cursor );
			$job->save();
			$deadline->worked();
		}

		$local = $job->dir() . '/' . $keys['file'];
		while ( 'download' === $cursor['phase'] && $deadline->has( 4 ) ) {
			$tmp  = $job->dir() . '/manifest-page.gz';
			$page = $client->download(
				'/manifest',
				[
					'id'     => $cursor['id'],
					'offset' => $cursor['offset'],
					'lines'  => 10000,
				],
				$tmp,
				60
			);
			$body = gzdecode( (string) file_get_contents( $tmp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			if ( false === $body ) {
				throw new RuntimeException( 'Corrupt manifest page from source.' );
			}

			// Truncate to the last saved size first, so a killed request can't duplicate lines.
			$out = fopen( $local, 'c+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( false === $out ) {
				throw new RuntimeException( 'Cannot write the local manifest.' );
			}
			ftruncate( $out, (int) $cursor['local_size'] );
			fseek( $out, (int) $cursor['local_size'] );
			fwrite( $out, $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

			$cursor['local_size'] += strlen( $body );
			$cursor['offset']      = (int) ( $page['headers']['x-enigmic-next'] ?? 0 );
			if ( '1' === ( $page['headers']['x-enigmic-eof'] ?? '0' ) ) {
				$cursor['phase'] = 'done';
			}
			$job->set( 'cursor', $cursor );
			$job->save();
			$deadline->worked();
		}

		if ( 'done' !== $cursor['phase'] ) {
			return false;
		}

		$job->set( $keys['id'], $cursor['id'] );
		$this->totals( $job, $local, $keys['prefix'] );
		return true;
	}

	/**
	 * Where each scope keeps its local manifest, manifest id, and progress counters.
	 *
	 * @return array{file: string, id: string, prefix: string}
	 */
	public static function keys( string $scope ): array {
		return 'core' === $scope
			? [
				'file'   => 'manifest-core.ndjson',
				'id'     => 'core_manifest_id',
				'prefix' => 'core_',
			]
			: [
				'file'   => 'manifest.ndjson',
				'id'     => 'manifest_id',
				'prefix' => '',
			];
	}

	private function totals( Job $job, string $local, string $prefix ): void {
		$files = 0;
		$bytes = 0;
		$in    = is_file( $local ) ? fopen( $local, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		while ( false !== $in && false !== ( $line = fgets( $in ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$row = json_decode( $line, true );
			if ( is_array( $row ) ) {
				++$files;
				$bytes += (int) ( $row[1] ?? 0 );
			}
		}
		if ( false !== $in ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}

		$job->progress(
			[
				$prefix . 'files_total' => $files,
				$prefix . 'bytes_total' => $bytes,
				$prefix . 'files_done'  => 0,
				$prefix . 'bytes_done'  => 0,
			]
		);
		if ( '' === $prefix ) {
			$this->check_disk( $job, $bytes );
		}
	}

	/**
	 * Staging needs room for all files and the imported tables; the snapshot reuses the
	 * existing site's space (it is moved, not copied).
	 */
	private function check_disk( Job $job, int $file_bytes ): void {
		$plan = (array) $job->get( 'plan' );
		$need = (int) ( $file_bytes * 1.05 + (int) ( $plan['db_bytes'] ?? 0 ) * 1.5 + 100 * 1024 * 1024 );
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $free ) {
			$job->log( 'This host does not report free disk space; make sure about ' . size_format( $need ) . ' is available.', 'warn' );
			return;
		}
		if ( $free < $need ) {
			throw new RuntimeException( sprintf( 'Not enough disk space: the migration needs about %s and %s is free.', size_format( $need ), size_format( (int) $free ) ) );
		}
		$job->log( sprintf( 'Disk space OK: needs about %s, %s free.', size_format( $need ), size_format( (int) $free ) ) );
	}
}
