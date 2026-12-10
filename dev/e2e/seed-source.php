<?php
/**
 * Seeds the source (WP Engine stand-in) with data that exercises the migration.
 * Run with: wp eval-file /e2e/seed-source.php <upload_mb>
 */
global $wpdb;
$mb   = (int) ( $args[0] ?? 40 );
$home = home_url();

update_option( 'blogname', 'Source build' );
update_option( 'blog_public', 0 );
update_option( 'e2e_serialized', [ 'logo' => "$home/wp-content/uploads/logo.png", 'nested' => [ 'url' => "$home/about" ], 'n' => 3 ] );
update_option( 'e2e_path', ABSPATH . 'wp-content/uploads/x.log' );
update_option( 'wpe_secret_thing', 'must not migrate' );
set_transient( 'e2e_transient', 'must not migrate', 3600 );

$dev = wp_insert_user( [ 'user_login' => 'agencydev', 'user_pass' => 'devpass', 'user_email' => 'dev@agency.test', 'role' => 'administrator' ] );
$page = wp_insert_post(
	[
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'New design',
		'post_author'  => $dev,
		'post_content' => "<a href=\"$home/contact\">Contact</a> <img src=\"$home/wp-content/uploads/2025/01/hero.jpg\">",
	]
);
update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( [ [ 'settings' => [ 'image' => [ 'url' => "$home/wp-content/uploads/2025/01/hero.jpg" ] ] ] ] ) ) );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $page );

// Custom tables: one with a primary key, one without.
$wpdb->query( "CREATE TABLE {$wpdb->prefix}e2e_data (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, label VARCHAR(100), url TEXT, blob_col BLOB)" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}e2e_nopk (k VARCHAR(50), v TEXT)" );
for ( $i = 1; $i <= 3000; $i++ ) {
	$wpdb->insert( "{$wpdb->prefix}e2e_data", [ 'label' => "row $i — ünïcødé", 'url' => "$home/item/$i", 'blob_col' => random_bytes( 32 ) ] );
}
for ( $i = 1; $i <= 50; $i++ ) {
	$wpdb->insert( "{$wpdb->prefix}e2e_nopk", [ 'k' => "k$i", 'v' => "$home/v/$i" ] );
}

// Files: many small, one large, odd names, things that must be excluded.
$uploads = WP_CONTENT_DIR . '/uploads';
wp_mkdir_p( "$uploads/2025/01" );
$small = max( 1, (int) ( $mb * 0.5 * 1024 * 1024 / 100000 ) );
for ( $i = 0; $i < $small; $i++ ) {
	file_put_contents( "$uploads/2025/01/img-$i.jpg", random_bytes( random_int( 20000, 180000 ) ) );
}
file_put_contents( "$uploads/2025/01/hero.jpg", random_bytes( 500000 ) );
file_put_contents( "$uploads/2025/01/ünï cødé file.txt", 'odd name' );
file_put_contents( "$uploads/2025/01/empty.txt", '' );
$big = fopen( "$uploads/2025/01/big-video.mp4", 'wb' );
for ( $i = 0; $i < (int) ( $mb / 2 ); $i++ ) {
	fwrite( $big, random_bytes( 1024 * 1024 ) );
}
fclose( $big );

wp_mkdir_p( WP_CONTENT_DIR . '/cache/page' );
file_put_contents( WP_CONTENT_DIR . '/cache/page/index.html', 'cache: must not migrate' );
file_put_contents( WP_CONTENT_DIR . '/debug.log', 'log: must not migrate' );
wp_mkdir_p( WP_CONTENT_DIR . '/mu-plugins/wpengine-common' );
file_put_contents( WP_CONTENT_DIR . '/mu-plugins/wpengine-common/plugin.php', "<?php // WPE: must not migrate\n" );
file_put_contents( WP_CONTENT_DIR . '/mu-plugins/agency-tweaks.php', "<?php // agency mu-plugin: must migrate\n" );

wp_mkdir_p( WP_PLUGIN_DIR . '/source-plugin' );
file_put_contents( WP_PLUGIN_DIR . '/source-plugin/source-plugin.php', "<?php\n/**\n * Plugin Name: Source Plugin\n */\n" );
activate_plugin( 'source-plugin/source-plugin.php' );

WP_CLI::success( "Seeded source: $small small files + {$mb}/2 MB file." );
