<?php

namespace Enigmic\SiteTools\Core\Admin;

use Enigmic\SiteTools\Core\Modules;
use Enigmic\SiteTools\Core\Plugin;
use Enigmic\SiteTools\Core\Requirements;
use Enigmic\SiteTools\Core\Updater;
use Enigmic\SiteTools\Core\Upgrade;
use Enigmic\SiteTools\Migration\Admin\Page as MigrationPage;
use Enigmic\SiteTools\Monitor\Admin as MonitorAdmin;
use Enigmic\SiteTools\Monitor\Monitor;

/**
 * The top-level "Enigmic Site Tools" screen: an Overview tab (module switches, updates) plus
 * the tabs of each module that is on.
 */
final class Shell {

	public const CAPABILITY = 'manage_options';

	private const NOTICE = 'enigmic_notice_';

	public static function register(): void {
		add_action( 'admin_menu', [ self::class, 'add_menu' ] );
		add_action( 'admin_post_enigmic_modules', [ self::class, 'handle_modules' ] );
	}

	public static function add_menu(): void {
		$hook = add_menu_page(
			'Enigmic Site Tools',
			'Enigmic Site Tools',
			self::CAPABILITY,
			Plugin::SLUG,
			[ self::class, 'render' ],
			'dashicons-admin-tools',
			80
		);
		if ( Modules::active( Modules::MIGRATION ) ) {
			add_action( "admin_print_scripts-$hook", [ MigrationPage::class, 'assets' ] );
		}
	}

	/**
	 * @return array<string, string> Tab id => label, in display order.
	 */
	public static function tabs(): array {
		$tabs = [
			'overview'   => 'Overview',
			'monitoring' => 'Monitoring',
		];
		if ( Modules::active( Modules::MIGRATION ) ) {
			$tabs += MigrationPage::TABS;
		}
		return $tabs;
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) && isset( $tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab selection only.
		?>
		<div class="wrap enigmic">
			<h1>Enigmic Site Tools <small>v<?php echo esc_html( ENIGMIC_ST_VERSION ); ?></small></h1>
			<?php self::render_notice(); ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a class="nav-tab<?php echo $id === $tab ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( Plugin::admin_url( $id ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'overview' === $tab ) {
				self::render_overview();
			} elseif ( 'monitoring' === $tab ) {
				MonitorAdmin::render_tab();
			} else {
				MigrationPage::render_tab( $tab );
			}
			?>
		</div>
		<?php
	}

	private static function render_overview(): void {
		$blockers = Requirements::blockers( Modules::MIGRATION );
		$busy     = Modules::busy_reason( Modules::MIGRATION );
		$on       = Modules::active( Modules::MIGRATION );
		?>
		<p>A WordPress maintenance toolkit: a monitoring endpoint for Enigmic Monitor, host-to-host migrations with rollback, kept up to date from GitHub Releases.</p>

		<h2>Modules</h2>
		<table class="widefat striped enigmic-table enigmic-modules">
			<thead><tr><th>Module</th><th>Status</th><th>What it does</th><th></th></tr></thead>
			<tbody>
				<tr>
					<td><strong>Monitoring</strong></td>
					<td>On (always)</td>
					<td>
						The read-only endpoint Enigmic Monitor audits (formerly the Enigmic Audit Helper plugin). The audit needs the API key on the <a href="<?php echo esc_url( Plugin::admin_url( 'monitoring' ) ); ?>">Monitoring</a> tab.
						<?php if ( Monitor::legacy_active() ) : ?>
							<br><strong>Enigmic Audit Helper is still active: deactivate and delete it.</strong>
						<?php endif; ?>
					</td>
					<td></td>
				</tr>
				<tr>
					<td><strong>Migration</strong></td>
					<td><?php echo $blockers ? 'Unavailable' : ( $on ? 'On' : 'Off' ); ?></td>
					<td>
						Moves a site between hosts: this site can receive another site (<em>Migrate into this site</em>) or be the source of a migration (<em>Use as source</em>), with a snapshot to undo to.
						When off, its source API, migration screens and <code>wp enigmic</code> migration commands don't exist on this site.
						<?php foreach ( $blockers as $blocker ) : ?>
							<br><strong><?php echo esc_html( $blocker ); ?></strong>
						<?php endforeach; ?>
						<?php if ( '' !== $busy ) : ?>
							<br><em><?php echo esc_html( $busy ); ?></em>
						<?php endif; ?>
						<?php if ( Upgrade::legacy_active( Upgrade::MIGRATION ) ) : ?>
							<br><strong>The Enigmic Migration plugin is still active, so this module stays unloaded until Site Tools replaces it.</strong>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( ! $blockers ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'enigmic_modules' ); ?>
								<input type="hidden" name="action" value="enigmic_modules">
								<input type="hidden" name="module" value="<?php echo esc_attr( Modules::MIGRATION ); ?>">
								<input type="hidden" name="on" value="<?php echo $on ? '0' : '1'; ?>">
								<button class="button<?php echo $on ? '' : ' button-primary'; ?>"<?php disabled( $on && '' !== $busy ); ?>><?php echo $on ? 'Switch off' : 'Switch on'; ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>
		<p class="description">Migration is off on new installs. Switch it on here, or with WP-CLI: <code>wp enigmic modules enable migration</code> (and <code>wp enigmic modules list</code> to check).</p>

		<h2>Updates</h2>
		<table class="widefat striped enigmic-table">
			<tbody>
				<tr><td>Source</td><td><?php echo esc_html( Updater::REPO_URL ); ?> (GitHub Releases)</td></tr>
				<tr><td>Update checker</td><td><?php echo Updater::available() ? 'Loaded' : 'Missing vendor/ — install the release zip, not a git checkout'; ?></td></tr>
				<tr><td>Access token</td><td><?php echo '' !== Updater::token() ? 'Configured' : 'Not set (optional: the release repo is public)'; ?></td></tr>
			</tbody>
		</table>
		<?php
	}

	public static function handle_modules(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'enigmic_modules' );
		$module = sanitize_key( wp_unslash( $_POST['module'] ?? '' ) );
		$on     = '1' === ( $_POST['on'] ?? '' );
		try {
			Modules::set( $module, $on );
			$label = Modules::LABELS[ $module ] ?? $module;
			self::notice( 'success', $on ? "$label is on." : "$label is off." );
		} catch ( \RuntimeException $e ) {
			self::notice( 'error', $e->getMessage() );
		}
		wp_safe_redirect( Plugin::admin_url( 'overview' ) );
		exit;
	}

	private static function notice( string $type, string $text ): void {
		set_transient(
			self::NOTICE . get_current_user_id(),
			[
				'type' => $type,
				'text' => $text,
			],
			MINUTE_IN_SECONDS
		);
	}

	private static function render_notice(): void {
		$notice = get_transient( self::NOTICE . get_current_user_id() );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( self::NOTICE . get_current_user_id() );
		printf( '<div class="notice notice-%s inline"><p>%s</p></div>', 'error' === $notice['type'] ? 'error' : 'success', esc_html( (string) $notice['text'] ) );
	}
}
