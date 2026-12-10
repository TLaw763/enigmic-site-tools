<?php

namespace Enigmic\SiteTools\Migration\Rollback;

use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Maintenance;
use Enigmic\SiteTools\Migration\Support\DataDir;

/**
 * Writes and removes <ABSPATH>/enigmic-rollback-<random>.php, the standalone page that undoes a
 * migration when the migrated site is too broken for wp-admin (see Emergency).
 *
 * The link is created when the job is ready to go live, so the operator can save it first, and
 * the file is written at maintenance_on: before anything on the live site changes, and before
 * the first request that runs the migrated site's code. It is removed with the snapshot it
 * restores (undo, discard) or when the job is cancelled.
 *
 * The code is kept in the job state so the wizard can show the link again; the page itself
 * only holds its password_hash().
 */
final class EmergencyPage {

	public static function prepare( Job $job ): void {
		if ( is_array( $job->get( 'emergency' ) ) ) {
			return;
		}
		$job->set(
			'emergency',
			[
				'file'  => 'enigmic-rollback-' . bin2hex( random_bytes( 8 ) ) . '.php',
				'token' => bin2hex( random_bytes( 16 ) ),
			]
		);
		$job->save();
	}

	/**
	 * The link to show the operator, or null when there is none.
	 */
	public static function url( Job $job ): ?string {
		$page = $job->get( 'emergency' );
		if ( ! is_array( $page ) || ! empty( $page['error'] ) ) {
			return null;
		}
		return site_url( '/' . $page['file'] ) . '#' . $page['token'];
	}

	/**
	 * @return bool False if the page couldn't be written (logged; the migration carries on).
	 */
	public static function write( Job $job ): bool {
		self::prepare( $job );
		$page = (array) $job->get( 'emergency' );
		$file = ABSPATH . $page['file'];

		try {
			DataDir::write_atomic( $file, self::code( $job, (string) $page['token'], $file ) );
		} catch ( \Throwable $e ) {
			$page['error'] = $e->getMessage();
			$job->set( 'emergency', $page );
			$job->log( 'Could not create the emergency restore page (' . $e->getMessage() . '). If the new site breaks wp-admin, restore with `wp enigmic undo`.', 'warn' );
			$job->save();
			return false;
		}
		$job->log( 'Emergency restore page created: it can put this site back even if the new one breaks wp-admin.' );
		return true;
	}

	public static function remove( Job $job ): void {
		$page = $job->get( 'emergency' );
		if ( ! is_array( $page ) ) {
			return;
		}
		$file = ABSPATH . $page['file'];
		if ( is_file( $file ) ) {
			unlink( $file );
		}
		$job->set( 'emergency', null );
		$job->save();
	}

	/**
	 * Where WordPress reads wp-config.php from: ABSPATH, or the folder above when that one isn't
	 * itself a WordPress install (same rule as wp-load.php).
	 */
	public static function wp_config_path(): ?string {
		if ( is_file( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}
		$up = dirname( ABSPATH );
		return is_file( "$up/wp-config.php" ) && ! is_file( "$up/wp-settings.php" ) ? "$up/wp-config.php" : null;
	}

	private static function code( Job $job, string $token, string $file ): string {
		$wp_config = (string) self::wp_config_path();
		$config    = [
			'site'        => home_url( '/' ),
			'job'         => $job->id,
			'created'     => time(),
			'hash'        => password_hash( $token, PASSWORD_DEFAULT ),
			'state'       => $job->dir() . '/state.json',
			'log'         => $job->dir() . '/job.log',
			'lock'        => $job->dir() . '/lock',
			'wp_config'   => $wp_config,
			'db'          => self::stored_login( $job, $wp_config ),
			'maintenance' => Maintenance::file(),
			'mu_dir'      => WPMU_PLUGIN_DIR,
			'self'        => $file,
		];

		$classes = '';
		foreach ( [ dirname( __DIR__ ) . '/Db/TableNames.php', __DIR__ . '/Emergency.php' ] as $source ) {
			$classes .= self::braced( (string) file_get_contents( $source ) );
		}

		return "<?php\n/**\n * Enigmic Site Tools emergency restore for " . home_url( '/' ) . " (migration {$job->id}).\n"
			. " * Puts the site back as it was before the migration without loading WordPress. Needs the code from\n"
			. " * the migration screen. Delete this file to disable it; deleting the snapshot removes it too.\n */\n\n"
			. $classes
			. "namespace {\n\t\\Enigmic\\SiteTools\\Migration\\Rollback\\Emergency::page( " . var_export( $config, true ) . " );\n}\n"; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
	}

	/**
	 * Class file source as a braced namespace block, so several can share one file.
	 */
	private static function braced( string $source ): string {
		$source = (string) preg_replace( '/^<\?php\s*/', '', $source );
		$source = (string) preg_replace( '/^namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', 'namespace $1 {', $source, 1, $count );
		if ( 1 !== $count ) {
			throw new \RuntimeException( 'Unexpected class file layout for the emergency restore page.' );
		}
		return rtrim( $source ) . "\n}\n\n";
	}

	/**
	 * The page reads the database login from wp-config.php when it can. When this site's
	 * wp-config.php doesn't define it as plain strings (getenv(), includes, ...), the page has
	 * to carry it, like wp-config.php does.
	 *
	 * @return array<string, string>
	 */
	private static function stored_login( Job $job, string $wp_config ): array {
		$live   = [
			'DB_NAME'     => DB_NAME,
			'DB_USER'     => DB_USER,
			'DB_PASSWORD' => DB_PASSWORD,
			'DB_HOST'     => DB_HOST,
			'DB_CHARSET'  => defined( 'DB_CHARSET' ) ? DB_CHARSET : '',
		];
		$parsed = '' === $wp_config ? [] : Emergency::parse_wp_config( (string) file_get_contents( $wp_config ) );
		foreach ( [ 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ] as $name ) {
			if ( ( $parsed[ $name ] ?? null ) !== $live[ $name ] ) {
				$job->log( 'wp-config.php could not be read without running it, so the emergency restore page stores the database login.', 'warn' );
				return $live;
			}
		}
		return [];
	}
}
