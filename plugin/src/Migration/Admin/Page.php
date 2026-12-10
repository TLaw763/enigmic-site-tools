<?php

namespace Enigmic\SiteTools\Migration\Admin;

use Enigmic\SiteTools\Migration\Api\Keys;
use Enigmic\SiteTools\Migration\Job\Job;
use Enigmic\SiteTools\Core\Plugin;
use Enigmic\SiteTools\Migration\Support\Requirements;

/**
 * The Migration module's tabs in the Site Tools screen: Migrate (this site as destination),
 * Use as source (connection keys), and System (environment checks).
 */
final class Page {

	public const CAPABILITY = 'manage_options';

	public const TABS = [
		'migrate' => 'Migrate into this site',
		'source'  => 'Use as source',
		'system'  => 'System',
	];

	public static function register(): void {
		add_action( 'admin_post_enigmic_key_create', [ self::class, 'handle_key_create' ] );
		add_action( 'admin_post_enigmic_key_revoke', [ self::class, 'handle_key_revoke' ] );
		Ajax::register();
	}

	public static function assets(): void {
		wp_enqueue_style( 'enigmic-admin', plugins_url( 'assets/admin.css', ENIGMIC_ST_FILE ), [], ENIGMIC_ST_VERSION );
		wp_enqueue_script( 'enigmic-admin', plugins_url( 'assets/admin.js', ENIGMIC_ST_FILE ), [], ENIGMIC_ST_VERSION, true );
		wp_localize_script(
			'enigmic-admin',
			'enigmicMigration',
			[
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( Ajax::NONCE ),
				'home'  => home_url( '/' ),
			]
		);
	}

	/**
	 * One of TABS, inside the Site Tools screen (Core\Admin\Shell checks the capability).
	 */
	public static function render_tab( string $tab ): void {
		if ( 'source' === $tab ) {
			self::render_source();
		} elseif ( 'system' === $tab ) {
			self::render_system();
		} else {
			self::render_migrate();
		}
	}

	private static function render_migrate(): void {
		$job = Job::current();
		?>
		<div id="enigmic-migrate" data-has-job="<?php echo null !== $job ? '1' : '0'; ?>">
			<div class="enigmic-start"<?php echo null !== $job ? ' hidden' : ''; ?>>
				<p>Replaces <strong><?php echo esc_html( home_url() ); ?></strong> with the source site. This site's user accounts are kept, and nothing on this site changes until you confirm at the end. The current site is kept as a snapshot you can undo to.</p>
				<label for="enigmic-key"><strong>Connection key</strong> (from the source site's <em>Use as source</em> tab)</label>
				<textarea id="enigmic-key" class="large-text code" rows="4" spellcheck="false" placeholder="enigmic1.…"></textarea>
				<p><button type="button" class="button button-primary" data-enigmic="start">Start migration</button></p>
			</div>
			<div class="enigmic-job"<?php echo null === $job ? ' hidden' : ''; ?>>
				<ol class="enigmic-steps"></ol>
				<div class="enigmic-progress"></div>
				<div class="enigmic-panel"></div>
				<div class="enigmic-actions"></div>
				<details class="enigmic-log-wrap"><summary>Log</summary><pre class="enigmic-log"></pre></details>
			</div>
			<p class="enigmic-error notice notice-error" hidden></p>
		</div>
		<?php
	}

	private static function render_source(): void {
		$new = get_transient( 'enigmic_new_key_' . get_current_user_id() );
		if ( false !== $new ) {
			delete_transient( 'enigmic_new_key_' . get_current_user_id() );
		}
		?>
		<p>Generate a key here, then paste it into the <em>Migrate into this site</em> tab on the destination site. The destination downloads this site through the key until it expires or you revoke it. This site is never changed.</p>

		<?php if ( false !== $new ) : ?>
			<div class="notice notice-success inline">
				<p><strong>New connection key</strong> — copy it now; it isn't shown again.</p>
				<textarea class="large-text code" rows="4" readonly onclick="this.select()"><?php echo esc_textarea( (string) $new ); ?></textarea>
			</div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="enigmic-inline-form">
			<?php wp_nonce_field( 'enigmic_key_create' ); ?>
			<input type="hidden" name="action" value="enigmic_key_create">
			<label>Label <input type="text" name="label" placeholder="e.g. client-site.com launch" class="regular-text"></label>
			<label>Expires after
				<select name="hours">
					<option value="4">4 hours</option>
					<option value="24" selected>24 hours</option>
					<option value="72">3 days</option>
					<option value="168">7 days</option>
				</select>
			</label>
			<button class="button button-primary">Generate key</button>
		</form>

		<h2>Active keys</h2>
		<?php $keys = Keys::all(); ?>
		<?php if ( ! $keys ) : ?>
			<p>None. With no active key, this site's migration API is switched off.</p>
		<?php else : ?>
			<table class="widefat striped enigmic-table">
				<thead><tr><th>Label</th><th>Created</th><th>Expires</th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $keys as $id => $key ) : ?>
					<tr>
						<td><?php echo esc_html( $key['label'] ?: '—' ); ?></td>
						<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $key['created'] ) ); ?></td>
						<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $key['expires'] ) ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'enigmic_key_revoke' ); ?>
								<input type="hidden" name="action" value="enigmic_key_revoke">
								<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
								<button class="button-link button-link-delete">Revoke</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}

	private static function render_system(): void {
		$checks = Requirements::evaluate( Requirements::environment() );
		$labels = [
			Requirements::PASS => 'OK',
			Requirements::WARN => 'Warning',
			Requirements::FAIL => 'Fail',
		];
		?>
		<?php if ( ! Requirements::passes( $checks ) ) : ?>
			<div class="notice notice-error inline"><p>This site does not meet the requirements below. Migrations to or from it will be blocked.</p></div>
		<?php endif; ?>

		<h2>Environment</h2>
		<table class="widefat striped enigmic-table">
			<thead><tr><th>Check</th><th>Status</th><th>Detail</th></tr></thead>
			<tbody>
			<?php foreach ( $checks as $check ) : ?>
				<tr>
					<td><?php echo esc_html( $check['label'] ); ?></td>
					<td><?php echo esc_html( $labels[ $check['status'] ] ); ?></td>
					<td><?php echo esc_html( $check['detail'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<?php
	}

	public static function handle_key_create(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'enigmic_key_create' );
		$key = Keys::create( sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ), (int) ( $_POST['hours'] ?? Keys::DEFAULT_HOURS ) );
		set_transient( 'enigmic_new_key_' . get_current_user_id(), $key->encode(), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( Plugin::admin_url( 'source' ) );
		exit;
	}

	public static function handle_key_revoke(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'enigmic_key_revoke' );
		Keys::revoke( sanitize_key( wp_unslash( $_POST['id'] ?? '' ) ) );
		wp_safe_redirect( Plugin::admin_url( 'source' ) );
		exit;
	}
}
