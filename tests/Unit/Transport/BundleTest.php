<?php

namespace Enigmic\SiteTools\Tests\Unit\Transport;

use Enigmic\SiteTools\Migration\Transport\Bundle;
use PHPUnit\Framework\TestCase;

final class BundleTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir() . '/enigmic-bundle-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir . '/src/uploads/2024', 0777, true );
	}

	protected function tearDown(): void {
		exec( 'rm -rf ' . escapeshellarg( $this->dir ) );
	}

	public function test_round_trip_preserves_bytes_and_mtime(): void {
		$files = [
			'uploads/2024/a.txt'        => 'hello',
			'uploads/2024/empty.txt'    => '',
			'uploads/2024/bin.dat'      => random_bytes( 300000 ),
			'uploads/2024/ünï cødé.txt' => "line\nwith newlines\n{\"p\":\"fake header\"}\n",
		];
		$pairs = [];
		foreach ( $files as $rel => $data ) {
			file_put_contents( $this->dir . '/src/' . $rel, $data );
			touch( $this->dir . '/src/' . $rel, 1700000000 );
			$pairs[] = [ $rel, $this->dir . '/src/' . $rel ];
		}
		$pairs[] = [ 'uploads/gone.jpg', $this->dir . '/src/uploads/gone.jpg' ];

		$bundle = Bundle::encode( $pairs );
		file_put_contents( $this->dir . '/b.gz', $bundle['body'] );

		$this->assertSame( 4, $bundle['files'] );
		$this->assertSame( [ 'uploads/gone.jpg' ], $bundle['missing'] );

		$written = Bundle::extract( $this->dir . '/b.gz', $this->dir . '/out' );
		$this->assertCount( 4, $written );
		foreach ( $files as $rel => $data ) {
			$this->assertSame( $data, file_get_contents( $this->dir . '/out/' . $rel ), $rel );
			$this->assertSame( 1700000000, filemtime( $this->dir . '/out/' . $rel ) );
		}
	}

	public function test_rejects_traversal_in_headers(): void {
		$evil = gzencode( '{"p":"../evil.php","s":3,"m":0,"h":"' . sha1( 'bad' ) . '"}' . "\nbad" );
		file_put_contents( $this->dir . '/evil.gz', $evil );

		$this->expectException( \InvalidArgumentException::class );
		Bundle::extract( $this->dir . '/evil.gz', $this->dir . '/out' );
	}

	public function test_rejects_checksum_mismatch(): void {
		file_put_contents( $this->dir . '/bad.gz', gzencode( '{"p":"uploads/x","s":3,"m":0,"h":"' . sha1( 'abc' ) . '"}' . "\nxyz" ) );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'Checksum mismatch' );
		Bundle::extract( $this->dir . '/bad.gz', $this->dir . '/out' );
	}

	public function test_rejects_truncated_bundle(): void {
		file_put_contents( $this->dir . '/short.gz', gzencode( '{"p":"uploads/x","s":10,"m":0,"h":"x"}' . "\nabc" ) );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'ended inside' );
		Bundle::extract( $this->dir . '/short.gz', $this->dir . '/out' );
	}
}
