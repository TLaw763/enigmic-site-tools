<?php

namespace Enigmic\SiteTools\Tests\Integration;

use Enigmic\SiteTools\Core\Modules;
use Enigmic\SiteTools\Core\Plugin;
use Enigmic\SiteTools\Core\Upgrade;
use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Support\DataDir;
use Enigmic\SiteTools\Monitor\Auth;
use PHPUnit\Framework\TestCase;

/**
 * Taking over from Enigmic Audit Helper and Enigmic Migration. The old plugins are stand-ins
 * with their real folder names (and the Audit Helper's real uninstall behaviour); they are
 * marked active in the option, not loaded.
 */
final class UpgradeTest extends TestCase {

	private const KEY = 'audit-helper-key-0123456789abcdef';

	protected function setUp(): void {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		self::write_plugin( 'enigmic-audit', 'Enigmic Audit Helper', "<?php\ndefined( 'WP_UNINSTALL_PLUGIN' ) || exit;\ndelete_option( 'enigmic_audit_api_key' );\n" );
		self::write_plugin( 'enigmic-migration', 'Enigmic Migration' );
		wp_clean_plugins_cache( false );

		delete_option( Modules::OPTION );
		delete_option( Keys::OPTION );
		delete_option( 'enigmic_upgrade_notice' );
		update_option( Auth::OPTION, self::KEY );
		foreach ( DataDir::subdirs( WP_CONTENT_DIR, 'enigmic-data-' ) as $dir ) {
			DataDir::remove_tree( $dir );
		}
		wp_set_current_user( 1 );
	}

	protected function tearDown(): void {
		update_option( 'active_plugins', [ Plugin::basename() ] );
	}

	public function test_replaces_both_and_keeps_the_key(): void {
		self::activate( Upgrade::AUDIT, Upgrade::MIGRATION );

		$this->assertSame( [ Upgrade::AUDIT, Upgrade::MIGRATION ], Upgrade::run() );

		$this->assertSame( [ Plugin::basename() ], array_values( (array) get_option( 'active_plugins' ) ) );
		$this->assertTrue( is_dir( WP_PLUGIN_DIR . '/enigmic-audit' ), 'Deactivated, not deleted.' );
		$this->assertSame( self::KEY, Auth::key() );
		$this->assertTrue( Modules::active( Modules::MIGRATION ), 'Migration is on because Enigmic Migration was.' );
		$this->assertStringContainsString( 'replaced Enigmic Audit Helper and Enigmic Migration', $this->notices() );
		$this->assertStringNotContainsString( 'replaced', $this->notices(), 'Shown once.' );
	}

	public function test_audit_helper_only_creates_a_missing_key_and_leaves_migration_off(): void {
		delete_option( Auth::OPTION );
		self::activate( Upgrade::AUDIT );

		$this->assertSame( [ Upgrade::AUDIT ], Upgrade::run() );
		$this->assertSame( 32, strlen( Auth::key() ) );
		$this->assertFalse( Modules::enabled( Modules::MIGRATION ) );
	}

	public function test_waits_while_the_old_plugin_has_a_migration_in_progress(): void {
		self::activate( Upgrade::AUDIT, Upgrade::MIGRATION );
		Modules::set( Modules::MIGRATION, true );
		Job::create( [ 'key' => '' ] );
		try {
			$this->assertSame( [], Upgrade::run() );
			$this->assertNotSame( '', Upgrade::blocker() );
			$this->assertTrue( is_plugin_active( Upgrade::MIGRATION ) );
			$this->assertTrue( is_plugin_active( Upgrade::AUDIT ), 'Both are left alone.' );
			$this->assertFalse( Modules::active( Modules::MIGRATION ), 'Site Tools must not answer the old plugin\'s requests.' );
			$this->assertStringContainsString( 'waiting to replace Enigmic Migration', $this->notices() );
		} finally {
			Job::clear_current();
		}

		// Once the migration is finished (or cancelled), the next admin page takes over.
		Upgrade::maybe_run();
		$this->assertFalse( is_plugin_active( Upgrade::MIGRATION ) );
		$this->assertTrue( Modules::active( Modules::MIGRATION ) );
	}

	public function test_takes_over_when_activated(): void {
		self::activate( Upgrade::AUDIT );
		Plugin::activate();
		do_action( 'activated_plugin', Plugin::basename(), false );
		$this->assertFalse( is_plugin_active( Upgrade::AUDIT ) );
	}

	public function test_deleting_the_audit_helper_keeps_the_shared_key(): void {
		require_once ABSPATH . 'wp-admin/includes/file.php'; // Loaded on every wp-admin page.
		$deleted = delete_plugins( [ Upgrade::AUDIT ] );

		$this->assertTrue( $deleted );
		$this->assertFalse( is_dir( WP_PLUGIN_DIR . '/enigmic-audit' ) );
		$this->assertSame( self::KEY, Auth::key(), 'Its uninstall.php deleted the key; Site Tools restores it.' );
	}

	private static function activate( string ...$files ): void {
		update_option( 'active_plugins', array_merge( [ Plugin::basename() ], $files ) );
	}

	private static function write_plugin( string $slug, string $name, string $uninstall = '' ): void {
		$dir = WP_PLUGIN_DIR . "/$slug";
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		file_put_contents( "$dir/$slug.php", "<?php\n/**\n * Plugin Name: $name\n * Version: 1.0.0\n */\n" );
		if ( '' !== $uninstall ) {
			file_put_contents( "$dir/uninstall.php", $uninstall );
		}
	}

	private function notices(): string {
		ob_start();
		Upgrade::notices();
		return (string) ob_get_clean();
	}
}
