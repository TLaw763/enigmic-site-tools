<?php

namespace Enigmic\SiteTools\Tests\Unit\Job;

use Enigmic\SiteTools\Migration\Job\Steps\Inventory;
use PHPUnit\Framework\TestCase;

final class RemovedPluginsTest extends TestCase {

	public function test_plugins_active_here_but_not_on_the_source(): void {
		$dest   = [
			'enigmic-site-tools/enigmic-site-tools.php' => 'Enigmic Site Tools',
			'shop/shop.php'                             => 'Shop',
			'seo/seo.php'                               => 'SEO',
			'gone/gone.php'                             => 'gone/gone.php', // Active but its files are missing.
			'forms/forms.php'                           => 'Forms',
		];
		$source = [
			'seo/seo.php'     => [
				'name'   => 'SEO',
				'active' => true,
			],
			'forms/forms.php' => [
				'name'   => 'Forms',
				'active' => false,
			],
		];
		$this->assertSame(
			[ 'Shop', 'gone/gone.php', 'Forms' ],
			Inventory::removed_plugins( $dest, $source, 'enigmic-site-tools/enigmic-site-tools.php' )
		);
	}

	public function test_nothing_removed(): void {
		$this->assertSame( [], Inventory::removed_plugins( [], [ 'a/a.php' => [ 'active' => true ] ], 'x/x.php' ) );
	}
}
