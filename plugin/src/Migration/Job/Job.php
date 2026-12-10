<?php

namespace Enigmic\SiteTools\Migration\Job;

use Enigmic\SiteTools\Migration\Db\TableNames;
use Enigmic\SiteTools\Migration\Support\DataDir;
use RuntimeException;

/**
 * A migration into this site. State lives in <data dir>/jobs/<id>/state.json (not the
 * database, which is replaced mid-job). One job is "current" at a time.
 */
final class Job {

	public const RUNNING     = 'running';
	public const WAITING     = 'waiting';      // At the confirm step, needs the operator.
	public const FAILED      = 'failed';       // Stopped before the swap; live site untouched. Can retry or abort.
	public const DONE        = 'done';
	public const ABORTED     = 'aborted';
	public const ROLLED_BACK = 'rolled_back';  // Swap failed and was undone, or the operator undid it.

	/** @var array<string, mixed> */
	public array $data;

	/**
	 * @param array<string, mixed> $data
	 */
	private function __construct( public string $id, array $data ) {
		$this->data = $data;
	}

	/**
	 * @param array<string, mixed> $data Initial state (key, dest facts, ...).
	 */
	public static function create( array $data ): self {
		$id  = gmdate( 'Ymd-His' ) . '-' . strtolower( wp_generate_password( 6, false ) );
		$job = new self(
			$id,
			$data + [
				'id'        => $id,
				'short'     => substr( $id, -6 ),
				'created'   => time(),
				'updated'   => time(),
				'status'    => self::RUNNING,
				'step'      => Runner::STEPS[0],
				'cursor'    => [],
				'progress'  => [],
				'error'     => null,
				'confirmed' => false,
				'journal'   => [],
				'report'    => [],
			]
		);
		DataDir::sub( 'jobs/' . $id );
		$job->save();
		DataDir::write_atomic( DataDir::path() . '/jobs/current', $id );
		return $job;
	}

	public static function current(): ?self {
		$pointer = DataDir::path() . '/jobs/current';
		$id      = is_file( $pointer ) ? trim( (string) file_get_contents( $pointer ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return '' === $id ? null : self::load( $id );
	}

	public static function load( string $id ): ?self {
		if ( ! preg_match( '/^\d{8}-\d{6}-[a-z0-9]{6}$/', $id ) ) {
			return null;
		}
		$file = DataDir::path() . "/jobs/$id/state.json";
		$data = is_file( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_array( $data ) ? new self( $id, $data ) : null;
	}

	/**
	 * Stops treating this job as current (it stays on disk with its snapshot).
	 */
	public static function clear_current(): void {
		$pointer = DataDir::path() . '/jobs/current';
		if ( is_file( $pointer ) ) {
			unlink( $pointer ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
	}

	public function save(): void {
		$this->data['updated'] = time();
		DataDir::write_atomic( $this->dir() . '/state.json', (string) wp_json_encode( $this->data, JSON_UNESCAPED_SLASHES ) );
	}

	public function dir(): string {
		return DataDir::path() . '/jobs/' . $this->id;
	}

	public function staging(): string {
		return $this->dir() . '/files';
	}

	/** Staged WordPress core (wp-admin, wp-includes, root files), when core moves too. */
	public function staging_core(): string {
		return $this->dir() . '/core';
	}

	/** Whether this migration replaces WordPress core (decided in preflight). */
	public function moves_core(): bool {
		return ! empty( ( (array) $this->get( 'plan', [] ) )['core'] );
	}

	public function snapshot_dir(): string {
		return DataDir::path() . '/snapshots/' . $this->id;
	}

	public function names(): TableNames {
		return new TableNames( (string) $this->data['short'] );
	}

	public function status(): string {
		return (string) $this->data['status'];
	}

	public function step(): string {
		return (string) $this->data['step'];
	}

	public function get( string $key, mixed $fallback = null ): mixed {
		return $this->data[ $key ] ?? $fallback;
	}

	public function set( string $key, mixed $value ): void {
		$this->data[ $key ] = $value;
	}

	/**
	 * @param array<string, int|float|string> $values
	 */
	public function progress( array $values ): void {
		$this->data['progress'] = array_merge( (array) $this->data['progress'], $values );
	}

	public function log( string $message, string $level = 'info' ): void {
		$line = wp_json_encode(
			[
				't'     => time(),
				'step'  => $this->step(),
				'level' => $level,
				'msg'   => $message,
			],
			JSON_UNESCAPED_SLASHES
		);
		file_put_contents( $this->dir() . '/job.log', $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * @return list<array{t: int, step: string, level: string, msg: string}>
	 */
	public function log_tail( int $lines = 30 ): array {
		$file = $this->dir() . '/job.log';
		if ( ! is_file( $file ) ) {
			return [];
		}
		$all  = file( $file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) ?: [];
		$tail = [];
		foreach ( array_slice( $all, -$lines ) as $line ) {
			$entry = json_decode( $line, true );
			if ( is_array( $entry ) ) {
				$tail[] = $entry;
			}
		}
		/** @var list<array{t: int, step: string, level: string, msg: string}> $tail */
		return $tail;
	}

	public function source_key(): \Enigmic\SiteTools\Migration\Api\ConnectionKey {
		$key = \Enigmic\SiteTools\Migration\Api\ConnectionKey::decode( (string) $this->get( 'key' ) );
		if ( $key->expired( time() ) ) {
			throw new RuntimeException( 'The connection key has expired. Generate a new key on the source site and start again.' );
		}
		return $key;
	}
}
