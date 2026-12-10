<?php

namespace Enigmic\SiteTools\Tests\Integration;

use Enigmic\SiteTools\Migration\Db\Sql;
use Enigmic\SiteTools\Migration\Job\Steps\KeepTables;
use PHPUnit\Framework\TestCase;

/**
 * The destination's own enigmic_* options survive the swap (they are copied into the staged
 * options table); the source's never arrive (RowTransformer skips them on import).
 */
final class KeepOptionsTest extends TestCase {

	private const TEMP = 'emt_test01_options';

	protected function setUp(): void {
		global $wpdb;
		Sql::exec( 'DROP TABLE IF EXISTS ' . self::TEMP );
		Sql::exec( 'CREATE TABLE ' . self::TEMP . " LIKE {$wpdb->options}" );
		// Imported rows: one takes an option_id the live site also uses.
		$taken = (int) $wpdb->get_var( "SELECT MAX(option_id) FROM {$wpdb->options}" );
		$wpdb->insert(
			self::TEMP,
			[
				'option_id'    => $taken,
				'option_name'  => 'blogname',
				'option_value' => 'Source site',
				'autoload'     => 'yes',
			]
		);
		$wpdb->insert(
			self::TEMP,
			[
				'option_name'  => 'siteurl',
				'option_value' => 'http://source.test',
				'autoload'     => 'yes',
			]
		);

		update_option( 'enigmic_audit_api_key', 'dest-key', false );
		update_option( 'enigmic_modules', [ 'migration' => true ] );
		update_option( 'enigmic_source_keys', [ 'abc' => [ 'label' => 'x' ] ], false );
		update_option( 'enigmicx_other', 'not ours' );
	}

	protected function tearDown(): void {
		Sql::exec( 'DROP TABLE IF EXISTS ' . self::TEMP );
		delete_option( 'enigmicx_other' );
	}

	public function test_own_options_are_kept_and_source_keys_are_not(): void {
		global $wpdb;
		$kept = KeepTables::keep_own_options( $wpdb->options, self::TEMP );
		// Rerunning (a killed request) changes nothing.
		$this->assertSame( $kept, KeepTables::keep_own_options( $wpdb->options, self::TEMP ) );

		$rows = $wpdb->get_results( 'SELECT option_name, option_value, autoload FROM ' . self::TEMP, OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant table name.
		$this->assertSame( 'dest-key', $rows['enigmic_audit_api_key']->option_value );
		$this->assertSame( $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'enigmic_audit_api_key'" ), $rows['enigmic_audit_api_key']->autoload ); // 'no' or 'off' depending on the WordPress version.
		$this->assertSame( [ 'migration' => true ], maybe_unserialize( $rows['enigmic_modules']->option_value ) );
		$this->assertArrayNotHasKey( 'enigmic_source_keys', $rows );
		$this->assertArrayNotHasKey( 'enigmicx_other', $rows, 'Underscore is matched literally.' );
		$this->assertSame( 'Source site', $rows['blogname']->option_value, 'Imported rows untouched.' );
		$this->assertSame( count( $rows ) - 2, $kept );
	}
}
