<?php

namespace Enigmic\SiteTools\Tests\Unit\Job;

use Enigmic\SiteTools\Migration\Job\Deadline;
use PHPUnit\Framework\TestCase;

final class DeadlineTest extends TestCase {

	public function test_first_unit_always_allowed_so_short_ticks_progress(): void {
		$deadline = new Deadline( 0.0 );

		$this->assertTrue( $deadline->has( 10 ), 'nothing done yet' );
		$deadline->worked();
		$this->assertFalse( $deadline->has( 10 ), 'out of time after one unit' );
	}

	public function test_has_respects_remaining_time(): void {
		$deadline = new Deadline( 30.0 );
		$deadline->worked();

		$this->assertTrue( $deadline->has( 5 ) );
		$this->assertFalse( $deadline->has( 60 ) );
	}
}
