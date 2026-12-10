<?php

namespace Enigmic\SiteTools\Monitor;

use Enigmic\SiteTools\Core\Plugin;

/**
 * The Monitoring tab: the API key and endpoints to enter in Enigmic Monitor.
 */
final class Admin {

	public const CAPABILITY = 'manage_options';

	public static function render_tab(): void {
		$key = Auth::ensure_key();
		?>
		<?php if ( Monitor::legacy_active() ) : ?>
			<div class="notice notice-warning inline"><p><strong>Enigmic Audit Helper is still active</strong> and is serving these endpoints. Site Tools replaces it and uses the same key: deactivate and delete Enigmic Audit Helper.</p></div>
		<?php endif; ?>

		<p>A read-only endpoint for Enigmic Monitor: plugins, themes, updates, users, content counts and security settings. It never changes the site, and the audit endpoint answers only requests that carry the key below.</p>

		<table class="form-table enigmic-monitor" role="presentation">
			<tr>
				<th scope="row">API key</th>
				<td>
					<input type="text" readonly class="large-text code" value="<?php echo esc_attr( $key ); ?>" onclick="this.select();">
					<p class="description">Keep it secret. Paste it into the site's settings in Enigmic Monitor.</p>
				</td>
			</tr>
			<tr><th scope="row">Health endpoint (public)</th><td><code><?php echo esc_html( rest_url( Rest::NAMESPACE . '/health' ) ); ?></code></td></tr>
			<tr><th scope="row">Audit endpoint</th><td><code><?php echo esc_html( rest_url( Rest::NAMESPACE . '/audit' ) ); ?></code></td></tr>
			<tr><th scope="row">Auth header</th><td><code><?php echo esc_html( Auth::HEADER ); ?>: your-api-key</code> (or <code>Authorization: Bearer your-api-key</code>)</td></tr>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Replace the API key? Enigmic Monitor stops getting audits until you paste the new one.');">
			<?php wp_nonce_field( 'enigmic_monitor_regenerate_key' ); ?>
			<input type="hidden" name="action" value="enigmic_monitor_regenerate_key">
			<button class="button button-link-delete">Regenerate API key</button>
		</form>
		<p class="description">WP-CLI: <code>wp enigmic monitor key</code> shows the key, <code>wp enigmic monitor key --regenerate</code> replaces it.</p>
		<?php
	}

	public static function handle_regenerate(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'enigmic_monitor_regenerate_key' );
		Auth::regenerate();
		set_transient(
			'enigmic_notice_' . get_current_user_id(),
			[
				'type' => 'success',
				'text' => 'API key regenerated. Paste the new key into Enigmic Monitor.',
			],
			MINUTE_IN_SECONDS
		);
		wp_safe_redirect( Plugin::admin_url( 'monitoring' ) );
		exit;
	}
}
