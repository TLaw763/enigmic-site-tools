<?php

namespace Enigmic\SiteTools\Migration\Support;

final class Ini {

	/**
	 * Converts php.ini shorthand ("128M", "1G", "-1") to bytes. -1 means unlimited.
	 */
	public static function to_bytes( string $value ): int {
		$value = trim( $value );
		if ( '' === $value ) {
			return 0;
		}
		if ( '-1' === $value ) {
			return -1;
		}

		$number = (int) $value;
		switch ( strtolower( substr( $value, -1 ) ) ) {
			case 'g':
				return $number * 1024 * 1024 * 1024;
			case 'm':
				return $number * 1024 * 1024;
			case 'k':
				return $number * 1024;
			default:
				return $number;
		}
	}
}
