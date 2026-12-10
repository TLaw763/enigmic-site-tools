<?php
/**
 * Checks the destination after a migration. Prints one line per check; exits 1 on any failure.
 *   wp eval-file assert-migrated.php [<plugin file the dest runs>]   (default: Site Tools)
 */
global $wpdb;
$fail  = 0;
$check = static function ( string $name, bool $ok, string $detail = '' ) use ( &$fail ): void {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $detail ? " ($detail)" : '' ) . "\n";
	$fail += $ok ? 0 : 1;
};
$old  = 'localhost:8081';
$home = home_url();

$check( 'blogname from source', 'Source build' === get_option( 'blogname' ) );
$check( 'home is destination', 'http://localhost:8082' === $home, $home );
$check( 'blog_public kept from destination', '1' === (string) get_option( 'blog_public' ) );
$check( 'client account kept, password works', ( $u = get_user_by( 'login', 'client' ) ) && wp_check_password( 'clientpass', $u->user_pass, $u->ID ) );
$check( 'agency account not carried', false === get_user_by( 'login', 'agencydev' ) );
$check( 'client can log in as admin', ( $u = get_user_by( 'login', 'client' ) ) && user_can( $u, 'manage_options' ) );

$page = get_post( (int) get_option( 'page_on_front' ) );
$check( 'front page from source', $page && 'New design' === $page->post_title );
$check( 'post content URLs rewritten', $page && str_contains( $page->post_content, 'http://localhost:8082/contact' ) && ! str_contains( $page->post_content, $old ) );
$check( 'page author is an existing user (may be the wrong one until source and destination user IDs are remapped)', $page && get_userdata( (int) $page->post_author ) !== false );
$el = (string) get_post_meta( $page ? $page->ID : 0, '_elementor_data', true );
$check( 'elementor JSON URLs rewritten', str_contains( $el, 'http:\/\/localhost:8082\/wp-content' ) && ! str_contains( $el, $old ), $el );
$ser = get_option( 'e2e_serialized' );
$check( 'serialized option intact and rewritten', is_array( $ser ) && 'http://localhost:8082/about' === $ser['nested']['url'] && 3 === $ser['n'] );
$check( 'path rewritten', str_starts_with( (string) get_option( 'e2e_path' ), ABSPATH ) );
$check( 'wpe_* option skipped', false === get_option( 'wpe_secret_thing' ) );
$check( 'transient skipped', false === get_transient( 'e2e_transient' ) );
$check( 'old client post gone', null === get_page_by_title( 'Old client post', OBJECT, 'post' ) );

$check( 'custom table rows', 3000 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}e2e_data" ) );
$check( 'custom table URLs rewritten', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}e2e_data WHERE url LIKE '%$old%'" ) );
$check( 'binary column intact', 32 === (int) $wpdb->get_var( "SELECT LENGTH(blob_col) FROM {$wpdb->prefix}e2e_data WHERE id = 7" ) );
$check( 'unicode intact', 'row 5 — ünïcødé' === $wpdb->get_var( "SELECT label FROM {$wpdb->prefix}e2e_data WHERE id = 5" ) );
$check( 'no-PK table rows', 50 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}e2e_nopk" ) );
$check( 'dest-only table moved to snapshot', ! $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}client_only'" ) && $wpdb->get_var( "SHOW TABLES LIKE 'rb\\_%\\_client\\_only'" ) );
$check( 'no temp tables left', ! $wpdb->get_var( "SHOW TABLES LIKE 'emt\\_%'" ) );

$active = (array) get_option( 'active_plugins' );
$check( 'source plugin active', in_array( 'source-plugin/source-plugin.php', $active, true ) && is_file( WP_PLUGIN_DIR . '/source-plugin/source-plugin.php' ) );
$check( 'client plugin gone', ! is_dir( WP_PLUGIN_DIR . '/client-plugin' ) );
$own = (string) ( $args[0] ?? 'enigmic-site-tools/enigmic-site-tools.php' );
$check( "enigmic active ($own)", in_array( $own, $active, true ) && is_file( WP_PLUGIN_DIR . "/$own" ) );
$check( 'agency mu-plugin migrated', is_file( WPMU_PLUGIN_DIR . '/agency-tweaks.php' ) );
$check( 'host mu-plugin kept', is_file( WPMU_PLUGIN_DIR . '/host-system.php' ) );
$check( 'wpe mu-plugin excluded', ! is_dir( WPMU_PLUGIN_DIR . '/wpengine-common' ) );
$check( 'maintenance mode off', ! is_file( WPMU_PLUGIN_DIR . '/enigmic-maintenance.php' ) );
$check( 'cache dir excluded', ! is_file( WP_CONTENT_DIR . '/cache/page/index.html' ) );
$check( 'debug.log excluded', ! is_file( WP_CONTENT_DIR . '/debug.log' ) || ! str_contains( (string) file_get_contents( WP_CONTENT_DIR . '/debug.log' ), 'must not migrate' ) );
$check( 'old upload replaced', ! is_file( WP_CONTENT_DIR . '/uploads/2019/05/old.jpg' ) );
$snap = glob( WP_CONTENT_DIR . '/enigmic-data-*/snapshots/*/files/uploads/2019/05/old.jpg' );
$check( 'old upload in snapshot', (bool) $snap );

exit( $fail ? 1 : 0 );
