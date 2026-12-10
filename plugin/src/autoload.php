<?php
/**
 * PSR-4 autoloader for Enigmic\SiteTools\. Kept separate from Composer (which only supplies
 * the update checker) so the plugin still loads if vendor/ is missing.
 */

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Enigmic\\SiteTools\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$path = __DIR__ . '/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_file( $path ) ) {
			require $path;
		}
	}
);
