<?php

namespace Enigmic\SiteTools\Tests\Unit;

use Enigmic\SiteTools\Migration\Support\Ini;
use PHPUnit\Framework\TestCase;

final class IniTest extends TestCase {

	/**
	 * @dataProvider values
	 */
	public function test_to_bytes( string $value, int $expected ): void {
		$this->assertSame( $expected, Ini::to_bytes( $value ) );
	}

	/**
	 * @return array<string, array{string, int}>
	 */
	public static function values(): array {
		return [
			'unlimited' => [ '-1', -1 ],
			'empty'     => [ '', 0 ],
			'bytes'     => [ '1024', 1024 ],
			'kilobytes' => [ '64K', 64 * 1024 ],
			'megabytes' => [ '128M', 128 * 1024 * 1024 ],
			'lowercase' => [ '256m', 256 * 1024 * 1024 ],
			'gigabytes' => [ '2G', 2 * 1024 * 1024 * 1024 ],
			'spaces'    => [ ' 512M ', 512 * 1024 * 1024 ],
		];
	}
}
