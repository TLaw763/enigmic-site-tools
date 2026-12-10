<?php

namespace Enigmic\SiteTools\Tests\Unit\Core;

use Enigmic\SiteTools\Core\Requirements;
use PHPUnit\Framework\TestCase;

final class RequirementsTest extends TestCase {

	public function test_migration_runs_on_supported_single_sites(): void {
		$this->assertSame( [], Requirements::migration_blockers( '6.4', false ) );
		$this->assertSame( [], Requirements::migration_blockers( '6.7.1', false ) );
	}

	public function test_migration_needs_wordpress_6_4(): void {
		$blockers = Requirements::migration_blockers( '6.3.5', false );
		$this->assertCount( 1, $blockers );
		$this->assertStringContainsString( '6.4', $blockers[0] );
		$this->assertStringContainsString( '6.3.5', $blockers[0] );
	}

	public function test_migration_is_single_site_only(): void {
		$this->assertCount( 1, Requirements::migration_blockers( '6.4', true ) );
		$this->assertCount( 2, Requirements::migration_blockers( '5.8', true ) );
	}
}
