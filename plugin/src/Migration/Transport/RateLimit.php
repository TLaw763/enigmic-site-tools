<?php

namespace Enigmic\SiteTools\Migration\Transport;

/**
 * Backing off when the source host answers HTTP 429 (a host firewall rate-limiting the
 * destination's IP). Pure: no WordPress calls.
 */
final class RateLimit {

	public const STATUS = 429;

	/** Waits double from this… */
	private const FIRST_WAIT = 30;

	/** …up to this. */
	private const MAX_WAIT = 300;

	/** Give up once the source has refused us for this long. */
	public const GIVE_UP_AFTER = 1800;

	/**
	 * Seconds asked for by a Retry-After header (delta-seconds or an HTTP date), 0 if none.
	 */
	public static function retry_after( string $header, int $now ): int {
		$header = trim( $header );
		if ( '' === $header ) {
			return 0;
		}
		if ( ctype_digit( $header ) ) {
			return (int) $header;
		}
		$at = strtotime( $header );
		return false === $at ? 0 : max( 0, $at - $now );
	}

	/**
	 * How long to wait before the next try, after $hits consecutive 429s (1 = the first).
	 * Honours Retry-After, but never waits less than our own backoff.
	 */
	public static function wait( int $hits, int $retry_after ): int {
		$backoff = (int) min( self::MAX_WAIT, self::FIRST_WAIT * 2 ** max( 0, $hits - 1 ) );
		return min( self::GIVE_UP_AFTER, max( $backoff, $retry_after ) );
	}

	/**
	 * Short description of a non-JSON error response (a firewall page), for the log.
	 */
	public static function describe( string $server, string $body ): string {
		$parts = [];
		if ( '' !== trim( $server ) ) {
			$parts[] = 'server: ' . trim( $server );
		}
		$html = (string) preg_replace( '#<(script|style)\b.*?</\1>#is', ' ', $body );
		$text = trim( (string) preg_replace( '/\s+/', ' ', strip_tags( str_replace( '<', ' <', $html ) ) ) );
		if ( '' !== $text ) {
			$parts[] = '"' . ( strlen( $text ) > 160 ? substr( $text, 0, 157 ) . '...' : $text ) . '"';
		}
		return implode( ', ', $parts );
	}
}
