<?php
global $wpdb;
$fail  = 0;
$check = static function ( string $name, bool $ok ) use ( &$fail ): void {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . "$name\n";
	$fail += $ok ? 0 : 1;
};
$check( 'blogname restored', 'Client live' === get_option( 'blogname' ) );
$check( 'old client post back', null !== get_page_by_title( 'Old client post', OBJECT, 'post' ) );
$check( 'client plugin back', is_file( WP_PLUGIN_DIR . '/client-plugin/client-plugin.php' ) && in_array( 'client-plugin/client-plugin.php', (array) get_option( 'active_plugins' ), true ) );
$check( 'source plugin gone', ! is_dir( WP_PLUGIN_DIR . '/source-plugin' ) );
$check( 'old upload back', is_file( WP_CONTENT_DIR . '/uploads/2019/05/old.jpg' ) );
$check( 'client-only table back', (bool) $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}client_only'" ) );
$check( 'migrated copy kept aside', (bool) $wpdb->get_var( "SHOW TABLES LIKE 'rbn\\_%\\_options'" ) );
$check( 'maintenance mode off', ! is_file( WPMU_PLUGIN_DIR . '/enigmic-maintenance.php' ) );
exit( $fail ? 1 : 0 );
