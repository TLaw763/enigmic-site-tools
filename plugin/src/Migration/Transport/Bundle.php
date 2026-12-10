<?php

namespace Enigmic\SiteTools\Migration\Transport;

use Enigmic\SiteTools\Migration\Files\PathGuard;
use RuntimeException;

/**
 * Many small files in one gzip stream (no ZipArchive dependency). Each record is a JSON
 * header line followed by exactly `s` raw bytes:
 *
 *   {"p":"uploads/2025/03/a.jpg","s":48213,"m":1712345678,"h":"<sha1>"}\n<48213 bytes>
 *
 * Pure (no WordPress).
 */
final class Bundle {

	/**
	 * @param iterable<array{0: string, 1: string}> $files [relative path, absolute path] pairs.
	 * @return array{body: string, files: int, bytes: int, missing: list<string>}
	 */
	public static function encode( iterable $files ): array {
		$ctx     = deflate_init( ZLIB_ENCODING_GZIP, [ 'level' => 6 ] );
		$body    = '';
		$count   = 0;
		$bytes   = 0;
		$missing = [];

		foreach ( $files as [ $rel, $abs ] ) {
			$data = is_file( $abs ) && is_readable( $abs ) ? file_get_contents( $abs ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $data ) {
				$missing[] = $rel;
				continue;
			}
			$header = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
				[
					'p' => $rel,
					's' => strlen( $data ),
					'm' => (int) filemtime( $abs ),
					'h' => sha1( $data ),
				],
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
			);
			$body  .= deflate_add( $ctx, $header . "\n" . $data, ZLIB_NO_FLUSH );
			$bytes += strlen( $data );
			++$count;
		}

		$body .= deflate_add( $ctx, '', ZLIB_FINISH );

		return [
			'body'    => $body,
			'files'   => $count,
			'bytes'   => $bytes,
			'missing' => $missing,
		];
	}

	/**
	 * Extracts a bundle file into $target_dir, verifying each file's SHA-1.
	 *
	 * @return list<array{p: string, s: int, m: int}> Files written.
	 */
	public static function extract( string $bundle_path, string $target_dir ): array {
		$in = gzopen( $bundle_path, 'rb' );
		if ( false === $in ) {
			throw new RuntimeException( 'Cannot open bundle.' );
		}

		$written = [];
		try {
			while ( true ) {
				$line = gzgets( $in );
				if ( false === $line || '' === $line ) {
					break;
				}
				$header = json_decode( rtrim( $line, "\n" ), true );
				if ( ! is_array( $header ) || ! isset( $header['p'], $header['s'], $header['h'] ) ) {
					throw new RuntimeException( 'Corrupt bundle header.' );
				}

				$rel  = PathGuard::relative( (string) $header['p'] );
				$size = (int) $header['s'];
				$dest = PathGuard::join( $target_dir, $rel );
				self::ensure_dir( dirname( $dest ) );

				$part = $dest . '.enigmic-part';
				$out  = fopen( $part, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
				if ( false === $out ) {
					throw new RuntimeException( "Cannot write $rel." );
				}
				$hash   = hash_init( 'sha1' );
				$remain = $size;
				while ( $remain > 0 ) {
					$chunk = gzread( $in, min( $remain, 1048576 ) );
					if ( false === $chunk || '' === $chunk ) {
						fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
						throw new RuntimeException( "Bundle ended inside $rel." );
					}
					hash_update( $hash, $chunk );
					fwrite( $out, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
					$remain -= strlen( $chunk );
				}
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

				if ( ! hash_equals( (string) $header['h'], hash_final( $hash ) ) ) {
					unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
					throw new RuntimeException( "Checksum mismatch for $rel." );
				}
				rename( $part, $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				if ( isset( $header['m'] ) ) {
					touch( $dest, (int) $header['m'] );
				}
				$written[] = [
					'p' => $rel,
					's' => $size,
					'm' => (int) ( $header['m'] ?? 0 ),
				];
			}
		} finally {
			gzclose( $in );
		}

		return $written;
	}

	public static function ensure_dir( string $dir ): void {
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			throw new RuntimeException( "Cannot create directory $dir." );
		}
	}
}
