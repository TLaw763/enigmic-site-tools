<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Files\CoreFiles;
use Enigmic\SiteTools\Migration\Files\PathGuard;
use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Core\Plugin;
use Enigmic\SiteTools\Migration\Support\DataDir;
use Enigmic\SiteTools\Migration\Transport\Bundle;
use Enigmic\SiteTools\Migration\Transport\Client;
use RuntimeException;

/**
 * Downloads every manifest file into <job>/files/ (a staged wp-content): small files in
 * bundles, large ones in byte ranges. The cursor is a byte offset into the local manifest,
 * which is the same offset the source uses, so requests name files by position only.
 * CoreDownload does the same for WordPress core into <job>/core/.
 */
class Files implements Step {

	protected const SCOPE = 'content';

	/** Files above this go by range instead of in a bundle. */
	private const LARGE = 4 * 1024 * 1024;

	private const MIN_CHUNK = 1024 * 1024;
	private const MAX_CHUNK = 16 * 1024 * 1024;

	/** Aim for requests of about this long: big enough to be efficient, small enough to retry cheaply. */
	private const TARGET_SECONDS = 5.0;

	public function run( Job $job, Deadline $deadline ): bool {
		if ( 'core' === static::SCOPE && ! $job->moves_core() ) {
			return true;
		}
		$client   = new Client( $job->source_key(), (string) $job->get( 'mode' ) );
		$manifest = $job->dir() . '/' . Manifest::keys( static::SCOPE )['file'];
		$staging  = 'core' === static::SCOPE ? $job->staging_core() : $job->staging();
		Bundle::ensure_dir( $staging );

		$cursor = (array) $job->get( 'cursor', [] ) + [
			'pos'   => 0,
			'large' => null,
			'chunk' => 4 * 1024 * 1024,
		];
		$size   = is_file( $manifest ) ? (int) filesize( $manifest ) : 0;

		while ( $deadline->has( 8 ) ) {
			if ( null === $cursor['large'] && $cursor['pos'] >= $size ) {
				if ( 'core' === static::SCOPE ) {
					self::finish_core( $job, $staging );
				} else {
					$this->finish( $job, $staging );
				}
				return true;
			}

			$started = microtime( true );
			if ( null !== $cursor['large'] ) {
				$cursor = $this->range( $job, $client, $cursor, $staging );
			} else {
				$cursor = $this->batch( $job, $client, $cursor, $manifest, $staging );
			}

			// Adapt chunk size towards TARGET_SECONDS per request.
			$elapsed         = max( 0.2, microtime( true ) - $started );
			$factor          = max( 0.5, min( 2.0, self::TARGET_SECONDS / $elapsed ) );
			$cursor['chunk'] = (int) max( self::MIN_CHUNK, min( self::MAX_CHUNK, $cursor['chunk'] * $factor ) );

			$job->set( 'cursor', $cursor );
			$job->save();
			$deadline->worked();
		}
		return false;
	}

	/**
	 * @param array<string, mixed> $cursor
	 * @return array<string, mixed>
	 */
	private function batch( Job $job, Client $client, array $cursor, string $manifest, string $staging ): array {
		$in = fopen( $manifest, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $in ) {
			throw new RuntimeException( 'Cannot read the local manifest.' );
		}
		fseek( $in, (int) $cursor['pos'] );

		$count = 0;
		$bytes = 0;
		$next  = (int) $cursor['pos'];
		while ( false !== ( $line = fgets( $in ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$row = json_decode( $line, true );
			if ( ! is_array( $row ) ) {
				throw new RuntimeException( 'Corrupt line in the local manifest.' );
			}
			$file_size = (int) $row[1];
			if ( $file_size > self::LARGE ) {
				if ( 0 === $count ) {
					$cursor['large'] = [
						'offset' => $next,
						'next'   => $next + strlen( $line ),
						'path'   => PathGuard::relative( (string) $row[0] ),
						'size'   => $file_size,
						'done'   => 0,
					];
					fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					return $cursor;
				}
				break;
			}
			++$count;
			$bytes += $file_size;
			$next  += strlen( $line );
			if ( $bytes >= $cursor['chunk'] || $count >= 2000 ) {
				break;
			}
		}
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( 0 === $count ) {
			$cursor['pos'] = $next;
			return $cursor;
		}

		$tmp      = $job->dir() . '/bundle.gz';
		$response = $client->download(
			'/files/bundle',
			[
				'id'     => (string) $job->get( Manifest::keys( static::SCOPE )['id'] ),
				'offset' => (int) $cursor['pos'],
				'count'  => $count,
			],
			$tmp,
			90
		);
		$written  = Bundle::extract( $tmp, $staging );
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		$sent = (int) ( $response['headers']['x-enigmic-files'] ?? count( $written ) );
		if ( $sent < $count - count( (array) json_decode( (string) ( $response['headers']['x-enigmic-missing'] ?? '[]' ), true ) ) ) {
			throw new RuntimeException( 'The source sent fewer files than requested.' );
		}
		$missing = (array) json_decode( (string) ( $response['headers']['x-enigmic-missing'] ?? '[]' ), true );
		foreach ( $missing as $path ) {
			$job->log( "Skipped $path: no longer on the source.", 'warn' );
		}

		$p        = Manifest::keys( static::SCOPE )['prefix'];
		$progress = (array) $job->get( 'progress' );
		$job->progress(
			[
				$p . 'files_done' => (int) ( $progress[ $p . 'files_done' ] ?? 0 ) + $count,
				$p . 'bytes_done' => (int) ( $progress[ $p . 'bytes_done' ] ?? 0 ) + array_sum( array_column( $written, 's' ) ),
			]
		);
		$cursor['pos'] = $next;
		return $cursor;
	}

	/**
	 * @param array<string, mixed> $cursor
	 * @return array<string, mixed>
	 */
	private function range( Job $job, Client $client, array $cursor, string $staging ): array {
		$large = (array) $cursor['large'];
		$dest  = PathGuard::join( $staging, (string) $large['path'] );
		$part  = $dest . '.enigmic-part';
		Bundle::ensure_dir( dirname( $dest ) );

		$tmp      = $job->dir() . '/range.bin';
		$response = $client->download(
			'/files/range',
			[
				'id'     => (string) $job->get( Manifest::keys( static::SCOPE )['id'] ),
				'offset' => (int) $large['offset'],
				'start'  => (int) $large['done'],
				'length' => (int) $cursor['chunk'],
			],
			$tmp,
			90
		);
		$bytes    = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink

		if ( ! hash_equals( (string) ( $response['headers']['x-enigmic-sha1'] ?? '' ), sha1( $bytes ) ) ) {
			throw new RuntimeException( "Checksum mismatch downloading {$large['path']}." );
		}

		// The file changed on the source since it was listed: start it again.
		$actual = (int) ( $response['headers']['x-enigmic-size'] ?? $large['size'] );
		if ( $actual !== (int) $large['size'] ) {
			$job->log( "{$large['path']} changed on the source; downloading it again.", 'warn' );
			$large['size'] = $actual;
			$large['done'] = 0;
			@unlink( $part ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			$cursor['large'] = $large;
			return $cursor;
		}

		$out = fopen( $part, 'c+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $out ) {
			throw new RuntimeException( "Cannot write {$large['path']}." );
		}
		ftruncate( $out, (int) $large['done'] );
		fseek( $out, (int) $large['done'] );
		fwrite( $out, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$large['done'] += strlen( $bytes );
		$p              = Manifest::keys( static::SCOPE )['prefix'];
		$progress       = (array) $job->get( 'progress' );
		$job->progress( [ $p . 'bytes_done' => (int) ( $progress[ $p . 'bytes_done' ] ?? 0 ) + strlen( $bytes ) ] );

		if ( $large['done'] >= $large['size'] || '' === $bytes ) {
			rename( $part, $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			touch( $dest, (int) ( $response['headers']['x-enigmic-mtime'] ?? time() ) );
			$job->progress( [ $p . 'files_done' => (int) ( $progress[ $p . 'files_done' ] ?? 0 ) + 1 ] );
			$cursor['pos']   = (int) $large['next'];
			$cursor['large'] = null;
			return $cursor;
		}

		$cursor['large'] = $large;
		return $cursor;
	}

	/**
	 * Staging must contain this plugin (the destination's copy, not the source's) and the
	 * standard directories, so the swap leaves a complete wp-content.
	 */
	private function finish( Job $job, string $staging ): void {
		foreach ( [ 'themes', 'plugins', 'uploads' ] as $dir ) {
			Bundle::ensure_dir( "$staging/$dir" );
		}
		$own = "$staging/plugins/" . Plugin::folder();
		if ( is_dir( $own ) ) {
			DataDir::remove_tree( $own );
		}
		self::copy_tree( ENIGMIC_ST_DIR, $own );
		$job->log( 'All files downloaded.' );
	}

	/**
	 * The staged core must be complete before anything moves, and keeps this site's own
	 * server config inside wp-admin/ and wp-includes/ (CoreFiles::HOST_FILES): copied, so the
	 * live site is untouched until the swap.
	 */
	private static function finish_core( Job $job, string $staging ): void {
		foreach ( CoreFiles::DIRS as $dir ) {
			if ( ! is_file( "$staging/$dir/" . ( 'wp-includes' === $dir ? 'version.php' : 'admin.php' ) ) ) {
				throw new RuntimeException( "The source's WordPress core is incomplete ($dir is missing files)." );
			}
			foreach ( CoreFiles::HOST_FILES as $name ) {
				$live = ABSPATH . "$dir/$name";
				if ( is_file( $live ) && ! copy( $live, "$staging/$dir/$name" ) ) {
					throw new RuntimeException( "Cannot copy $live into the staged core." );
				}
			}
		}
		$job->log( 'WordPress core downloaded.' );
	}

	public static function copy_tree( string $from, string $to ): void {
		Bundle::ensure_dir( $to );
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $from, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);
		foreach ( $items as $item ) {
			/** @var \SplFileInfo $item */
			$target = $to . '/' . substr( $item->getPathname(), strlen( $from ) + 1 );
			if ( $item->isDir() ) {
				Bundle::ensure_dir( $target );
			} elseif ( ! copy( $item->getPathname(), $target ) ) {
				throw new RuntimeException( "Cannot copy {$item->getPathname()}." );
			}
		}
	}
}
