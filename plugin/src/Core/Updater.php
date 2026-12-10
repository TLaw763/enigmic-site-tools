<?php

namespace Enigmic\SiteTools\Core;

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

/**
 * Updates from GitHub Releases of the public enigmic-site-tools repo. Only the CI-built zip
 * asset is used: GitHub's source zipball has no vendor/ and the wrong folder name.
 */
final class Updater {

	public const REPO_URL          = 'https://github.com/TLaw763/enigmic-site-tools/';
	public const ASSET_REGEX       = '/^enigmic-site-tools\.zip$/';
	public const ASSET_REGEX_PHP74 = '/^enigmic-site-tools-php74\.zip$/';

	/** @var object|null YahnisElsts plugin UpdateChecker (versioned class name). */
	private static ?object $checker = null;

	public static function register(): void {
		if ( null !== self::$checker || ! class_exists( PucFactory::class ) ) {
			return;
		}

		$checker = PucFactory::buildUpdateChecker( self::REPO_URL, ENIGMIC_ST_FILE, Plugin::SLUG );
		$api     = $checker->getVcsApi();
		// Installing GitHub's source zipball would break the plugin (no vendor/), so without
		// release-asset support there are no updates at all.
		if ( ! method_exists( $api, 'enableReleaseAssets' ) ) {
			return;
		}

		// Optional with a public repo: raises GitHub's rate limit, or reaches a private fork.
		$token = self::token();
		if ( '' !== $token ) {
			$checker->setAuthentication( $token );
		}
		// Constant lives on the versioned Api class, so read it from the instance.
		// A PHP 7.4 install must never update to the PHP 8 zip (or the reverse).
		$api->enableReleaseAssets( self::asset_regex( ENIGMIC_ST_BUILD ), $api::REQUIRE_RELEASE_ASSETS );

		self::$checker = $checker;
	}

	public static function asset_regex( string $build ): string {
		return 'php74' === $build ? self::ASSET_REGEX_PHP74 : self::ASSET_REGEX;
	}

	public static function checker(): ?object {
		return self::$checker;
	}

	public static function available(): bool {
		return class_exists( PucFactory::class );
	}

	/**
	 * Optional fine-grained, read-only token, defined in wp-config.php.
	 */
	public static function token(): string {
		$token = defined( 'ENIGMIC_GITHUB_TOKEN' ) ? (string) constant( 'ENIGMIC_GITHUB_TOKEN' ) : '';
		return trim( (string) apply_filters( 'enigmic_github_token', $token ) );
	}
}
