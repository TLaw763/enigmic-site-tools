<?php

namespace Enigmic\SiteTools\Migration\Db;

/**
 * Keeps the destination's own plugin active across the swap when the source runs a plugin of
 * the same family under another file name (Enigmic Migration vs Enigmic Site Tools).
 *
 * After the swap the destination's active_plugins is the source's. If that list doesn't name
 * the destination's own plugin, the next request doesn't load it and the migration can't
 * finish. So the source exports the list with every family file added (missing plugin files
 * are skipped by WordPress), and a Site Tools destination stages it with its own file in and
 * dangling family entries out. Pure (no WordPress).
 */
final class ActivePlugins {

	public const OPTION = 'active_plugins';

	/** Every file the family has shipped under. */
	public const FAMILY = [
		'enigmic-site-tools/enigmic-site-tools.php',
		'enigmic-migration/enigmic-migration.php',
	];

	/**
	 * Source side: the serialized option value as exported.
	 *
	 * @param list<string> $family Family files, this site's own file first.
	 */
	public static function for_export( string $value, array $family ): string {
		$active = self::decode( $value );
		if ( null === $active || ! array_intersect( $family, $active ) ) {
			return $value;
		}
		foreach ( $family as $file ) {
			if ( ! in_array( $file, $active, true ) ) {
				$active[] = $file;
			}
		}
		return serialize( $active ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The option's storage format.
	}

	/**
	 * Destination side: the staged value, with this site's own file in and family files that
	 * don't exist here out.
	 *
	 * @param list<string>           $family Family files.
	 * @param callable(string): bool $exists Whether a plugin file exists on this site.
	 */
	public static function for_dest( string $value, string $own, array $family, callable $exists ): string {
		$active = self::decode( $value ) ?? [];
		$active = array_values(
			array_filter(
				$active,
				static fn( string $file ): bool => $file === $own || ! in_array( $file, $family, true ) || $exists( $file )
			)
		);
		if ( ! in_array( $own, $active, true ) ) {
			$active[] = $own;
		}
		return serialize( $active ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- The option's storage format.
	}

	/**
	 * @return list<string>|null
	 */
	private static function decode( string $value ): ?array {
		$data = @unserialize( $value, [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- Option storage format; no objects.
		if ( ! is_array( $data ) ) {
			return null;
		}
		return array_values( array_filter( $data, 'is_string' ) );
	}
}
