<?php

namespace Enigmic\SiteTools\Migration\Job;

use Enigmic\SiteTools\Migration\Support\Ini;

/**
 * Time and memory budget for one tick, sized so it finishes well inside the host's
 * max_execution_time (30 s on many shared hosts).
 */
final class Deadline {

	private float $ends;
	private int $memory_ceiling;
	private bool $worked = false;

	public function __construct( float $seconds, private float $started = 0.0 ) {
		$this->started = $started ?: microtime( true );
		$this->ends    = $this->started + $seconds;

		$limit                = Ini::to_bytes( (string) ini_get( 'memory_limit' ) );
		$this->memory_ceiling = $limit > 0 ? (int) ( $limit * 0.7 ) : PHP_INT_MAX;
	}

	/**
	 * Tick length for this host: min(20 s, 60 % of max_execution_time), or ENIGMIC_TICK_SECONDS.
	 */
	public static function for_tick(): self {
		if ( defined( 'ENIGMIC_TICK_SECONDS' ) ) {
			return new self( (float) constant( 'ENIGMIC_TICK_SECONDS' ) );
		}
		$max = (int) ini_get( 'max_execution_time' );
		return new self( $max > 0 ? min( 20.0, $max * 0.6 ) : 20.0 );
	}

	public function remaining(): float {
		return $this->ends - microtime( true );
	}

	/**
	 * True while there is time and memory for another unit of work expected to take $need
	 * seconds. Always true until the tick has done one unit (see worked()), so a tick shorter
	 * than a unit still makes progress instead of looping forever.
	 */
	public function has( float $need = 1.0 ): bool {
		if ( ! $this->worked ) {
			return true;
		}
		return $this->remaining() > $need && memory_get_usage( true ) < $this->memory_ceiling;
	}

	/**
	 * Records that a unit of work (one request to the source, one batch) was done.
	 */
	public function worked(): void {
		$this->worked = true;
	}

	public function at(): float {
		return $this->ends;
	}
}
