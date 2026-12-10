<?php

namespace Enigmic\SiteTools\Shared;

/**
 * Directory sizes with a cap, so a huge tree can't time a request out.
 */
final class Disk {

	/**
	 * Bytes in the first $max_files files under $dir; partial when the cap was hit or the walk failed.
	 *
	 * @return array{bytes: int, files: int, partial: bool}
	 */
	public static function size( string $dir, int $max_files ): array {
		$bytes   = 0;
		$files   = 0;
		$partial = false;
		if ( ! is_dir( $dir ) ) {
			return [
				'bytes'   => 0,
				'files'   => 0,
				'partial' => false,
			];
		}
		try {
			$walk = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $walk as $file ) {
				if ( $files >= $max_files ) {
					$partial = true;
					break;
				}
				if ( $file->isFile() ) {
					$bytes += (int) $file->getSize();
					++$files;
				}
			}
		} catch ( \Exception $e ) {
			$partial = true;
		}
		return [
			'bytes'   => $bytes,
			'files'   => $files,
			'partial' => $partial,
		];
	}
}
