<?php

namespace Enigmic\SiteTools\Tests\Integration;

use Enigmic\SiteTools\Migration\Api\SourceController;
use Enigmic\SiteTools\Shared\Inventory;
use PHPUnit\Framework\TestCase;

final class InventoryTest extends TestCase {

	private const SELF = 'enigmic-site-tools/enigmic-site-tools.php';

	public function test_plugins_list_this_plugin_as_active(): void {
		$plugins = array_column( Inventory::plugins(), null, 'file' );
		$this->assertArrayHasKey( self::SELF, $plugins );
		$this->assertTrue( $plugins[ self::SELF ]['active'] );
		$this->assertSame( ENIGMIC_ST_VERSION, $plugins[ self::SELF ]['version'] );
		$this->assertSame( 'Enigmic Site Tools', Inventory::active_plugins()[ self::SELF ] );
	}

	public function test_active_plugins_keep_entries_whose_files_are_missing(): void {
		$before = get_option( 'active_plugins' );
		update_option( 'active_plugins', array_merge( (array) $before, [ 'missing/missing.php' ] ) );
		try {
			$this->assertSame( 'missing/missing.php', Inventory::active_plugins()['missing/missing.php'] );
		} finally {
			update_option( 'active_plugins', $before );
		}
	}

	public function test_theme_and_core(): void {
		$this->assertSame( get_stylesheet(), Inventory::theme()['stylesheet'] );
		$this->assertSame( get_template(), Inventory::theme()['template'] );
		$this->assertSame( get_bloginfo( 'version' ), Inventory::core()['version'] );
	}

	public function test_source_inventory_keeps_its_protocol_2_wire_format(): void {
		$data = SourceController::inventory()->get_data();
		$this->assertSame( get_stylesheet(), $data['theme'] );
		$this->assertSame( get_template(), $data['template'] );
		$this->assertSame(
			[
				'name'    => 'Enigmic Site Tools',
				'version' => ENIGMIC_ST_VERSION,
				'active'  => true,
			],
			$data['plugins'][ self::SELF ]
		);
		foreach ( $data['plugins'] as $plugin ) {
			$this->assertSame( [ 'name', 'version', 'active' ], array_keys( $plugin ) );
		}
	}
}
