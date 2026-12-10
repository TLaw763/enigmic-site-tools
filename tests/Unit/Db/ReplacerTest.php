<?php

namespace Enigmic\SiteTools\Tests\Unit\Db;

use Enigmic\SiteTools\Migration\Db\Replacer;
use Enigmic\SiteTools\Migration\Db\Serialized;
use PHPUnit\Framework\TestCase;

final class ReplacerTest extends TestCase {

	private Replacer $replacer;

	protected function setUp(): void {
		$this->replacer = Replacer::for_migration(
			[ 'https://acme.wpengine.com' => 'https://acme.com' ],
			[ '/nas/content/live/acme' => '/home/acme/public_html' ]
		);
	}

	public function test_plain_url_forms(): void {
		$this->assertSame( 'see https://acme.com/about', $this->replacer->replace( 'see https://acme.wpengine.com/about' ) );
		$this->assertSame( 'see https://acme.com/about', $this->replacer->replace( 'see http://acme.wpengine.com/about' ) );
		$this->assertSame( '<img src="//acme.com/a.jpg">', $this->replacer->replace( '<img src="//acme.wpengine.com/a.jpg">' ) );
	}

	public function test_json_escaped_urls_as_in_elementor_data(): void {
		$json = json_encode( [ 'url' => 'https://acme.wpengine.com/wp-content/uploads/a.jpg' ] );
		$this->assertSame( '{"url":"https:\/\/acme.com\/wp-content\/uploads\/a.jpg"}', $this->replacer->replace( (string) $json ) );
	}

	public function test_url_encoded(): void {
		$this->assertSame( 'u=https%3A%2F%2Facme.com%2Fx', $this->replacer->replace( 'u=' . rawurlencode( 'https://acme.wpengine.com/x' ) ) );
	}

	public function test_paths(): void {
		$this->assertSame( '/home/acme/public_html/wp-content/x.log', $this->replacer->replace( '/nas/content/live/acme/wp-content/x.log' ) );
	}

	public function test_untouched_values_are_identical(): void {
		$this->assertSame( 'nothing to see', $this->replacer->replace( 'nothing to see' ) );
		$this->assertSame( 'https://other.com', $this->replacer->replace( 'https://other.com' ) );
	}

	public function test_serialized_lengths_are_recomputed(): void {
		$data = serialize(
			[
				'logo'  => 'https://acme.wpengine.com/logo.png',
				'urls'  => [ 'https://acme.wpengine.com/a', 'keep' ],
				'n'     => 5,
				'float' => 1.5,
				'flag'  => true,
				'null'  => null,
			]
		);

		$out = $this->replacer->replace( $data );

		$this->assertSame(
			[
				'logo'  => 'https://acme.com/logo.png',
				'urls'  => [ 'https://acme.com/a', 'keep' ],
				'n'     => 5,
				'float' => 1.5,
				'flag'  => true,
				'null'  => null,
			],
			unserialize( $out )
		);
	}

	public function test_objects_of_unknown_classes_keep_their_class(): void {
		$data = 'O:17:"Some_Missing_Cls1":2:{s:3:"url";s:29:"https://acme.wpengine.com/img";s:9:"' . "\0" . '*' . "\0" . 'secret";i:1;}';

		$out = (string) $this->replacer->replace( $data );

		$this->assertStringStartsWith( 'O:17:"Some_Missing_Cls1":2:{', $out );
		$this->assertStringContainsString( 's:20:"https://acme.com/img"', $out );
		$this->assertIsObject( unserialize( $out, [ 'allowed_classes' => false ] ) );
	}

	public function test_double_serialized(): void {
		$inner = serialize( [ 'u' => 'https://acme.wpengine.com' ] );
		$outer = serialize( [ 'inner' => $inner ] );

		$result = unserialize( $this->replacer->replace( $outer ) );

		$this->assertSame( [ 'u' => 'https://acme.com' ], unserialize( $result['inner'] ) );
	}

	public function test_multibyte_strings(): void {
		$data   = serialize( [ 'title' => 'Café — https://acme.wpengine.com/menü' ] );
		$result = unserialize( $this->replacer->replace( $data ) );
		$this->assertSame( 'Café — https://acme.com/menü', $result['title'] );
	}

	public function test_references_and_custom_serialization_are_preserved(): void {
		$obj        = new \ArrayObject( [ 'https://acme.wpengine.com' ] );
		$data       = serialize(
			[
				'a'   => 'https://acme.wpengine.com',
				'obj' => $obj,
			]
		);
		$serialized = (string) $this->replacer->replace( $data );

		$this->assertNotFalse( @unserialize( $serialized ) );
		$this->assertStringContainsString( 's:16:"https://acme.com"', $serialized );
	}

	public function test_broken_serialized_falls_back_to_plain_replace(): void {
		$broken = 'a:1:{s:3:"url";s:99:"https://acme.wpengine.com";}';

		$this->assertSame( 'a:1:{s:3:"url";s:99:"https://acme.com";}', $this->replacer->replace( $broken ) );
		$this->assertSame( 1, $this->replacer->broken_serialized );
	}

	public function test_scheme_change_and_ports(): void {
		$replacer = Replacer::for_migration( [ 'http://localhost:8081' => 'https://client.example' ], [] );

		$this->assertSame( 'https://client.example/x', $replacer->replace( 'http://localhost:8081/x' ) );
		$this->assertSame( rawurlencode( 'https://client.example/x' ), $replacer->replace( rawurlencode( 'http://localhost:8081/x' ) ) );
	}

	public function test_subdirectory_source(): void {
		$replacer = Replacer::for_migration( [ 'https://acme.com/staging' => 'https://acme.com' ], [] );

		$this->assertSame( 'https://acme.com/about', $replacer->replace( 'https://acme.com/staging/about' ) );
		$this->assertSame( 'https:\/\/acme.com\/about', $replacer->replace( 'https:\/\/acme.com\/staging\/about' ) );
		$this->assertSame( 'https://acme.com/other', $replacer->replace( 'https://acme.com/other' ) );
	}

	public function test_looks_serialized(): void {
		$this->assertTrue( Serialized::looks_serialized( 'a:0:{}' ) );
		$this->assertTrue( Serialized::looks_serialized( 's:1:"x";' ) );
		$this->assertFalse( Serialized::looks_serialized( 'i:5;' ) );
		$this->assertFalse( Serialized::looks_serialized( 'hello' ) );
	}
}
