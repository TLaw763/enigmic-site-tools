<?php

namespace Enigmic\SiteTools\Migration\Support;

use RuntimeException;

/**
 * wp-content/enigmic-data-<random>/: job state, staging files, snapshots, source manifests.
 *
 * Found by globbing rather than stored in an option, because the database is replaced
 * mid-job. The random name protects nginx hosts, which ignore the .htaccess deny.
 */
final class DataDir {

	private static ?string $path = null;

	public static function path(): string {
		if ( null !== self::$path && is_dir( self::$path ) ) {
			return self::$path;
		}

		$path = self::existing() ?? WP_CONTENT_DIR . '/enigmic-data-' . bin2hex( random_bytes( 16 ) );

		self::protect( $path );
		self::$path = $path;
		return $path;
	}

	/**
	 * The data dir if this site has one, without creating it.
	 */
	public static function existing(): ?string {
		$dirs = self::subdirs( WP_CONTENT_DIR, 'enigmic-data-' );
		return $dirs[0] ?? null;
	}

	/**
	 * Directories directly inside $dir whose names start with $prefix, sorted. Not glob():
	 * a path containing [ ] * or ? (e.g. "/home/me/[01]sites/") is read as a pattern there.
	 *
	 * @return list<string>
	 */
	public static function subdirs( string $dir, string $prefix = '' ): array {
		$names = is_dir( $dir ) ? scandir( $dir ) : false;
		$found = [];
		foreach ( $names ?: [] as $name ) {
			if ( '.' !== $name && '..' !== $name && str_starts_with( $name, $prefix ) && is_dir( "$dir/$name" ) ) {
				$found[] = "$dir/$name";
			}
		}
		return $found;
	}

	/**
	 * A subdirectory of the data dir, created if needed.
	 */
	public static function sub( string $relative ): string {
		$dir = self::path() . '/' . trim( $relative, '/' );
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			throw new RuntimeException( "Cannot create $dir. Check that wp-content is writable." );
		}
		return $dir;
	}

	public static function protect( string $dir ): void {
		if ( ! is_dir( $dir ) && ! mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
			throw new RuntimeException( "Cannot create $dir. Check that wp-content is writable." );
		}
		$files = [
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		];
		foreach ( $files as $name => $contents ) {
			if ( ! is_file( "$dir/$name" ) ) {
				file_put_contents( "$dir/$name", $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * Writes a file atomically (temp file + rename) so a killed request never leaves half a file.
	 */
	public static function write_atomic( string $file, string $contents ): void {
		$tmp = $file . '.tmp-' . bin2hex( random_bytes( 4 ) );
		if ( false === file_put_contents( $tmp, $contents ) || ! rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.rename_rename
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			throw new RuntimeException( "Cannot write $file." );
		}
	}

	/**
	 * Recursively deletes a directory inside the data dir (refuses anything outside it).
	 */
	public static function remove( string $dir ): void {
		$root = realpath( self::path() );
		$real = realpath( $dir );
		if ( false === $real || false === $root || ! str_starts_with( $real, $root . '/' ) ) {
			return;
		}
		self::remove_tree( $real );
	}

	/**
	 * Recursive delete without the data-dir check, for callers that have validated the path.
	 */
	public static function remove_tree( string $dir ): void {
		if ( is_link( $dir ) || is_file( $dir ) ) {
			unlink( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			return;
		}
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			/** @var \SplFileInfo $item */
			if ( $item->isDir() && ! $item->isLink() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
