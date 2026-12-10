<?php

namespace Enigmic\SiteTools\Tests\Integration;

use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Support\DataDir;
use Enigmic\SiteTools\Monitor\SiteToolsFacts;
use PHPUnit\Framework\TestCase;

final class SiteToolsFactsTest extends TestCase {

	private const PAGE = 'enigmic-rollback-test0123456789ab.php';

	protected function setUp(): void {
		delete_option( Keys::OPTION );
		foreach ( DataDir::subdirs( WP_CONTENT_DIR, 'enigmic-data-' ) as $dir ) {
			DataDir::remove_tree( $dir );
		}
	}

	protected function tearDown(): void {
		foreach ( Sql::tables( 'rb_' ) as $table ) {
			Sql::exec( 'DROP TABLE ' . Sql::quote( $table ) );
		}
		if ( is_file( ABSPATH . self::PAGE ) ) {
			unlink( ABSPATH . self::PAGE );
		}
		Job::clear_current();
		delete_option( Keys::OPTION );
	}

	public function test_a_site_without_migrations(): void {
		$facts = SiteToolsFacts::collect();
		$this->assertSame( [ 'version', 'build', 'modules', 'migration_blockers', 'legacy_plugins_active', 'source_keys', 'current_migration', 'snapshots', 'emergency_pages' ], array_keys( $facts ) );
		$this->assertTrue( $facts['modules']['monitoring'] );
		$this->assertSame(
			[
				'active'      => 0,
				'next_expiry' => null,
			],
			$facts['source_keys']
		);
		$this->assertNull( $facts['current_migration'] );
		$this->assertSame( 0, $facts['snapshots']['count'] );
		$this->assertSame( 0, $facts['emergency_pages']['count'] );
		$this->assertNull( DataDir::existing(), 'Reporting must not create a data dir.' );
	}

	public function test_keys_migration_snapshot_and_emergency_page(): void {
		Keys::create( 'Client launch', 24 );
		$job = Job::create( [ 'key' => '' ] );
		mkdir( $job->snapshot_dir() . '/files', 0777, true );
		file_put_contents( $job->snapshot_dir() . '/files/old.jpg', str_repeat( 'x', 1000 ) );
		Sql::exec( 'CREATE TABLE ' . Sql::quote( $job->names()->snapshot( 'options' ) ) . ' (id INT PRIMARY KEY)' );
		file_put_contents( ABSPATH . self::PAGE, '<?php' );

		$facts = SiteToolsFacts::collect();

		$this->assertSame( 1, $facts['source_keys']['active'] );
		$this->assertNotNull( $facts['source_keys']['next_expiry'] );
		$this->assertStringNotContainsString( 'Client launch', (string) wp_json_encode( $facts ), 'No key labels.' );
		$this->assertSame( Job::RUNNING, $facts['current_migration']['status'] );

		$this->assertSame( 1, $facts['snapshots']['count'] );
		$item = $facts['snapshots']['items'][0];
		$this->assertSame( $job->id, $item['job'] );
		$this->assertSame( 1000, $item['file_bytes'] );
		$this->assertGreaterThan( 0, $item['table_bytes'] );
		$this->assertSame( $item['file_bytes'] + $item['table_bytes'], $facts['snapshots']['bytes'] );

		$this->assertSame( 1, $facts['emergency_pages']['count'] );
		$this->assertStringNotContainsString( self::PAGE, (string) wp_json_encode( $facts ), 'No emergency page names.' );
	}
}
