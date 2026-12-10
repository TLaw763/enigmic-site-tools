<?php

namespace Enigmic\SiteTools\Tests\Unit\Db;

use Enigmic\SiteTools\Migration\Db\ActivePlugins;
use PHPUnit\Framework\TestCase;

final class ActivePluginsTest extends TestCase {

	private const ST  = 'enigmic-site-tools/enigmic-site-tools.php';
	private const OLD = 'enigmic-migration/enigmic-migration.php';

	public function test_export_adds_every_family_file(): void {
		$value = serialize( [ 'seo/seo.php', self::ST ] );
		$this->assertSame( [ 'seo/seo.php', self::ST, self::OLD ], unserialize( ActivePlugins::for_export( $value, ActivePlugins::FAMILY ) ) );
	}

	public function test_export_covers_a_renamed_install(): void {
		$renamed = 'site-tools-main/enigmic-site-tools.php';
		$family  = array_values( array_unique( array_merge( [ $renamed ], ActivePlugins::FAMILY ) ) );
		$this->assertSame( [ $renamed, self::ST, self::OLD ], unserialize( ActivePlugins::for_export( serialize( [ $renamed ] ), $family ) ) );
	}

	public function test_export_leaves_other_values_alone(): void {
		$no_family = serialize( [ 'seo/seo.php' ] );
		$this->assertSame( $no_family, ActivePlugins::for_export( $no_family, ActivePlugins::FAMILY ) );
		$this->assertSame( 'not serialized', ActivePlugins::for_export( 'not serialized', ActivePlugins::FAMILY ) );
	}

	public function test_dest_adds_itself_and_drops_dangling_family_entries(): void {
		// From a source running Enigmic Migration: its file never arrives here.
		$value  = serialize( [ 'seo/seo.php', self::OLD, 'gone/gone.php' ] );
		$staged = ActivePlugins::for_dest( $value, self::ST, ActivePlugins::FAMILY, static fn(): bool => false );
		$this->assertSame( [ 'seo/seo.php', 'gone/gone.php', self::ST ], unserialize( $staged ), 'Only family entries are dropped.' );
	}

	public function test_dest_keeps_family_plugins_that_exist_here(): void {
		$value  = serialize( [ self::OLD, self::ST ] );
		$staged = ActivePlugins::for_dest( $value, self::ST, ActivePlugins::FAMILY, static fn( string $file ): bool => self::OLD === $file );
		$this->assertSame( [ self::OLD, self::ST ], unserialize( $staged ) );
	}

	public function test_dest_with_no_list(): void {
		$this->assertSame( [ self::ST ], unserialize( ActivePlugins::for_dest( '', self::ST, ActivePlugins::FAMILY, static fn(): bool => true ) ) );
	}
}
