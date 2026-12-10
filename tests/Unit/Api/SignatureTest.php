<?php

namespace Enigmic\SiteTools\Tests\Unit\Api;

use Enigmic\SiteTools\Migration\Api\ConnectionKey;
use Enigmic\SiteTools\Migration\Api\Signature;
use PHPUnit\Framework\TestCase;

final class SignatureTest extends TestCase {

	private const SECRET = 'a-very-long-shared-secret-of-at-least-32-bytes';

	public function test_valid_signature_verifies(): void {
		$nonce = Signature::nonce();
		$sig   = Signature::sign(
			self::SECRET,
			'GET',
			'/enigmic/v1/db/rows',
			[
				'table' => 'wp_posts',
				'after' => '[10]',
			],
			1000,
			$nonce
		);

		$this->assertTrue(
			Signature::verify(
				self::SECRET,
				$sig,
				'get',
				'enigmic/v1/db/rows',
				[
					'after' => '[10]',
					'table' => 'wp_posts',
				],
				1000,
				$nonce,
				1100
			)
		);
	}

	public function test_rest_route_param_is_ignored_so_both_url_styles_verify(): void {
		$nonce = Signature::nonce();
		$sig   = Signature::sign( self::SECRET, 'GET', '/enigmic/v1/handshake', [], 1000, $nonce );

		$this->assertTrue( Signature::verify( self::SECRET, $sig, 'GET', '/enigmic/v1/handshake', [ 'rest_route' => '/enigmic/v1/handshake' ], 1000, $nonce, 1000 ) );
	}

	public function test_tampering_and_expiry_fail(): void {
		$nonce = Signature::nonce();
		$sig   = Signature::sign( self::SECRET, 'GET', '/enigmic/v1/db/rows', [ 'table' => 'wp_posts' ], 1000, $nonce );

		$this->assertFalse( Signature::verify( self::SECRET, $sig, 'GET', '/enigmic/v1/db/rows', [ 'table' => 'wp_users' ], 1000, $nonce, 1000 ), 'changed query' );
		$this->assertFalse( Signature::verify( self::SECRET, $sig, 'GET', '/enigmic/v1/db/schema', [ 'table' => 'wp_posts' ], 1000, $nonce, 1000 ), 'changed route' );
		$this->assertFalse( Signature::verify( 'another-secret-another-secret-another', $sig, 'GET', '/enigmic/v1/db/rows', [ 'table' => 'wp_posts' ], 1000, $nonce, 1000 ), 'wrong secret' );
		$this->assertFalse( Signature::verify( self::SECRET, $sig, 'GET', '/enigmic/v1/db/rows', [ 'table' => 'wp_posts' ], 1000, $nonce, 1000 + Signature::MAX_SKEW + 1 ), 'too old' );
		$this->assertFalse( Signature::verify( self::SECRET, $sig, 'GET', '/enigmic/v1/db/rows', [ 'table' => 'wp_posts' ], 1000, 'not-a-nonce', 1000 ), 'bad nonce' );
	}

	public function test_connection_key_round_trip(): void {
		$key     = new ConnectionKey( 'https://acme.wpengine.com', 'k1234567890', str_repeat( 's', 43 ), 2000000000 );
		$decoded = ConnectionKey::decode( "  \n" . chunk_split( $key->encode(), 40, "\n" ) );

		$this->assertEquals( $key, $decoded );
		$this->assertFalse( $decoded->expired( 1999999999 ) );
		$this->assertTrue( $decoded->expired( 2000000000 ) );
	}

	/**
	 * @dataProvider bad_keys
	 */
	public function test_connection_key_rejects_garbage( string $encoded ): void {
		$this->expectException( \InvalidArgumentException::class );
		ConnectionKey::decode( $encoded );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function bad_keys(): array {
		$encode = static fn( array $data ): string => 'enigmic1.' . rtrim( strtr( base64_encode( (string) json_encode( $data ) ), '+/', '-_' ), '=' );
		return [
			'not a key'    => [ 'hello' ],
			'bad base64'   => [ 'enigmic1.!!!' ],
			'missing keys' => [ $encode( [ 'u' => 'https://a.com' ] ) ],
			'bad url'      => [
				$encode(
					[
						'u' => 'javascript:alert(1)',
						'k' => 'k1234567890',
						's' => str_repeat( 's', 43 ),
						'e' => 1,
					]
				),
			],
			'short secret' => [
				$encode(
					[
						'u' => 'https://a.com',
						'k' => 'k1234567890',
						's' => 'x',
						'e' => 1,
					]
				),
			],
		];
	}
}
