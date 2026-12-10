<?php

namespace Enigmic\SiteTools\Tests\Unit\Rollback;

use Enigmic\SiteTools\Migration\Rollback\Emergency;
use Enigmic\SiteTools\Migration\Rollback\EmergencyPage;
use PHPUnit\Framework\TestCase;

final class EmergencyTest extends TestCase {

	private string $tmp = '';

	protected function tearDown(): void {
		if ( '' !== $this->tmp ) {
			exec( 'rm -rf ' . escapeshellarg( $this->tmp ) );
		}
	}

	public function test_reverse_moves_newest_first_and_resumable(): void {
		$this->tmp = sys_get_temp_dir() . '/enigmic-emergency-' . bin2hex( random_bytes( 4 ) );
		mkdir( "$this->tmp/live", 0755, true );
		mkdir( "$this->tmp/snapshot/plugins", 0755, true );
		mkdir( "$this->tmp/live/plugins", 0755, true );
		file_put_contents( "$this->tmp/snapshot/plugins/old.php", 'old' );
		file_put_contents( "$this->tmp/live/plugins/new.php", 'new' );

		// Swap was: live/plugins -> snapshot/plugins, then staging/plugins -> live/plugins.
		$journal = [
			[ "$this->tmp/live/plugins", "$this->tmp/snapshot/plugins" ],
			[ "$this->tmp/staging/plugins", "$this->tmp/live/plugins" ],
		];
		Emergency::reverse_moves( $journal );

		$this->assertFileExists( "$this->tmp/live/plugins/old.php", 'old plugins back in place' );
		$this->assertFileExists( "$this->tmp/staging/plugins/new.php", 'migrated plugins back in staging (dir recreated)' );

		Emergency::reverse_moves( $journal );
		$this->assertFileExists( "$this->tmp/live/plugins/old.php", 'running it again changes nothing' );
	}

	public function test_reverse_moves_skips_moves_that_never_happened(): void {
		$this->tmp = sys_get_temp_dir() . '/enigmic-emergency-' . bin2hex( random_bytes( 4 ) );
		mkdir( "$this->tmp/live/themes", 0755, true );

		// Killed after journaling the move but before rename(): the live dir is still in place.
		Emergency::reverse_moves( [ [ "$this->tmp/live/themes", "$this->tmp/snapshot/themes" ] ] );

		$this->assertDirectoryExists( "$this->tmp/live/themes" );
		$this->assertDirectoryDoesNotExist( "$this->tmp/snapshot" );
	}

	public function test_db_swapped(): void {
		$swap = [
			'wp_posts'         => 'rb_a1b2c3_posts',
			'emt_a1b2c3_posts' => 'wp_posts',
		];
		$this->assertTrue( Emergency::db_swapped( [ 'db_swapped' => true ], [] ) );
		$this->assertFalse(
			Emergency::db_swapped(
				[
					'short'   => 'a1b2c3',
					'db_swap' => $swap,
				],
				[ 'wp_posts', 'emt_a1b2c3_posts' ]
			),
			'planned, not run: live names exist but no snapshot'
		);
		$this->assertTrue(
			Emergency::db_swapped(
				[
					'short'   => 'a1b2c3',
					'db_swap' => $swap,
				],
				[ 'wp_posts', 'rb_a1b2c3_posts' ]
			),
			'killed after the RENAME, before saving'
		);
		$this->assertFalse( Emergency::db_swapped( [ 'short' => 'a1b2c3' ], [ 'rb_a1b2c3_posts' ] ), 'no swap planned' );
	}

	public function test_undo_renames(): void {
		$swap   = [
			'wp_posts'         => 'rb_a1b2c3_posts',
			'wp_old_only'      => 'rb_a1b2c3_old_only',
			'emt_a1b2c3_posts' => 'wp_posts',
			'emt_a1b2c3_users' => 'wp_users',
		];
		$tables = [ 'wp_posts', 'wp_users', 'wp_added_after_launch', 'rb_a1b2c3_posts', 'rb_a1b2c3_old_only', 'wp_staging_options', 'wp_staging_posts', 'other_posts' ];

		$this->assertSame(
			[
				'wp_added_after_launch' => 'rbn_a1b2c3_added_after_launch',
				'wp_posts'              => 'rbn_a1b2c3_posts',
				'wp_users'              => 'rbn_a1b2c3_users',
				'rb_a1b2c3_posts'       => 'wp_posts',
				'rb_a1b2c3_old_only'    => 'wp_old_only',
			],
			Emergency::undo_renames( 'wp_', 'a1b2c3', $swap, $tables )
		);
	}

	public function test_parse_wp_config(): void {
		$php = <<<'PHP'
<?php
// define( 'DB_NAME', 'commented_out' );
/* define( 'DB_USER', 'also_commented' ); */
define( 'DB_NAME', 'site_db' );
define('DB_USER',"site_user");
define( 'DB_PASSWORD', 'it\'s a \\ pass' );
define( 'DB_HOST', getenv( 'DB_HOST' ) );
define( 'DB_HOST', 'localhost:/tmp/mysql.sock' );
define( 'DB_NAME', 'second_define_ignored' );
define( 'DB_CHARSET', "utf8mb4" );
$table_prefix = 'wp_';
require_once ABSPATH . 'wp-settings.php';
PHP;

		$this->assertSame(
			[
				'DB_NAME'     => 'site_db',
				'DB_USER'     => 'site_user',
				'DB_PASSWORD' => 'it\'s a \\ pass',
				'DB_HOST'     => 'localhost:/tmp/mysql.sock',
				'DB_CHARSET'  => 'utf8mb4',
			],
			Emergency::parse_wp_config( $php )
		);
		$this->assertSame( [], Emergency::parse_wp_config( "<?php\ndefine( 'DB_PASSWORD', \$_ENV['PW'] );\n" ) );
	}

	public function test_parse_host(): void {
		$this->assertSame(
			[
				'host'   => 'localhost',
				'port'   => null,
				'socket' => null,
			],
			Emergency::parse_host( 'localhost' )
		);
		$this->assertSame(
			[
				'host'   => 'db.example.com',
				'port'   => 3307,
				'socket' => null,
			],
			Emergency::parse_host( 'db.example.com:3307' )
		);
		$this->assertSame(
			[
				'host'   => 'localhost',
				'port'   => null,
				'socket' => '/tmp/mysql.sock',
			],
			Emergency::parse_host( 'localhost:/tmp/mysql.sock' )
		);
		$this->assertSame(
			[
				'host'   => '::1',
				'port'   => 3307,
				'socket' => null,
			],
			Emergency::parse_host( '[::1]:3307' )
		);
	}

	public function test_page_classes_combine_into_one_valid_file(): void {
		$braced = new \ReflectionMethod( EmergencyPage::class, 'braced' );
		$braced->setAccessible( true );
		$src  = dirname( __DIR__, 3 ) . '/plugin/src/Migration';
		$code = "<?php\n" . $braced->invoke( null, (string) file_get_contents( "$src/Db/TableNames.php" ) )
			. $braced->invoke( null, (string) file_get_contents( "$src/Rollback/Emergency.php" ) )
			. "namespace {\n\techo \\Enigmic\\SiteTools\\Migration\\Rollback\\Emergency::parse_host( 'h:1' )['port'], ' ', count( \\Enigmic\\SiteTools\\Migration\\Db\\TableNames::belonging( 'wp_', [ 'wp_posts' ] ) );\n}\n";

		$this->tmp = sys_get_temp_dir() . '/enigmic-emergency-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->tmp );
		file_put_contents( "$this->tmp/page.php", $code );
		exec( PHP_BINARY . ' ' . escapeshellarg( "$this->tmp/page.php" ) . ' 2>&1', $out, $status );

		$this->assertSame( 0, $status, implode( "\n", $out ) );
		$this->assertSame( '1 1', implode( '', $out ), 'both classes load and run outside WordPress' );
	}
}
