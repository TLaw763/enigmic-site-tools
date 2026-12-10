<?php

namespace Enigmic\SiteTools\Migration\Files;

use Enigmic\SiteTools\Migration\Support\DataDir;
use RuntimeException;

/**
 * Source side: lists files into an NDJSON manifest, one `[path, size, mtime]` per line,
 * resumably across requests (each call processes directories until its time budget runs out).
 *
 * Two scopes: `content` lists wp-content minus Exclusions; `core` lists ABSPATH through the
 * CoreFiles allowlist. The scope is fixed when the manifest is first built and stored with
 * it, so later page/bundle/range requests (which name only the id) read from the same root.
 *
 * The destination downloads the manifest verbatim, so byte offsets into it identify files
 * in later bundle/range requests and only files listed here are ever served.
 */
final class ManifestBuilder {

	public const SCOPES = [ 'content', 'core' ];

	private string $dir;
	private string $scope;
	private string $root;

	/**
	 * @param string|null $scope Required when building; omitted, the stored scope is used.
	 */
	public function __construct( string $id, ?string $scope = null ) {
		if ( ! preg_match( '/^[a-z0-9]{16,32}$/', $id ) ) {
			throw new RuntimeException( 'Invalid manifest id.' );
		}
		if ( null !== $scope && ! in_array( $scope, self::SCOPES, true ) ) {
			throw new RuntimeException( 'Invalid manifest scope.' );
		}
		$this->dir = DataDir::sub( 'manifests/' . $id );

		$stored = $this->state()['scope'] ?? null;
		if ( null !== $stored && null !== $scope && $stored !== $scope ) {
			throw new RuntimeException( 'Manifest scope mismatch.' );
		}
		$this->scope = (string) ( $stored ?? $scope ?? 'content' );
		$this->root  = 'core' === $this->scope ? untrailingslashit( ABSPATH ) : WP_CONTENT_DIR;
	}

	public static function purge_old( int $max_age = 3 * DAY_IN_SECONDS ): void {
		foreach ( DataDir::subdirs( DataDir::path() . '/manifests' ) as $dir ) {
			if ( filemtime( $dir ) < time() - $max_age ) {
				DataDir::remove( $dir );
			}
		}
	}

	public function file(): string {
		return $this->dir . '/manifest.ndjson';
	}

	/**
	 * @return array{done: bool, files: int, bytes: int, excluded: int}
	 */
	public function step( float $deadline ): array {
		$state = $this->state();
		if ( $state['done'] ) {
			return $this->summary( $state );
		}

		$out = fopen( $this->file(), 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $out ) {
			throw new RuntimeException( 'Cannot write manifest.' );
		}
		// A killed request may have left a partial last line: truncate to the last saved size.
		ftruncate( $out, $state['size'] );
		fseek( $out, $state['size'] );

		while ( $state['stack'] && microtime( true ) < $deadline ) {
			$rel     = (string) array_pop( $state['stack'] );
			$abs     = '' === $rel ? $this->root : $this->root . '/' . $rel;
			$entries = @scandir( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unreadable dirs are counted, not fatal.
			if ( false === $entries ) {
				++$state['excluded'];
				continue;
			}

			$subdirs = [];
			foreach ( $entries as $name ) {
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				$child_rel = '' === $rel ? $name : $rel . '/' . $name;
				$child_abs = $abs . '/' . $name;

				if ( is_dir( $child_abs ) ) {
					if ( is_link( $child_abs ) || ! $this->wanted( $child_rel, true ) ) {
						++$state['excluded'];
					} else {
						$subdirs[] = $child_rel;
					}
					continue;
				}

				$size = @filesize( $child_abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false === $size || ! is_readable( $child_abs ) || ! $this->wanted( $child_rel, false, $size ) || str_ends_with( $name, '.enigmic-part' ) ) {
					++$state['excluded'];
					continue;
				}

				fwrite( $out, json_encode( [ $child_rel, $size, (int) filemtime( $child_abs ) ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.json_encode_json_encode
				++$state['files'];
				$state['bytes'] += $size;
			}

			// Reverse so pops come out in sorted order (stable, deterministic manifests).
			foreach ( array_reverse( $subdirs ) as $subdir ) {
				$state['stack'][] = $subdir;
			}
		}

		fflush( $out );
		$state['size'] = (int) ftell( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$state['done'] = ! $state['stack'];
		$this->save( $state );
		return $this->summary( $state );
	}

	private function wanted( string $rel, bool $is_dir, int $size = 0 ): bool {
		return 'core' === $this->scope ? CoreFiles::included( $rel, $is_dir ) : ! Exclusions::excluded( $rel, $is_dir, $size );
	}

	/**
	 * Reads raw manifest lines starting at a byte offset.
	 *
	 * @return array{body: string, next: int, eof: bool}
	 */
	public function page( int $offset, int $max_lines ): array {
		$state = $this->state();
		if ( ! $state['done'] ) {
			throw new RuntimeException( 'Manifest is not finished.' );
		}
		$in = fopen( $this->file(), 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $in ) {
			throw new RuntimeException( 'Cannot read manifest.' );
		}
		fseek( $in, $offset );
		$body  = '';
		$lines = 0;
		while ( $lines < $max_lines && false !== ( $line = fgets( $in ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$body .= $line;
			++$lines;
		}
		$next = (int) ftell( $in );
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return [
			'body' => $body,
			'next' => $next,
			'eof'  => $next >= $state['size'],
		];
	}

	/**
	 * Lines starting at $offset: [path, size, mtime, absolute path].
	 *
	 * @return list<array{0: string, 1: int, 2: int, 3: string}>
	 */
	public function entries( int $offset, int $count ): array {
		$page    = $this->page( $offset, $count );
		$entries = [];
		foreach ( explode( "\n", rtrim( $page['body'], "\n" ) ) as $line ) {
			$row = json_decode( $line, true );
			if ( ! is_array( $row ) || ! isset( $row[0], $row[1] ) ) {
				continue;
			}
			$rel       = PathGuard::relative( (string) $row[0] );
			$entries[] = [ $rel, (int) $row[1], (int) ( $row[2] ?? 0 ), $this->root . '/' . $rel ];
		}
		return $entries;
	}

	/**
	 * @return array{done: bool, stack: list<string>, files: int, bytes: int, excluded: int, size: int, scope?: string}
	 */
	private function state(): array {
		$file = $this->dir . '/state.json';
		$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $data ) ) {
			return [
				'done'     => false,
				'stack'    => [ '' ],
				'files'    => 0,
				'bytes'    => 0,
				'excluded' => 0,
				'size'     => 0,
			];
		}
		/** @var array{done: bool, stack: list<string>, files: int, bytes: int, excluded: int, size: int, scope?: string} $data */
		return $data;
	}

	/**
	 * @param array{done: bool, stack: list<string>, files: int, bytes: int, excluded: int, size: int, scope?: string} $state
	 */
	private function save( array $state ): void {
		$state['scope'] = $this->scope;
		DataDir::write_atomic( $this->dir . '/state.json', (string) wp_json_encode( $state ) );
	}

	/**
	 * @param array{done: bool, files: int, bytes: int, excluded: int} $state
	 * @return array{done: bool, files: int, bytes: int, excluded: int}
	 */
	private function summary( array $state ): array {
		return [
			'done'     => $state['done'],
			'files'    => $state['files'],
			'bytes'    => $state['bytes'],
			'excluded' => $state['excluded'],
		];
	}
}
