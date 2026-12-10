<?php
/**
 * Integration suite bootstrap: a throwaway WordPress in dev/wp-tests against a MySQL database
 * that is reset on every run. MySQL (not SQLite) because the migration engine depends on
 * MySQL behaviour such as RENAME TABLE and AUTO_INCREMENT.
 *
 * Env: ENIGMIC_TEST_DB_HOST (127.0.0.1:33060), _USER (root), _PASSWORD (root), _NAME (enigmic_tests),
 *      ENIGMIC_TEST_WP_DIR (dev/wp-tests), ENIGMIC_WP_CLI (dev/bin/wp-cli.phar).
 * Local: dev/setup.sh starts the MySQL container. CI: a MySQL service.
 */

$enigmic_root = dirname( __DIR__ ); // Not $plugin: wp-settings.php reuses and unsets that name.
$wp_dir       = getenv( 'ENIGMIC_TEST_WP_DIR' ) ?: $enigmic_root . '/dev/wp-tests';
$wp_cli       = getenv( 'ENIGMIC_WP_CLI' ) ?: $enigmic_root . '/dev/bin/wp-cli.phar';
$db           = [
	'host'     => getenv( 'ENIGMIC_TEST_DB_HOST' ) ?: '127.0.0.1:33060',
	'user'     => getenv( 'ENIGMIC_TEST_DB_USER' ) ?: 'root',
	'password' => getenv( 'ENIGMIC_TEST_DB_PASSWORD' ) !== false ? getenv( 'ENIGMIC_TEST_DB_PASSWORD' ) : 'root',
	'name'     => getenv( 'ENIGMIC_TEST_DB_NAME' ) ?: 'enigmic_tests',
];

if ( ! is_file( $wp_cli ) ) {
	fwrite( STDERR, "WP-CLI not found at $wp_cli. Run dev/setup.sh first.\n" );
	exit( 1 );
}

$wp = static function ( string $args ) use ( $wp_cli, $wp_dir ): void {
	exec( sprintf( 'php -d memory_limit=512M %s --path=%s %s 2>&1', escapeshellarg( $wp_cli ), escapeshellarg( $wp_dir ), $args ), $out, $code );
	if ( 0 !== $code ) {
		fwrite( STDERR, "wp $args failed:\n" . implode( "\n", $out ) . "\n" );
		exit( 1 );
	}
};

if ( ! is_file( $wp_dir . '/wp-load.php' ) ) {
	@mkdir( $wp_dir, 0777, true );
	$wp( '--quiet core download --skip-content' );
}

// Rewritten every run so env changes apply.
@unlink( $wp_dir . '/wp-config.php' );
$wp(
	sprintf(
		'--quiet config create --skip-check --dbhost=%s --dbuser=%s --dbpass=%s --dbname=%s',
		escapeshellarg( $db['host'] ),
		escapeshellarg( $db['user'] ),
		escapeshellarg( $db['password'] ),
		escapeshellarg( $db['name'] )
	)
);

// Link this checkout's plugin/ in as the plugin. Its vendor/ isn't needed: PHPUnit has already
// loaded the root Composer autoloader, which provides the update checker.
$plugins_dir = $wp_dir . '/wp-content/plugins';
$plugin_link = $plugins_dir . '/enigmic-site-tools';
@mkdir( $plugins_dir, 0777, true );
if ( is_link( $plugin_link ) && readlink( $plugin_link ) !== $enigmic_root . '/plugin' ) {
	unlink( $plugin_link );
}
if ( ! file_exists( $plugin_link ) ) {
	symlink( $enigmic_root . '/plugin', $plugin_link );
}
// Any other link to plugin/ (e.g. the pre-rename "enigmic-migration") confuses plugin_basename(),
// and tests that write plugins into that folder would write into this checkout.
foreach ( scandir( $plugins_dir ) ?: [] as $entry ) {
	$path = "$plugins_dir/$entry";
	if ( 'enigmic-site-tools' !== $entry && is_link( $path ) && readlink( $path ) === $enigmic_root . '/plugin' ) {
		unlink( $path );
	}
}

// Reset through mysqli rather than `wp db reset`, which needs the mysql CLI client.
[ $db_host, $db_port ] = array_pad( explode( ':', $db['host'], 2 ), 2, '3306' );
$mysqli                = new mysqli( $db_host, $db['user'], $db['password'], '', (int) $db_port );
$db_name               = str_replace( '`', '', $db['name'] );
$mysqli->query( "DROP DATABASE IF EXISTS `$db_name`" );
$mysqli->query( "CREATE DATABASE `$db_name`" );
$mysqli->close();

$wp( '--quiet core install --url=http://localhost:8890 --title=enigmic-tests --admin_user=admin --admin_password=admin --admin_email=tests@example.com --skip-email' );
$wp( '--quiet plugin activate enigmic-site-tools' );

// Lets the updater register; no request is made at registration time.
define( 'ENIGMIC_GITHUB_TOKEN', 'integration-test-token' );
define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST']   = 'localhost:8890';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';

require $wp_dir . '/wp-load.php';
