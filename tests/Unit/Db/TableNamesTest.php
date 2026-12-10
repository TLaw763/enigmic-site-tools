<?php

namespace Enigmic\SiteTools\Tests\Unit\Db;

use Enigmic\SiteTools\Migration\Db\TableNames;
use PHPUnit\Framework\TestCase;

final class TableNamesTest extends TestCase {

	public function test_names(): void {
		$names = new TableNames( 'a1b2c3' );
		$this->assertSame( 'emt_a1b2c3_posts', $names->temp( 'posts' ) );
		$this->assertSame( 'rb_a1b2c3_posts', $names->snapshot( 'posts' ) );
		$this->assertSame( 'rbn_a1b2c3_posts', $names->undone( 'posts' ) );
	}

	public function test_long_names_fit_and_stay_unique(): void {
		$names = new TableNames( 'a1b2c3' );
		$a     = $names->snapshot( str_repeat( 'x', 60 ) . 'a' );
		$b     = $names->snapshot( str_repeat( 'x', 60 ) . 'b' );

		$this->assertLessThanOrEqual( 64, strlen( $a ) );
		$this->assertNotSame( $a, $b );
	}

	public function test_belonging_filters_other_sites_and_job_tables(): void {
		$all = [
			'wp_options',
			'wp_posts',
			'wp_wc_orders',
			'wp_staging_options',
			'wp_staging_posts',   // Another install whose prefix starts with ours.
			'wp_2_posts',                               // Multisite subsite.
			'emt_a1b2c3_posts',
			'rb_a1b2c3_posts',      // Job tables.
			'other_options',
		];

		$this->assertSame(
			[
				'options'   => 'wp_options',
				'posts'     => 'wp_posts',
				'wc_orders' => 'wp_wc_orders',
			],
			TableNames::belonging( 'wp_', $all )
		);
	}

	public function test_rejects_bad_short_id(): void {
		$this->expectException( \InvalidArgumentException::class );
		new TableNames( 'x;drop' );
	}
}
