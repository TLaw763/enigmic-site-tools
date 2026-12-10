<?php

namespace Enigmic\SiteTools\Tests\Unit\Monitor;

use Enigmic\SiteTools\Monitor\Auth;
use PHPUnit\Framework\TestCase;

final class AuthTest extends TestCase {

	public function test_key_header_wins(): void {
		$this->assertSame( 'abc', Auth::extract( ' abc ', 'Bearer other' ) );
	}

	public function test_bearer_fallback(): void {
		$this->assertSame( 'abc', Auth::extract( null, 'Bearer abc' ) );
		$this->assertSame( 'abc', Auth::extract( '', 'Bearer  abc ' ) );
	}

	public function test_no_key(): void {
		$this->assertSame( '', Auth::extract( null, null ) );
		$this->assertSame( '', Auth::extract( '   ', 'Basic dXNlcjpwYXNz' ) );
		$this->assertSame( '', Auth::extract( null, 'bearer abc' ) );
	}

	public function test_verify(): void {
		$this->assertSame( Auth::OK, Auth::verify( 'secret', 'secret' ) );
		$this->assertSame( Auth::MISSING, Auth::verify( '', 'secret' ) );
		$this->assertSame( Auth::INVALID, Auth::verify( 'wrong', 'secret' ) );
		$this->assertSame( Auth::INVALID, Auth::verify( 'secre', 'secret' ) );
	}

	public function test_a_site_without_a_key_never_matches(): void {
		$this->assertSame( Auth::INVALID, Auth::verify( 'x', false ) );
		$this->assertSame( Auth::INVALID, Auth::verify( 'x', '' ) );
		$this->assertSame( Auth::INVALID, Auth::verify( '1', 1 ) );
	}
}
