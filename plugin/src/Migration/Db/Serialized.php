<?php

namespace Enigmic\SiteTools\Migration\Db;

/**
 * Rewrites the string values inside PHP-serialized data and recomputes their lengths, without
 * calling unserialize() (no objects are instantiated, and classes that don't exist on this
 * site are handled the same as ones that do). Pure (no WordPress).
 *
 * Strings that are themselves serialized (double-serialized data) are rewritten recursively.
 * Custom-serialized objects (C:) and enums (E:) are copied verbatim.
 */
final class Serialized {

	private string $data;
	private int $pos = 0;
	private int $len;

	/** @var callable(string): string */
	private $transform;

	/**
	 * @param callable(string): string $transform
	 */
	private function __construct( string $data, callable $transform ) {
		$this->data      = $data;
		$this->len       = strlen( $data );
		$this->transform = $transform;
	}

	/**
	 * Cheap test for values worth parsing: arrays, objects, and strings.
	 */
	public static function looks_serialized( string $value ): bool {
		return 1 === preg_match( '/^(?:a:\d+:\{|O:\d+:"|s:\d+:"|C:\d+:")/', $value ) && in_array( substr( rtrim( $value ), -1 ), [ '}', ';' ], true );
	}

	/**
	 * @param callable(string): string $transform Applied to every string value and key.
	 * @return string|null The rewritten data, or null if $value is not valid serialized data.
	 */
	public static function replace( string $value, callable $transform ): ?string {
		if ( ! self::looks_serialized( $value ) ) {
			return null;
		}

		$parser = new self( $value, $transform );
		$result = $parser->value( 0 );
		if ( null === $result || $parser->pos !== $parser->len ) {
			return null;
		}
		return $result;
	}

	private function value( int $depth ): ?string {
		if ( $depth > 512 || $this->pos >= $this->len ) {
			return null;
		}

		switch ( $this->data[ $this->pos ] ) {
			case 'N':
				return $this->literal( 'N;' );
			case 'b':
			case 'i':
			case 'd':
			case 'r':
			case 'R':
				return $this->scalar();
			case 's':
				return $this->string();
			case 'a':
				return $this->compound( 'a', $depth );
			case 'O':
				return $this->compound( 'O', $depth );
			case 'C':
				return $this->custom();
			case 'E':
				return $this->enum();
			default:
				return null;
		}
	}

	private function literal( string $expected ): ?string {
		if ( substr( $this->data, $this->pos, strlen( $expected ) ) !== $expected ) {
			return null;
		}
		$this->pos += strlen( $expected );
		return $expected;
	}

	/** Scalars like i:42; d:1.5; b:1; r:3; copied as-is. */
	private function scalar(): ?string {
		if ( ! preg_match( '/\G[bidrR]:[^;:{}"]*;/', $this->data, $m, 0, $this->pos ) ) {
			return null;
		}
		$this->pos += strlen( $m[0] );
		return $m[0];
	}

	/** Reads `<tag>:<n>:` and returns n. */
	private function length( string $tag ): ?int {
		if ( ! preg_match( '/\G' . $tag . ':(\d+):/', $this->data, $m, 0, $this->pos ) ) {
			return null;
		}
		$this->pos += strlen( $m[0] );
		return (int) $m[1];
	}

	/** Reads `"<n bytes>"` and returns the bytes. */
	private function quoted( int $n ): ?string {
		if ( '"' !== ( $this->data[ $this->pos ] ?? '' ) || $this->pos + 1 + $n + 1 > $this->len || '"' !== $this->data[ $this->pos + 1 + $n ] ) {
			return null;
		}
		$bytes      = substr( $this->data, $this->pos + 1, $n );
		$this->pos += $n + 2;
		return $bytes;
	}

	private function string(): ?string {
		$n = $this->length( 's' );
		if ( null === $n ) {
			return null;
		}
		$raw = $this->quoted( $n );
		if ( null === $raw || null === $this->literal( ';' ) ) {
			return null;
		}

		$new = self::replace( $raw, $this->transform ) ?? ( $this->transform )( $raw );
		return 's:' . strlen( $new ) . ':"' . $new . '";';
	}

	private function compound( string $tag, int $depth ): ?string {
		$head = '';
		if ( 'O' === $tag ) {
			$class_len = $this->length( 'O' );
			$class     = null === $class_len ? null : $this->quoted( $class_len );
			if ( null === $class || ':' !== ( $this->data[ $this->pos ] ?? '' ) ) {
				return null;
			}
			++$this->pos;
			$head = 'O:' . strlen( $class ) . ':"' . $class . '":';
			if ( ! preg_match( '/\G(\d+):\{/', $this->data, $m, 0, $this->pos ) ) {
				return null;
			}
		} elseif ( ! preg_match( '/\Ga:(\d+):\{/', $this->data, $m, 0, $this->pos ) ) {
			return null;
		}

		$this->pos += strlen( $m[0] );
		$count      = (int) $m[1];
		$out        = $head . ( 'a' === $tag ? 'a:' : '' ) . $count . ':{';

		for ( $i = 0; $i < $count * 2; $i++ ) {
			$part = $this->value( $depth + 1 );
			if ( null === $part ) {
				return null;
			}
			$out .= $part;
		}

		return null === $this->literal( '}' ) ? null : $out . '}';
	}

	/** C:<n>:"Class":<m>:{<m bytes>} — opaque to us, copied verbatim. */
	private function custom(): ?string {
		$start     = $this->pos;
		$class_len = $this->length( 'C' );
		if ( null === $class_len || null === $this->quoted( $class_len ) || ! preg_match( '/\G:(\d+):\{/', $this->data, $m, 0, $this->pos ) ) {
			return null;
		}
		$this->pos += strlen( $m[0] ) + (int) $m[1];
		if ( null === $this->literal( '}' ) ) {
			return null;
		}
		return substr( $this->data, $start, $this->pos - $start );
	}

	/** E:<n>:"Enum:Case"; copied verbatim. */
	private function enum(): ?string {
		$start = $this->pos;
		$n     = $this->length( 'E' );
		if ( null === $n || null === $this->quoted( $n ) || null === $this->literal( ';' ) ) {
			return null;
		}
		return substr( $this->data, $start, $this->pos - $start );
	}
}
