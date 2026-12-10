<?php

namespace Enigmic\SiteTools\Tests\Unit;

use Enigmic\SiteTools\Migration\Support\Requirements;
use PHPUnit\Framework\TestCase;

final class RequirementsTest extends TestCase {

	public function test_typical_shared_host_passes_with_warnings(): void {
		$checks = Requirements::evaluate(
			$this->env(
				[
					'memory_limit'       => '64M',
					'max_execution_time' => 20,
					'disk_free_space'    => false,
				]
			)
		);

		$this->assertTrue( Requirements::passes( $checks ) );
		$this->assertSame( Requirements::WARN, $this->status( $checks, 'memory' ) );
		$this->assertSame( Requirements::WARN, $this->status( $checks, 'time_limit' ) );
		$this->assertSame( Requirements::WARN, $this->status( $checks, 'disk_free_space' ) );
	}

	public function test_well_provisioned_host_passes_everything(): void {
		$checks = Requirements::evaluate( $this->env() );

		foreach ( $checks as $check ) {
			$this->assertSame( Requirements::PASS, $check['status'], $check['id'] );
		}
	}

	public function test_unlimited_values_pass(): void {
		$checks = Requirements::evaluate(
			$this->env(
				[
					'memory_limit'       => '-1',
					'max_execution_time' => 0,
				]
			)
		);

		$this->assertSame( Requirements::PASS, $this->status( $checks, 'memory' ) );
		$this->assertSame( Requirements::PASS, $this->status( $checks, 'time_limit' ) );
	}

	/**
	 * @dataProvider blockers
	 * @param array<string, mixed> $overrides
	 */
	public function test_blockers_fail( array $overrides, string $id ): void {
		$checks = Requirements::evaluate( $this->env( $overrides ) );

		$this->assertSame( Requirements::FAIL, $this->status( $checks, $id ) );
		$this->assertFalse( Requirements::passes( $checks ) );
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function blockers(): array {
		return [
			'old php'   => [ [ 'php_version' => '7.4.33' ], 'php' ],
			'old wp'    => [ [ 'wp_version' => '6.3.2' ], 'wp' ],
			'multisite' => [ [ 'multisite' => true ], 'single_site' ],
			'no zlib'   => [ [ 'extensions' => [ 'curl', 'json', 'sodium' ] ], 'zlib' ],
		];
	}

	/**
	 * @param array<string, mixed> $overrides
	 * @return array{php_version: string, wp_version: string, extensions: list<string>, multisite: bool, memory_limit: string, max_execution_time: int, disk_free_space: bool}
	 */
	private function env( array $overrides = [] ): array {
		return array_merge(
			[
				'php_version'        => '8.0.30',
				'wp_version'         => '6.8.1',
				'extensions'         => [ 'curl', 'json', 'sodium', 'zlib' ],
				'multisite'          => false,
				'memory_limit'       => '256M',
				'max_execution_time' => 60,
				'disk_free_space'    => true,
			],
			$overrides
		);
	}

	/**
	 * @param list<array{id: string, status: string}> $checks
	 */
	private function status( array $checks, string $id ): string {
		foreach ( $checks as $check ) {
			if ( $id === $check['id'] ) {
				return $check['status'];
			}
		}
		$this->fail( "No check with id $id" );
	}
}
