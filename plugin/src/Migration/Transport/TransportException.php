<?php

namespace Enigmic\SiteTools\Migration\Transport;

final class TransportException extends \RuntimeException {

	/**
	 * @param int $retry_after Seconds the source asked us to wait (Retry-After), 0 if none.
	 */
	public function __construct( string $message, public int $status = 0, public int $retry_after = 0 ) {
		parent::__construct( $message );
	}
}
