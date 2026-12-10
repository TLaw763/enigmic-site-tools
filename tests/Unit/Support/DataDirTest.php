<?php

namespace Enigmic\SiteTools\Tests\Unit\Support;

use Enigmic\SiteTools\Migration\Support\DataDir;
use PHPUnit\Framework\TestCase;

final class DataDirTest extends TestCase {

	public function test_subdirs_works_under_a_path_glob_would_misread(): void {
		$root = sys_get_temp_dir() . '/enigmic-[01]test-' . bin2hex( random_bytes( 4 ) );
		mkdir( "$root/enigmic-data-abc", 0777, true );
		mkdir( "$root/other", 0777, true );
		touch( "$root/enigmic-data-file" );
		try {
			$this->assertSame( [], glob( "$root/enigmic-data-*" ) ?: [], 'Precondition: glob() misreads [01] as a pattern.' );
			$this->assertSame( [ "$root/enigmic-data-abc" ], DataDir::subdirs( $root, 'enigmic-data-' ) );
			$this->assertSame( [ "$root/enigmic-data-abc", "$root/other" ], DataDir::subdirs( $root ) );
			$this->assertSame( [], DataDir::subdirs( "$root/missing" ) );
		} finally {
			unlink( "$root/enigmic-data-file" );
			rmdir( "$root/enigmic-data-abc" );
			rmdir( "$root/other" );
			rmdir( $root );
		}
	}
}
