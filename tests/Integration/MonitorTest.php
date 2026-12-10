<?php

namespace Enigmic\SiteTools\Tests\Integration;

use Enigmic\SiteTools\Core\Admin\Shell;
use Enigmic\SiteTools\Monitor\Auth;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

final class MonitorTest extends TestCase {

	/** Top-level keys of Enigmic Audit Helper 1.0's /audit payload (which Enigmic Monitor parses), plus site_tools. */
	private const AUDIT_KEYS = [ 'generated_at', 'plugin_version', 'core', 'php', 'theme', 'plugins', 'mu_plugins', 'users', 'content', 'settings', 'security', 'cron', 'uploads', 'site_tools' ];

	protected function setUp(): void {
		update_option( Auth::OPTION, 'test-key-1234567890' );
	}

	public function test_health_is_public(): void {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/enigmic/v1/health' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			[
				'installed' => true,
				'version'   => ENIGMIC_ST_VERSION,
				'plugin'    => 'enigmic-site-tools',
			],
			$response->get_data()
		);
	}

	public function test_audit_needs_the_key(): void {
		$this->assertSame( 401, $this->audit()->get_status() );
		$this->assertSame( 403, $this->audit( [ 'X-Enigmic-Audit-Key' => 'wrong' ] )->get_status() );
		$this->assertSame( 200, $this->audit( [ 'X-Enigmic-Audit-Key' => 'test-key-1234567890' ] )->get_status() );
		$this->assertSame( 200, $this->audit( [ 'Authorization' => 'Bearer test-key-1234567890' ] )->get_status() );
	}

	public function test_audit_payload_keeps_the_audit_helper_shape(): void {
		$data = $this->audit( [ 'X-Enigmic-Audit-Key' => 'test-key-1234567890' ] )->get_data();
		$this->assertSame( self::AUDIT_KEYS, array_keys( $data ) );
		$this->assertSame( ENIGMIC_ST_VERSION, $data['plugin_version'] );
		$this->assertSame( get_bloginfo( 'version' ), $data['core']['version'] );
		$this->assertSame( PHP_VERSION, $data['php']['version'] );
		$this->assertSame( [ 'name', 'version', 'stylesheet', 'template', 'parent', 'update_available', 'update_version' ], array_keys( $data['theme'] ) );
		$files = array_column( $data['plugins'], 'file' );
		$this->assertContains( 'enigmic-site-tools/enigmic-site-tools.php', $files );
		$this->assertSame( [ 'file', 'name', 'version', 'active', 'author', 'update_available', 'update_version' ], array_keys( $data['plugins'][0] ) );
		$this->assertGreaterThanOrEqual( 1, $data['users']['total'] );
		$this->assertSame( [ 'event_count', 'overdue_hooks', 'wp_cron_disabled' ], array_keys( $data['cron'] ) );
		$this->assertSame( [ 'size_bytes', 'size_human' ], array_keys( $data['uploads'] ) );
	}

	public function test_existing_key_is_kept_and_regenerate_replaces_it(): void {
		$this->assertSame( 'test-key-1234567890', Auth::ensure_key() );

		$new = Auth::regenerate();
		$this->assertSame( 32, strlen( $new ) );
		$this->assertNotSame( 'test-key-1234567890', $new );
		$this->assertSame( 403, $this->audit( [ 'X-Enigmic-Audit-Key' => 'test-key-1234567890' ] )->get_status() );
		$this->assertSame( 200, $this->audit( [ 'X-Enigmic-Audit-Key' => $new ] )->get_status() );
	}

	public function test_a_site_without_a_key_gets_one(): void {
		delete_option( Auth::OPTION );
		$this->assertSame( 403, $this->audit( [ 'X-Enigmic-Audit-Key' => 'anything' ] )->get_status() );
		$this->assertSame( 32, strlen( Auth::ensure_key() ) );
	}

	public function test_monitoring_tab_shows_key_and_endpoints(): void {
		wp_set_current_user( 1 );
		$_GET['tab'] = 'monitoring';
		ob_start();
		Shell::render();
		$html = (string) ob_get_clean();
		unset( $_GET['tab'] );
		$this->assertStringContainsString( 'test-key-1234567890', $html );
		$this->assertStringContainsString( 'enigmic/v1/audit', $html );
		$this->assertStringNotContainsString( 'still active', $html );
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function audit( array $headers = [] ): \WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/enigmic/v1/audit' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		return rest_do_request( $request );
	}
}
