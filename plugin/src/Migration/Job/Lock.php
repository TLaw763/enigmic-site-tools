<?php

namespace Enigmic\SiteTools\Migration\Job;

/**
 * Exclusive per-job lock (flock) so two ticks never run at once, e.g. two open tabs.
 * Released automatically if the PHP process dies.
 */
final class Lock {

	/** @var resource|null */
	private $handle = null;

	public function __construct( private string $file ) {}

	public function acquire(): bool {
		$handle = fopen( $this->file, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return false;
		}
		if ( ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return false;
		}
		$this->handle = $handle;
		return true;
	}

	public function release(): void {
		if ( null !== $this->handle ) {
			flock( $this->handle, LOCK_UN );
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			$this->handle = null;
		}
	}

	public function __destruct() {
		$this->release();
	}
}
