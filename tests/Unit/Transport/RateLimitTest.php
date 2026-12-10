<?php

namespace Enigmic\SiteTools\Tests\Unit\Transport;

use Enigmic\SiteTools\Migration\Transport\RateLimit;
use PHPUnit\Framework\TestCase;

final class RateLimitTest extends TestCase {

	public function test_retry_after_seconds_and_http_date(): void {
		$now = 1_800_000_000;

		$this->assertSame( 0, RateLimit::retry_after( '', $now ) );
		$this->assertSame( 120, RateLimit::retry_after( ' 120 ', $now ) );
		$this->assertSame( 90, RateLimit::retry_after( gmdate( 'D, d M Y H:i:s', $now + 90 ) . ' GMT', $now ) );
		$this->assertSame( 0, RateLimit::retry_after( gmdate( 'D, d M Y H:i:s', $now - 90 ) . ' GMT', $now ), 'date in the past' );
		$this->assertSame( 0, RateLimit::retry_after( 'soon', $now ) );
	}

	public function test_wait_doubles_up_to_a_cap(): void {
		$this->assertSame( 30, RateLimit::wait( 1, 0 ) );
		$this->assertSame( 60, RateLimit::wait( 2, 0 ) );
		$this->assertSame( 240, RateLimit::wait( 4, 0 ) );
		$this->assertSame( 300, RateLimit::wait( 9, 0 ) );
	}

	public function test_wait_honours_a_longer_retry_after_but_not_forever(): void {
		$this->assertSame( 600, RateLimit::wait( 1, 600 ) );
		$this->assertSame( 60, RateLimit::wait( 2, 5 ), 'never shorter than our own backoff' );
		$this->assertSame( RateLimit::GIVE_UP_AFTER, RateLimit::wait( 1, 86400 ) );
	}

	public function test_describe_firewall_page(): void {
		$html = '<html><head><style>body{color:red}</style><script>var a=1;</script><title>429</title></head>'
			. "<body>\n<h1>Too Many Requests</h1>\n<p>Blocked by   firewall</p></body></html>";

		$this->assertSame( 'server: LiteSpeed, "429 Too Many Requests Blocked by firewall"', RateLimit::describe( 'LiteSpeed', $html ) );
		$this->assertSame( '"429 Too Many Requests"', RateLimit::describe( '', '<title>429</title><h1>Too Many Requests</h1>' ), 'words either side of a tag stay apart' );
		$this->assertSame( '', RateLimit::describe( '', '' ) );
		$this->assertSame( 162, strlen( RateLimit::describe( '', str_repeat( 'x', 500 ) ) ), 'quoted and cut to 160 chars' );
	}
}
