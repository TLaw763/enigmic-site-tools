<?php

namespace Enigmic\SiteTools\Tests\Unit\Core;

use Enigmic\SiteTools\Core\Modules;
use PHPUnit\Framework\TestCase;

final class ModulesTest extends TestCase {

	public function test_fresh_install_is_off(): void {
		$this->assertFalse( Modules::resolve( null, false, false ) );
	}

	public function test_earlier_use_turns_it_on_when_nothing_is_stored(): void {
		$this->assertTrue( Modules::resolve( null, false, true ) );
	}

	public function test_stored_choice_wins_over_history(): void {
		$this->assertFalse( Modules::resolve( false, false, true ) );
		$this->assertTrue( Modules::resolve( true, false, false ) );
	}

	public function test_work_in_progress_forces_it_on(): void {
		$this->assertTrue( Modules::resolve( false, true, false ) );
		$this->assertTrue( Modules::resolve( null, true, false ) );
	}
}
