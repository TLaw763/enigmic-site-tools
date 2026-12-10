<?php

namespace Enigmic\SiteTools\Tests\Unit\Files;

use Enigmic\SiteTools\Migration\Files\CoreFiles;
use PHPUnit\Framework\TestCase;

final class CoreFilesTest extends TestCase {

	/**
	 * @dataProvider paths
	 */
	public function test_included( string $rel, bool $is_dir, bool $expected ): void {
		$this->assertSame( $expected, CoreFiles::included( $rel, $is_dir ) );
	}

	/**
	 * @return array<string, array{string, bool, bool}>
	 */
	public static function paths(): array {
		return [
			'wp-admin'                => [ 'wp-admin', true, true ],
			'wp-includes'             => [ 'wp-includes', true, true ],
			'nested core dir'         => [ 'wp-includes/js/dist', true, true ],
			'core file deep'          => [ 'wp-includes/js/dist/hooks.min.js', false, true ],
			'version.php'             => [ 'wp-includes/version.php', false, true ],
			'wp-settings.php'         => [ 'wp-settings.php', false, true ],
			'xmlrpc.php'              => [ 'xmlrpc.php', false, true ],
			'wp-config.php'           => [ 'wp-config.php', false, false ],
			'index.php kept'          => [ 'index.php', false, false ],
			'root .htaccess'          => [ '.htaccess', false, false ],
			'root .user.ini'          => [ '.user.ini', false, false ],
			'wp-content'              => [ 'wp-content', true, false ],
			'other app in web root'   => [ 'shop', true, false ],
			'stray root php'          => [ 'phpinfo.php', false, false ],
			'wp-admin .htaccess'      => [ 'wp-admin/.htaccess', false, false ],
			'wp-includes .user.ini'   => [ 'wp-includes/.user.ini', false, false ],
			'deep .htaccess is core'  => [ 'wp-includes/ID3/.htaccess', false, true ],
			'error_log in wp-admin'   => [ 'wp-admin/error_log', false, false ],
			'log file deep'           => [ 'wp-admin/includes/debug.log', false, false ],
			'DS_Store'                => [ 'wp-includes/.DS_Store', false, false ],
			'file under non-core dir' => [ 'wp-content/plugins/x.php', false, false ],
			'leading slash tolerated' => [ '/wp-load.php', false, true ],
		];
	}
}
