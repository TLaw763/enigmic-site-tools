<?php

namespace Enigmic\SiteTools\Tests\Unit\Files;

use Enigmic\SiteTools\Migration\Files\Exclusions;
use Enigmic\SiteTools\Migration\Files\PathGuard;
use PHPUnit\Framework\TestCase;

final class ExclusionsTest extends TestCase {

	/**
	 * @dataProvider excluded
	 */
	public function test_excluded( string $rel, bool $is_dir, int $size = 0 ): void {
		$this->assertTrue( Exclusions::excluded( $rel, $is_dir, $size ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool, 2?: int}>
	 */
	public static function excluded(): array {
		return [
			'cache dir'        => [ 'cache', true ],
			'our data dir'     => [ 'enigmic-data-abc123', true ],
			'our plugin'       => [ 'plugins/enigmic-site-tools', true ],
			'old migration'    => [ 'plugins/enigmic-migration', true ],
			'elementor css'    => [ 'uploads/elementor/css', true ],
			'ai1wm backups'    => [ 'ai1wm-backups', true ],
			'object cache'     => [ 'object-cache.php', false ],
			'advanced cache'   => [ 'advanced-cache.php', false ],
			'wpe mu loader'    => [ 'mu-plugins/mu-plugin.php', false ],
			'wpe mu dir'       => [ 'mu-plugins/wpengine-common', true ],
			'wpe mu file'      => [ 'mu-plugins/wpe-wp-sign-on-plugin.php', false ],
			'ds store deep'    => [ 'uploads/2024/01/.DS_Store', false ],
			'wpress anywhere'  => [ 'uploads/site.wpress', false ],
			'stray backup zip' => [ 'uploads/site-backup.zip', false, 200 * 1024 * 1024 ],
		];
	}

	/**
	 * @dataProvider included
	 */
	public function test_included( string $rel, bool $is_dir, int $size = 0 ): void {
		$this->assertFalse( Exclusions::excluded( $rel, $is_dir, $size ) );
	}

	/**
	 * @return array<string, array{0: string, 1: bool, 2?: int}>
	 */
	public static function included(): array {
		return [
			'uploads'                  => [ 'uploads', true ],
			'theme'                    => [ 'themes/hello-elementor/style.css', false ],
			'plugin db.php'            => [ 'plugins/query-monitor/db.php', false ],
			'plugin object-cache'      => [ 'plugins/redis-cache/includes/object-cache.php', false ],
			'nested cache dir'         => [ 'plugins/foo/cache', true ],
			'agency mu-plugin'         => [ 'mu-plugins/agency-tweaks.php', false ],
			'elementor uploads'        => [ 'uploads/elementor/thumbs', true ],
			'small zip in uploads'     => [ 'uploads/brochure.zip', false, 2 * 1024 * 1024 ],
			'big zip in a year folder' => [ 'uploads/2024/05/video-pack.zip', false, 200 * 1024 * 1024 ],
		];
	}

	public function test_path_guard_accepts_relative_paths(): void {
		$this->assertSame( 'uploads/2024/a b.jpg', PathGuard::relative( 'uploads/2024/a b.jpg' ) );
		$this->assertSame( '/base/uploads/x', PathGuard::join( '/base/', 'uploads/x' ) );
	}

	/**
	 * @dataProvider unsafe
	 */
	public function test_path_guard_rejects( string $path ): void {
		$this->expectException( \InvalidArgumentException::class );
		PathGuard::relative( $path );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function unsafe(): array {
		return [
			'empty'      => [ '' ],
			'absolute'   => [ '/etc/passwd' ],
			'traversal'  => [ 'uploads/../../wp-config.php' ],
			'dot'        => [ 'uploads/./x' ],
			'double /'   => [ 'uploads//x' ],
			'null byte'  => [ "uploads/x\0.php" ],
			'backslash'  => [ 'uploads\\..\\x' ],
			'drive'      => [ 'C:/x' ],
			'trailing /' => [ 'uploads/' ],
		];
	}
}
