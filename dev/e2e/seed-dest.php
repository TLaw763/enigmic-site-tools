<?php
/**
 * Seeds the destination (client live site) with its own content and accounts.
 */
global $wpdb;
update_option( 'blogname', 'Client live' );
update_option( 'blog_public', 1 );
$client = wp_insert_user( [ 'user_login' => 'client', 'user_pass' => 'clientpass', 'user_email' => 'owner@client.test', 'role' => 'administrator' ] );
wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Old client post', 'post_author' => $client ] );
wp_mkdir_p( WP_CONTENT_DIR . '/uploads/2019/05' );
file_put_contents( WP_CONTENT_DIR . '/uploads/2019/05/old.jpg', random_bytes( 1000 ) );
file_put_contents( WP_CONTENT_DIR . '/mu-plugins/host-system.php', "<?php // host mu-plugin: must stay\n" );
wp_mkdir_p( WP_PLUGIN_DIR . '/client-plugin' );
file_put_contents( WP_PLUGIN_DIR . '/client-plugin/client-plugin.php', "<?php\n/**\n * Plugin Name: Client Plugin\n */\n" );
activate_plugin( 'client-plugin/client-plugin.php' );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}client_only (id INT PRIMARY KEY)" );
WP_CLI::success( 'Seeded dest.' );
