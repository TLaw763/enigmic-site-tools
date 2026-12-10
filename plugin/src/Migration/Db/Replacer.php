<?php

namespace Enigmic\SiteTools\Migration\Db;

/**
 * Search & replace for migrated values: URL and filesystem path pairs, expanded into the
 * forms they take in WordPress data (http/https/protocol-relative, JSON-escaped as in
 * Elementor data, URL-encoded). Serialized values are rewritten with correct lengths.
 * Pure (no WordPress).
 */
final class Replacer {

	/** @var array<string, string> search => replace, applied in one strtr() pass (longest match wins, no re-replacement). */
	private array $pairs;

	/** @var list<string> Cheap substrings: a value containing none of these is returned untouched. */
	private array $needles;

	/** Values that looked serialized but didn't parse, so got a plain replace. */
	public int $broken_serialized = 0;

	/**
	 * @param array<string, string> $pairs
	 * @param list<string>          $needles
	 */
	public function __construct( array $pairs, array $needles ) {
		$this->pairs   = array_filter( $pairs, static fn( $to, $from ) => '' !== $from && $from !== $to, ARRAY_FILTER_USE_BOTH );
		$this->needles = array_values( array_unique( array_filter( $needles ) ) );
	}

	/**
	 * @param array<string, string> $urls  Source URL => destination URL (e.g. home and siteurl).
	 * @param array<string, string> $paths Source path => destination path (e.g. ABSPATH).
	 */
	public static function for_migration( array $urls, array $paths ): self {
		$pairs   = [];
		$needles = [];

		foreach ( $urls as $from => $to ) {
			$from      = rtrim( $from, '/' );
			$to        = rtrim( $to, '/' );
			$from_host = (string) preg_replace( '#^https?:#i', '', $from ); // "//host/path"
			$to_host   = (string) preg_replace( '#^https?:#i', '', $to );

			$forms = [
				'https:' . $from_host => $to,
				'http:' . $from_host  => $to,
				$from_host            => $to_host,
			];
			foreach ( $forms as $search => $replace ) {
				$pairs[ $search ]                           = $replace;
				$pairs[ str_replace( '/', '\/', $search ) ] = str_replace( '/', '\/', $replace );
				$pairs[ rawurlencode( $search ) ]           = rawurlencode( $replace );
			}
			// Host only: it appears verbatim in every form, except a host:port when URL-encoded.
			$host      = (string) preg_replace( '#^//([^/]+).*$#', '$1', $from_host );
			$needles[] = $host;
			$needles[] = rawurlencode( $host );
		}

		foreach ( $paths as $from => $to ) {
			$from = rtrim( $from, '/' );
			$to   = rtrim( $to, '/' );
			if ( '' === $from ) {
				continue;
			}
			$pairs[ $from . '/' ]                            = $to . '/';
			$pairs[ str_replace( '/', '\/', $from ) . '\/' ] = str_replace( '/', '\/', $to ) . '\/';
			$needles[]                                       = $from;
			$needles[]                                       = str_replace( '/', '\/', $from );
		}

		return new self( $pairs, $needles );
	}

	public function replace( string $value ): string {
		if ( ! $this->pairs || ! $this->contains_needle( $value ) ) {
			return $value;
		}

		if ( Serialized::looks_serialized( $value ) ) {
			$result = Serialized::replace( $value, fn( string $s ): string => strtr( $s, $this->pairs ) );
			if ( null !== $result ) {
				return $result;
			}
			++$this->broken_serialized;
		}

		return strtr( $value, $this->pairs );
	}

	/**
	 * @return array<string, string>
	 */
	public function pairs(): array {
		return $this->pairs;
	}

	private function contains_needle( string $value ): bool {
		foreach ( $this->needles as $needle ) {
			if ( str_contains( $value, $needle ) ) {
				return true;
			}
		}
		return false;
	}
}
