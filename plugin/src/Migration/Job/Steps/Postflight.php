<?php

namespace Enigmic\SiteTools\Migration\Job\Steps;

use Enigmic\SiteTools\Migration\Job\Deadline;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Migration\Job\Step;
use Enigmic\SiteTools\Core\Plugin;

/**
 * Runs in the first request after the swap, so the migrated site's code and data are loaded.
 */
final class Postflight implements Step {

	public function run( Job $job, Deadline $deadline ): bool {
		global $wpdb, $wp_db_version, $wp_version;

		$dest   = (array) $job->get( 'dest' );
		$report = (array) $job->get( 'report', [] );

		// This request loaded the swapped-in core: it must be the source's version. Throwing
		// here rolls the whole migration back (Runner::fail), core included.
		$core = ( (array) $job->get( 'plan', [] ) )['core'] ?? false;
		if ( is_array( $core ) ) {
			if ( $wp_version !== $core['to'] ) {
				throw new \RuntimeException( "WordPress core was replaced but this site reports version $wp_version instead of {$core['to']}." );
			}
			$report['core'] = $core;
			$job->log( "WordPress core is now {$core['to']} (was {$core['from']})." );
		}

		// URLs are rewritten during import; set them exactly in case the source stored variants.
		update_option( 'home', (string) $dest['home'] );
		update_option( 'siteurl', (string) $dest['siteurl'] );

		// Staging sites usually discourage search engines. Keep this site's setting, never the source's.
		update_option( 'blog_public', (int) $dest['blog_public'] );
		$report['blog_public_kept'] = (int) $dest['blog_public'];

		$active = (array) get_option( 'active_plugins', [] );
		if ( ! in_array( Plugin::basename(), $active, true ) ) {
			$active[] = Plugin::basename();
			update_option( 'active_plugins', array_values( $active ) );
		}

		// Content authored by source accounts that don't exist here goes to the operator.
		$operator = (int) ( $dest['operator'] ?? 0 );
		if ( $operator <= 0 || ! get_userdata( $operator ) ) {
			$admins   = get_users(
				[
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'ID',
				]
			);
			$operator = (int) ( $admins[0] ?? 0 );
		}
		if ( $operator > 0 ) {
			$report['reassigned_posts'] = (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "UPDATE {$wpdb->posts} SET post_author = %d WHERE post_author <> 0 AND post_author NOT IN (SELECT ID FROM {$wpdb->users})", $operator )
			);
		}

		if ( (int) get_option( 'db_version' ) < (int) $wp_db_version ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			wp_upgrade();
			$job->log( 'Ran the WordPress database upgrade.' );
		}

		flush_rewrite_rules( true );
		self::clear_caches();

		$job->set( 'report', $report );
		$job->log( sprintf( 'Post-migration fixes done (%d posts reassigned to this site\'s user #%d).', (int) ( $report['reassigned_posts'] ?? 0 ), $operator ) );
		return true;
	}

	public static function clear_caches(): void {
		wp_cache_flush();

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}
