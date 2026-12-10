<?php
/**
 * Plugin Name:       Enigmic Site Tools
 * Plugin URI:        https://github.com/TLaw763/enigmic-site-tools
 * Description:       WordPress maintenance toolkit: the Enigmic Monitor endpoint, and host-to-host migrations with staged swaps and rollback (switch Migration on under Enigmic Site Tools → Overview).
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      8.0
 * Author:            Enigmic
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Update URI:        https://github.com/TLaw763/enigmic-site-tools
 * Text Domain:       enigmic-site-tools
 *
 * This file must stay parseable on old PHP so the version guard below can show a notice
 * instead of a fatal error. Keep modern syntax in src/.
 */

defined( 'ABSPATH' ) || exit;

if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>Enigmic Site Tools requires PHP 8.0 or newer. This site runs PHP ' . esc_html( PHP_VERSION ) . '.</p></div>';
		}
	);
	return;
}

define( 'ENIGMIC_ST_VERSION', '1.0.0' );
// 'php74' in the PHP 7.4 build (bin/downgrade-php74.sh); picks which release zip updates come from.
define( 'ENIGMIC_ST_BUILD', 'main' );
define( 'ENIGMIC_ST_FILE', __FILE__ );
define( 'ENIGMIC_ST_DIR', __DIR__ );

require_once ENIGMIC_ST_DIR . '/src/autoload.php';

// Composer supplies the GitHub update checker. Missing vendor/ (e.g. a raw git checkout)
// disables updates only.
if ( is_file( ENIGMIC_ST_DIR . '/vendor/autoload.php' ) ) {
	require_once ENIGMIC_ST_DIR . '/vendor/autoload.php';
}

register_activation_hook( __FILE__, array( \Enigmic\SiteTools\Core\Plugin::class, 'activate' ) );

add_action( 'plugins_loaded', array( \Enigmic\SiteTools\Core\Plugin::class, 'boot' ) );
