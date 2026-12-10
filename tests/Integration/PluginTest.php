<?php

namespace Enigmic\SiteTools\Tests\Integration;

use Enigmic\SiteTools\Core\Admin\Shell;
use Enigmic\SiteTools\Core\Modules;
use Enigmic\SiteTools\Core\Updater;
use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Support\DataDir;
use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase {

	protected function setUp(): void {
		// A fresh install: no module choice, no source keys, no data dir.
		delete_option( Modules::OPTION );
		delete_option( Keys::OPTION );
		foreach ( DataDir::subdirs( WP_CONTENT_DIR, 'enigmic-data-' ) as $dir ) {
			DataDir::remove_tree( $dir );
		}
	}

	public function test_plugin_is_active_and_loaded(): void {
		$this->assertTrue( is_plugin_active( 'enigmic-site-tools/enigmic-site-tools.php' ) );
		$this->assertSame( ENIGMIC_ST_VERSION, get_plugin_data( ENIGMIC_ST_FILE, false, false )['Version'] );
	}

	public function test_migration_is_off_on_a_fresh_install(): void {
		$this->assertFalse( Modules::enabled( Modules::MIGRATION ) );
		$this->assertSame( [ 'overview', 'monitoring' ], array_keys( Shell::tabs() ) );
		$this->assertStringContainsString( 'wp enigmic modules enable migration', $this->render() );
	}

	public function test_earlier_source_keys_turn_migration_on(): void {
		add_option( Keys::OPTION, [] );
		$this->assertTrue( Modules::enabled( Modules::MIGRATION ) );
	}

	public function test_switching_migration_on_and_off(): void {
		Modules::set( Modules::MIGRATION, true );
		$this->assertTrue( Modules::active( Modules::MIGRATION ) );
		$this->assertArrayHasKey( 'migrate', Shell::tabs() );
		$this->assertStringContainsString( 'Environment', $this->render( 'system' ) );

		Modules::set( Modules::MIGRATION, false );
		$this->assertFalse( Modules::active( Modules::MIGRATION ) );
		$this->assertSame( [ 'overview', 'monitoring' ], array_keys( Shell::tabs() ) );
		// A migration tab asked for while the module is off falls back to Overview.
		$this->assertStringContainsString( 'Modules', $this->render( 'system' ) );
	}

	public function test_migration_stays_on_while_a_migration_exists(): void {
		Modules::set( Modules::MIGRATION, true );
		Job::create( [ 'key' => '' ] );
		try {
			$refused = '';
			try {
				Modules::set( Modules::MIGRATION, false );
			} catch ( \RuntimeException $e ) {
				$refused = $e->getMessage();
			}
			$this->assertStringContainsString( 'snapshot', $refused, 'Switching off with a migration in progress must be refused.' );
			// Even a stored "off" (e.g. from an older copy of the option) can't strand Undo.
			update_option( Modules::OPTION, [ Modules::MIGRATION => false ] );
			$this->assertTrue( Modules::enabled( Modules::MIGRATION ) );
		} finally {
			Job::clear_current();
		}
		$this->assertFalse( Modules::enabled( Modules::MIGRATION ) );
	}

	public function test_unknown_module_is_refused(): void {
		$this->expectException( \RuntimeException::class );
		Modules::set( 'nope', true );
	}

	public function test_admin_screen_is_for_admins_only(): void {
		Shell::register();
		wp_set_current_user( 1 );
		do_action( 'admin_menu' );
		$this->assertNotEmpty( menu_page_url( 'enigmic-site-tools', false ) );

		$html = $this->render();
		$this->assertStringContainsString( 'Modules', $html );
		$this->assertStringContainsString( 'Configured', $html );

		wp_set_current_user( 0 );
		ob_start();
		Shell::render();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_updater_uses_release_assets_and_the_optional_token(): void {
		$checker = Updater::checker();

		$this->assertNotNull( $checker );
		$this->assertSame( 'enigmic-site-tools', $checker->slug );

		$api = $checker->getVcsApi();
		$this->assertTrue( $api->isAuthenticationEnabled() );
		$this->assertTrue( $this->property( $api, 'releaseAssetsEnabled' ) );
		$this->assertSame( $api::REQUIRE_RELEASE_ASSETS, $this->property( $api, 'releaseAssetPreference' ) );
	}

	private function render( string $tab = '' ): string {
		wp_set_current_user( 1 );
		if ( '' !== $tab ) {
			$_GET['tab'] = $tab;
		}
		ob_start();
		Shell::render();
		unset( $_GET['tab'] );
		return (string) ob_get_clean();
	}

	/**
	 * @return mixed
	 */
	private function property( object $target, string $name ) {
		$property = new \ReflectionProperty( $target, $name );
		$property->setAccessible( true );
		return $property->getValue( $target );
	}
}
