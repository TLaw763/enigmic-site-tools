<?php

namespace Enigmic\SiteTools\Migration\Rollback;

use Enigmic\SiteTools\Migration\Db\TableNames;

/**
 * The emergency restore page (SPEC §11.4), and the undo logic it shares with Restorer.
 *
 * No WordPress and no other plugin classes except TableNames: EmergencyPage copies this file
 * and Db/TableNames.php into <ABSPATH>/enigmic-rollback-<random>.php, which has to work when
 * the migrated site is too broken for WordPress (and so the wizard) to load, or when a request
 * died between two file moves and plugins/ isn't there at all.
 *
 * The page only acts on a POST carrying the code. The link puts the code in the URL fragment,
 * which browsers never send, so it stays out of access logs and link scanners can't trigger it.
 */
final class Emergency {

	/** How long to wait for a running tick to release the job lock. */
	private const LOCK_WAIT = 30;

	/**
	 * Reverses journaled file moves, newest first. Moves never done, or already reversed, are
	 * skipped, so this resumes after a killed request.
	 *
	 * @param array<int, mixed> $journal list of [from, to]
	 */
	public static function reverse_moves( array $journal ): void {
		foreach ( array_reverse( $journal ) as $entry ) {
			[ $from, $to ] = array_map( 'strval', (array) $entry );
			if ( ! self::exists( $to ) || self::exists( $from ) ) {
				continue;
			}
			$dir = dirname( $from );
			if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755, true ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				throw new \RuntimeException( "Cannot create $dir." );
			}
			if ( ! @rename( $to, $from ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				throw new \RuntimeException( "Cannot move $to back to $from." );
			}
		}
	}

	/**
	 * Whether the database swap happened. A request killed right after the RENAME (before
	 * saving db_swapped) leaves only the planned renames; the snapshot tables existing proves it.
	 *
	 * @param array<string, mixed> $state  Job state.
	 * @param list<string>         $tables Every table in the database.
	 */
	public static function db_swapped( array $state, array $tables ): bool {
		if ( ! empty( $state['db_swapped'] ) ) {
			return true;
		}
		$snapshots = self::snapshot_tables( (string) ( $state['short'] ?? '' ), $tables );
		return [] !== array_intersect( array_map( 'strval', array_values( (array) ( $state['db_swap'] ?? [] ) ) ), $snapshots );
	}

	/**
	 * The one RENAME that undoes the swap: the site's current tables are set aside as
	 * rbn_<short>_*, and the snapshot tables get their live names back.
	 *
	 * @param array<string, mixed> $db_swap The swap's renames (live => snapshot, temp => live).
	 * @param list<string>         $tables  Every table in the database.
	 * @return array<string, string> from => to
	 */
	public static function undo_renames( string $prefix, string $short, array $db_swap, array $tables ): array {
		$names   = new TableNames( $short );
		$renames = [];
		foreach ( TableNames::belonging( $prefix, $tables ) as $suffix => $live ) {
			$renames[ $live ] = $names->undone( (string) $suffix );
		}
		$snapshots = self::snapshot_tables( $short, $tables );
		foreach ( $db_swap as $live => $snapshot ) {
			if ( in_array( $snapshot, $snapshots, true ) ) {
				$renames[ (string) $snapshot ] = (string) $live;
			}
		}
		return $renames;
	}

	/**
	 * DB_* constants defined with plain string literals in wp-config.php, read without running
	 * it. Commented-out defines are ignored; values that aren't literals (getenv(), ...) are
	 * left out, and EmergencyPage then stores the login in the page instead.
	 *
	 * @return array<string, string>
	 */
	public static function parse_wp_config( string $php ): array {
		$wanted = [ 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'DB_CHARSET' ];
		$tokens = [];
		foreach ( token_get_all( $php ) as $token ) {
			if ( ! is_array( $token ) || ! in_array( $token[0], [ T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ], true ) ) {
				$tokens[] = $token;
			}
		}

		$found = [];
		$t     = $tokens;
		$count = count( $t );
		for ( $i = 0; $i + 5 < $count; $i++ ) {
			if ( ! is_array( $t[ $i ] ) || T_STRING !== $t[ $i ][0] || 'define' !== strtolower( $t[ $i ][1] ) || '(' !== $t[ $i + 1 ]
				|| ! is_array( $t[ $i + 2 ] ) || T_CONSTANT_ENCAPSED_STRING !== $t[ $i + 2 ][0] || ',' !== $t[ $i + 3 ]
				|| ! is_array( $t[ $i + 4 ] ) || T_CONSTANT_ENCAPSED_STRING !== $t[ $i + 4 ][0] || ')' !== $t[ $i + 5 ] ) {
				continue;
			}
			$name = self::unquote( $t[ $i + 2 ][1] );
			if ( in_array( $name, $wanted, true ) && ! isset( $found[ $name ] ) ) {
				$found[ $name ] = self::unquote( $t[ $i + 4 ][1] );
			}
		}
		return $found;
	}

	/**
	 * DB_HOST as mysqli wants it: "host", "host:3307", "host:/path/mysql.sock", "[::1]:3307".
	 *
	 * @return array{host: string, port: int|null, socket: string|null}
	 */
	public static function parse_host( string $db_host ): array {
		$host   = $db_host;
		$port   = null;
		$socket = null;
		if ( preg_match( '/^\[(.+)\](?::(\d+))?$/', $db_host, $m ) ) {
			$host = $m[1];
			$port = isset( $m[2] ) ? (int) $m[2] : null;
		} elseif ( 1 === substr_count( $db_host, ':' ) ) {
			[ $host, $rest ] = explode( ':', $db_host, 2 );
			if ( ctype_digit( $rest ) ) {
				$port = (int) $rest;
			} elseif ( '' !== $rest ) {
				$socket = $rest;
			}
		}
		return [
			'host'   => '' === $host ? 'localhost' : $host,
			'port'   => $port,
			'socket' => $socket,
		];
	}

	/**
	 * Puts the site back as it was before the migration: the same as Undo in the wizard.
	 *
	 * @param array<string, mixed> $config Written into the page by EmergencyPage.
	 * @return string What happened, for the page.
	 */
	public static function restore( array $config ): string {
		$lock = fopen( (string) $config['lock'], 'c' );
		if ( false === $lock ) {
			throw new \RuntimeException( 'Cannot open the migration lock file.' );
		}
		$waited = 0;
		while ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			if ( ++$waited > self::LOCK_WAIT ) {
				throw new \RuntimeException( 'A migration step is still running on this server. Wait a minute and try again.' );
			}
			sleep( 1 );
		}

		try {
			$state = json_decode( (string) @file_get_contents( (string) $config['state'] ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_array( $state ) ) {
				throw new \RuntimeException( 'The migration\'s saved state is missing, so there is nothing to restore from.' );
			}
			if ( ! empty( $state['undone'] ) ) {
				return 'This site was already restored to how it was before the migration.';
			}

			$db     = self::connect( $config );
			$tables = self::tables( $db );
			$prefix = (string) ( (array) ( $state['dest'] ?? [] ) )['prefix'];
			$short  = (string) $state['short'];

			self::reverse_moves( (array) ( $state['journal'] ?? [] ) );
			$state['journal'] = [];
			self::save( (string) $config['state'], $state );

			if ( self::db_swapped( $state, $tables ) ) {
				$renames = self::undo_renames( $prefix, $short, (array) ( $state['db_swap'] ?? [] ), $tables );
				$parts   = [];
				foreach ( $renames as $from => $to ) {
					$parts[] = self::quote( (string) $from ) . ' TO ' . self::quote( $to );
				}
				if ( $parts && ! $db->query( 'RENAME TABLE ' . implode( ', ', $parts ) ) ) {
					throw new \RuntimeException( 'Swapping the database back failed: ' . $db->error );
				}
			}
			$db->close();

			$state['db_swapped']         = false;
			$state['undone']             = time();
			$state['emergency_restored'] = time();
			$state['status']             = 'rolled_back';
			self::save( (string) $config['state'], $state );
			self::log( (string) $config['log'], (string) ( $state['step'] ?? '' ), 'Emergency restore: this site is back to how it was before the migration. The migrated version is kept aside.' );

			self::after_restore( $config );
			return 'Done. This site is back to how it was before the migration. The migrated version is kept aside: open Enigmic Site Tools in wp-admin to delete it, or to start again.';
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock );
		}
	}

	/**
	 * Handles a request to the page.
	 *
	 * @param array<string, mixed> $config
	 */
	public static function page( array $config ): void {
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Content-Type: text/html; charset=utf-8' );

		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			self::render( $config, '', '' );
			return;
		}

		$code = trim( (string) ( $_POST['code'] ?? '' ) );
		if ( '' === $code || ! password_verify( $code, (string) $config['hash'] ) ) {
			sleep( 2 );
			http_response_code( 403 );
			self::render( $config, 'That code is not right. Use the full link from the migration screen, or paste the code after the # in it.', '' );
			return;
		}

		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Disabled on some hosts.
		ignore_user_abort( true );
		try {
			$done = self::restore( $config );
		} catch ( \Throwable $e ) {
			http_response_code( 500 );
			self::render( $config, 'The restore stopped: ' . $e->getMessage() . ' Nothing is deleted; you can try again.', '' );
			return;
		}
		self::render( $config, '', $done );
		@unlink( (string) $config['self'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * @param array<string, mixed> $config
	 */
	private static function connect( array $config ): \mysqli {
		$creds = (array) ( $config['db'] ?? [] );
		if ( ! $creds ) {
			$creds = self::parse_wp_config( (string) @file_get_contents( (string) $config['wp_config'] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		foreach ( [ 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ] as $name ) {
			if ( ! isset( $creds[ $name ] ) ) {
				throw new \RuntimeException( "Cannot read $name from wp-config.php." );
			}
		}

		mysqli_report( MYSQLI_REPORT_OFF );
		$host = self::parse_host( (string) $creds['DB_HOST'] );
		$db   = mysqli_init();
		if ( false === $db || ! @$db->real_connect( $host['host'], (string) $creds['DB_USER'], (string) $creds['DB_PASSWORD'], (string) $creds['DB_NAME'], $host['port'], $host['socket'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			throw new \RuntimeException( 'Cannot connect to the database: ' . mysqli_connect_error() );
		}
		$db->set_charset( (string) ( $creds['DB_CHARSET'] ?? '' ) ?: 'utf8mb4' );
		return $db;
	}

	/**
	 * @return list<string>
	 */
	private static function tables( \mysqli $db ): array {
		$result = $db->query( 'SHOW TABLES' );
		if ( ! $result instanceof \mysqli_result ) {
			throw new \RuntimeException( 'Cannot list database tables: ' . $db->error );
		}
		$tables = [];
		while ( $row = $result->fetch_row() ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$tables[] = (string) $row[0];
		}
		return $tables;
	}

	/**
	 * @param list<string> $tables
	 * @return list<string>
	 */
	private static function snapshot_tables( string $short, array $tables ): array {
		$head = 'rb_' . $short . '_';
		return array_values( array_filter( $tables, static fn( string $t ): bool => 0 === strncmp( $t, $head, strlen( $head ) ) ) );
	}

	/**
	 * Maintenance off, caches cleared on the next request, PHP's opcode cache reset.
	 *
	 * @param array<string, mixed> $config
	 */
	private static function after_restore( array $config ): void {
		if ( is_file( (string) $config['maintenance'] ) ) {
			@unlink( (string) $config['maintenance'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		// This page can't reach the object cache or page-cache plugins; the restored site's first request clears them.
		$flush = <<<'PHP'
<?php
// Enigmic Site Tools: clears caches once after an emergency restore, then deletes itself.
@unlink( __FILE__ );
wp_cache_flush();
add_action(
	'wp_loaded',
	static function () {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		foreach ( [ 'sg_cachepress_purge_cache', 'rocket_clean_domain', 'w3tc_flush_all' ] as $purge ) {
			if ( function_exists( $purge ) ) {
				$purge();
			}
		}
		do_action( 'litespeed_purge_all' );
	}
);

PHP;
		if ( is_dir( (string) $config['mu_dir'] ) ) {
			@file_put_contents( $config['mu_dir'] . '/enigmic-flush.php', $flush ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}

	/**
	 * @param array<string, mixed> $state
	 */
	private static function save( string $file, array $state ): void {
		$state['updated'] = time();
		$tmp              = $file . '.tmp-' . bin2hex( random_bytes( 4 ) );
		$json             = json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		if ( false === $json || false === file_put_contents( $tmp, $json ) || ! rename( $tmp, $file ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			throw new \RuntimeException( "Cannot save $file." );
		}
	}

	private static function log( string $file, string $step, string $message ): void {
		$line = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
			[
				't'     => time(),
				'step'  => $step,
				'level' => 'info',
				'msg'   => $message,
			],
			JSON_UNESCAPED_SLASHES
		);
		@file_put_contents( $file, $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	private static function unquote( string $literal ): string {
		$body = substr( $literal, 1, -1 );
		return "'" === $literal[0] ? strtr(
			$body,
			[
				'\\\\' => '\\',
				"\\'"  => "'",
			]
		) : stripcslashes( $body );
	}

	private static function quote( string $identifier ): string {
		return '`' . str_replace( '`', '``', $identifier ) . '`';
	}

	private static function exists( string $path ): bool {
		return file_exists( $path ) || is_link( $path );
	}

	/**
	 * @param array<string, mixed> $config
	 */
	private static function render( array $config, string $error, string $done ): void {
		$h    = static fn( string $s ): string => htmlspecialchars( $s, ENT_QUOTES, 'UTF-8' );
		$site = $h( (string) $config['site'] );
		$when = $h( gmdate( 'Y-m-d H:i', (int) $config['created'] ) . ' UTC' );

		echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<meta name="robots" content="noindex,nofollow"><title>Emergency restore</title>'
			. '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:36em;margin:10vh auto;padding:0 16px;color:#1d2327;background:#fff}'
			. 'h1{font-size:1.5em}.err{color:#b32d2e}.ok{color:#00703c}input{font:inherit;width:100%;box-sizing:border-box;padding:.4em;margin:.3em 0 1em}'
			. 'button{font:inherit;padding:.5em 1.2em;background:#b32d2e;color:#fff;border:0;border-radius:3px;cursor:pointer}'
			. '@media (prefers-color-scheme:dark){body{background:#1d2327;color:#f0f0f1}.err{color:#f86368}.ok{color:#68de7c}}</style>'
			. '<h1>Emergency restore</h1>';

		if ( '' !== $done ) {
			echo '<p class="ok">' . $h( $done ) . '</p><p><a href="' . $site . '">Open the site</a></p>';
			return;
		}

		echo '<p>This puts <strong>' . $site . '</strong> back the way it was before the migration that went live around ' . $when . ', without needing WordPress to load. '
			. 'Use it only when the site is too broken for wp-admin; otherwise use Undo on the Enigmic Site Tools screen.</p>'
			. '<p>Anything changed on the site since the migration (posts, orders, form entries) is set aside with the migrated version, not deleted.</p>';
		if ( '' !== $error ) {
			echo '<p class="err">' . $h( $error ) . '</p>';
		}
		echo '<form method="post" onsubmit="this.querySelector(\'button\').disabled=true">'
			. '<label for="code">Restore code</label><input id="code" name="code" autocomplete="off" required>'
			. '<button type="submit">Restore the previous site</button></form>'
			. '<script>(function(){var c=location.hash.slice(1);if(c){document.getElementById("code").value=c;history.replaceState(null,"",location.pathname);}})();</script>';
	}
}
