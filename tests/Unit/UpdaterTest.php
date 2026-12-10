<?php

namespace Enigmic\SiteTools\Tests\Unit;

use Enigmic\SiteTools\Core\Updater;
use PHPUnit\Framework\TestCase;

final class UpdaterTest extends TestCase {

	public function test_asset_filter_matches_only_the_ci_zip(): void {
		$this->assertSame( 1, preg_match( Updater::ASSET_REGEX, 'enigmic-site-tools.zip' ) );
		$this->assertSame( 0, preg_match( Updater::ASSET_REGEX, 'enigmic-site-tools-0.0.1.zip' ) );
		$this->assertSame( 0, preg_match( Updater::ASSET_REGEX, 'source.zip' ) );
		$this->assertSame( 0, preg_match( Updater::ASSET_REGEX, 'enigmic-site-tools-php74.zip' ) );
	}

	public function test_each_build_updates_only_from_its_own_zip(): void {
		$this->assertSame( 1, preg_match( Updater::asset_regex( 'main' ), 'enigmic-site-tools.zip' ) );
		$this->assertSame( 0, preg_match( Updater::asset_regex( 'main' ), 'enigmic-site-tools-php74.zip' ) );
		$this->assertSame( 1, preg_match( Updater::asset_regex( 'php74' ), 'enigmic-site-tools-php74.zip' ) );
		$this->assertSame( 0, preg_match( Updater::asset_regex( 'php74' ), 'enigmic-site-tools.zip' ) );
	}
}
