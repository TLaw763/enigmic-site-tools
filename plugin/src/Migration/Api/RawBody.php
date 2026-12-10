<?php

namespace Enigmic\SiteTools\Migration\Api;

/**
 * Marks a REST response body to be sent as raw bytes instead of JSON (see SourceController::serve_raw).
 */
final class RawBody implements \JsonSerializable {

	public function __construct( public string $bytes ) {}

	public function jsonSerialize(): mixed {
		return [ 'bytes' => strlen( $this->bytes ) ];
	}
}
