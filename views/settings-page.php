<?php
/**
 * Admin page view — settings, import, manage-sermons, and API log tabs.
 *
 * Render entry: `servantly_si_render_settings_page( $active_tab, $this )` from `SERVANTLY_SI_Admin::render_page()`.
 *
 * @package Servantly_Sermon_Importer
 * @param string        $active_tab Current active tab slug.
 * @param SERVANTLY_SI_Admin $admin      Admin class instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Sermon Importer admin page (all tabs).
 *
 * @param string             $active_tab Current tab slug.
 * @param SERVANTLY_SI_Admin $admin      Admin instance.
 */
function servantly_si_render_settings_page( string $active_tab, SERVANTLY_SI_Admin $admin ): void {
	$import_result   = null;
	$duration_result = null;
	if ( 'import' === $active_tab ) {
		$import_result   = $admin->maybe_run_import();
		$duration_result = $admin->maybe_backfill_durations();
	}
	?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Servantly Sermon Importer tabs', 'servantly-sermon-importer' ); ?>">
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=manage' ) ); ?>"
			class="nav-tab <?php echo 'manage' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Manage Sermons', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=import' ) ); ?>"
			class="nav-tab <?php echo 'import' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Import', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=schedule' ) ); ?>"
			class="nav-tab <?php echo 'schedule' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Auto-Import', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=service_times' ) ); ?>"
			class="nav-tab <?php echo 'service_times' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Service Times', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=settings' ) ); ?>"
			class="nav-tab <?php echo 'settings' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Settings', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=bulk_merge' ) ); ?>"
			class="nav-tab <?php echo 'bulk_merge' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Bulk & titles', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=design' ) ); ?>"
			class="nav-tab <?php echo 'design' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'Design', 'servantly-sermon-importer' ); ?></a>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=api_log' ) ); ?>"
			class="nav-tab <?php echo 'api_log' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php esc_html_e( 'API log', 'servantly-sermon-importer' ); ?></a>
		<?php if ( SERVANTLY_SI_Admin::should_show_shield_upsell_tab() ) : ?>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=shield' ) ); ?>"
			class="nav-tab <?php echo 'shield' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php echo esc_html( __( '🛡️ Protect Your Church', 'servantly-sermon-importer' ) ); ?></a>
		<?php endif; ?>
		<?php if ( SERVANTLY_SI_Admin::should_show_signal_upsell_tab() ) : ?>
		<a
			href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=signal' ) ); ?>"
			class="nav-tab <?php echo 'signal' === $active_tab ? 'nav-tab-active' : ''; ?>"
		><?php echo esc_html( __( '📣 Notify Your Congregation', 'servantly-sermon-importer' ) ); ?></a>
		<?php endif; ?>
	</nav>

	<?php if ( 'settings' === $active_tab ) : ?>

		<form method="post" action="options.php">
			<?php
			settings_fields( 'servantly_si_settings' );
			do_settings_sections( 'servantly_si_options' );
			submit_button( __( 'Save Settings', 'servantly-sermon-importer' ) );
			?>
		</form>

		<hr>

		<h2><?php esc_html_e( 'Live Stream Cache', 'servantly-sermon-importer' ); ?></h2>
		<p><?php esc_html_e( 'The live stream status is cached briefly to limit YouTube API usage (about 1 minute while live, 2 minutes when offline). If the channel is live but the site isn\'t showing it, clear the cache to force an immediate re-check.', 'servantly-sermon-importer' ); ?></p>
		<button
			id="servantly-clear-live-cache"
			class="button button-secondary"
		><?php esc_html_e( 'Clear Live Status Cache', 'servantly-sermon-importer' ); ?></button>
		<span id="servantly-clear-live-cache-result" style="margin-left:12px;font-style:italic;"></span>

		<div class="postbox servantly-si-front-setup" style="margin-top:24px;max-width:920px;">
			<div class="postbox-header">
				<h2 class="hndle"><?php esc_html_e( 'Your sermon pages & shortcodes', 'servantly-sermon-importer' ); ?></h2>
			</div>
			<div class="inside">
				<p class="description" style="margin-top:0;">
					<?php esc_html_e( 'Three quick steps on the public site (after you have imported sermons):', 'servantly-sermon-importer' ); ?>
				</p>
				<ol style="margin-left:1.25em;line-height:1.65;">
					<li>
						<?php esc_html_e( 'Sermon archive: Create or edit a WordPress Page. Set its template to Sermon Archive — in the block editor use Template in the page sidebar; in the classic editor use Page Attributes → Template.', 'servantly-sermon-importer' ); ?>
					</li>
					<li>
						<?php esc_html_e( 'Homepage sermon hero: add', 'servantly-sermon-importer' ); ?>
						<code>[servantly_latest_sermon]</code>
						<?php esc_html_e( 'in a Shortcode block or your page builder shortcode field.', 'servantly-sermon-importer' ); ?>
						<?php esc_html_e( 'Optional attributes:', 'servantly-sermon-importer' ); ?>
						<code>label</code>
						<?php esc_html_e( '— eyebrow text (defaults to Homepage Hero Label above; set on the shortcode to override on this page only).', 'servantly-sermon-importer' ); ?>
						<code>sermons_url</code>
						<?php esc_html_e( '— full URL for the “All Sermons” button (defaults to this site’s /sermons/ path).', 'servantly-sermon-importer' ); ?>
						<code>watch_url</code>
						<?php esc_html_e( '— full URL for “Play Now” and live stream links from this hero only; leave off to use the Watch online page URL field above, or automatic detection of a page that contains', 'servantly-sermon-importer' ); ?>
						<code>[servantly_watch]</code><?php esc_html_e( ', then /watch/ if nothing matches.', 'servantly-sermon-importer' ); ?>
					</li>
					<li>
						<?php esc_html_e( 'Watch / live page: add', 'servantly-sermon-importer' ); ?>
						<code>[servantly_watch]</code>
						<?php esc_html_e( 'on any published page or post (any URL slug). It shows the live player when your channel is streaming, otherwise the latest sermon plus a recent grid.', 'servantly-sermon-importer' ); ?>
						<?php esc_html_e( 'The hero’s Watch links use, in order: the Watch online page URL field above; if that is empty, the most recently updated published page or post that still contains', 'servantly-sermon-importer' ); ?>
						<code>[servantly_watch]</code><?php esc_html_e( '; if none is found, your site’s /watch/ path.', 'servantly-sermon-importer' ); ?>
					</li>
				</ol>
			</div>
		</div>

	<?php elseif ( 'import' === $active_tab ) : ?>

		<?php if ( is_wp_error( $import_result ) ) : ?>
			<div class="notice notice-error">
				<p><?php echo esc_html( $import_result->get_error_message() ); ?></p>
			</div>
		<?php elseif ( is_array( $import_result ) ) : ?>
			<div class="notice notice-success">
				<p>
					<?php
					$scope = isset( $import_result['scope'] ) ? $import_result['scope'] : 'full';
					if ( 'recent' === $scope ) {
						printf(
							/* translators: 1: number created, 2: number skipped */
							esc_html__( 'Import complete (newest videos only). %1$d sermon(s) created, %2$d skipped (already exist).', 'servantly-sermon-importer' ),
							(int) $import_result['created'],
							(int) $import_result['skipped']
						);
					} else {
						printf(
							/* translators: 1: number created, 2: number skipped */
							esc_html__( 'Import complete (full channel scan). %1$d sermon(s) created, %2$d skipped (already exist).', 'servantly-sermon-importer' ),
							(int) $import_result['created'],
							(int) $import_result['skipped']
						);
					}
					?>
				</p>
			</div>
			<?php if ( ! empty( $import_result['errors'] ) ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'Some videos could not be imported:', 'servantly-sermon-importer' ); ?></p>
					<ul>
					<?php foreach ( $import_result['errors'] as $import_error_msg ) : ?>
						<li><?php echo esc_html( $import_error_msg ); ?></li>
					<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Run Import', 'servantly-sermon-importer' ); ?></h2>
		<p>
			<?php
			printf(
				/* translators: %d: max videos for the "latest" import (same as auto-import). */
				esc_html__( 'Use "Import latest" to scan only the newest %d uploads (same scope as auto-import, low API usage). Use "Import full channel" to walk the entire uploads playlist — heavier on quota but useful for a first-time backfill.', 'servantly-sermon-importer' ),
				(int) SERVANTLY_SI_Importer::RECENT_IMPORT_MAX_VIDEOS
			);
			?>
		</p>

		<?php
		$opts = $admin->get_options();
		if ( '' === $opts['api_key'] || '' === $opts['channel_id'] ) :
			?>
			<div class="notice notice-warning inline">
				<p>
					<?php
					printf(
						/* translators: %s: Settings tab link */
						esc_html__( 'Please configure your API key and channel ID on the %s tab before running an import.', 'servantly-sermon-importer' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=settings' ) ) . '">'
							. esc_html__( 'Settings', 'servantly-sermon-importer' )
						. '</a>'
					);
					?>
				</p>
			</div>
		<?php else : ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Channel ID', 'servantly-sermon-importer' ); ?></th>
				<td><code><?php echo esc_html( $opts['channel_id'] ); ?></code></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Import modes', 'servantly-sermon-importer' ); ?></th>
				<td>
					<?php
					printf(
						/* translators: %d: max videos for latest-only import. */
						esc_html__( 'Latest: newest %d only. Full: every page of the uploads playlist until the end (1 quota unit per 50-item playlist page, plus channel lookup).', 'servantly-sermon-importer' ),
						(int) SERVANTLY_SI_Importer::RECENT_IMPORT_MAX_VIDEOS
					);
					?>
				</td>
			</tr>
		</table>

			<form method="post">
				<?php echo $admin->import_nonce_field(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- nonce field output is safe. ?>
				<p class="submit">
					<?php
					submit_button( __( 'Import latest', 'servantly-sermon-importer' ), 'primary', 'servantly_si_import_latest', false );
					submit_button( __( 'Import full channel', 'servantly-sermon-importer' ), 'secondary', 'servantly_si_import_full', false );
					?>
				</p>
			</form>

			<h2><?php esc_html_e( 'Video duration', 'servantly-sermon-importer' ); ?></h2>
			<p>
				<?php esc_html_e( 'New imports save each video\'s length from YouTube. Use this to fill in sermons that were imported before that. Each click checks up to 50 sermons and uses 1 API quota unit. Click again until none remain.', 'servantly-sermon-importer' ); ?>
			</p>
			<?php if ( is_array( $duration_result ) ) : ?>
				<div class="notice notice-<?php echo ! empty( $duration_result['failed'] ) ? 'error' : 'success'; ?> inline">
					<p>
						<?php
						if ( ! empty( $duration_result['failed'] ) ) {
							echo esc_html( (string) $duration_result['error'] );
						} elseif ( (int) $duration_result['updated'] < 1 && (int) $duration_result['remaining'] < 1 ) {
							esc_html_e( 'Every sermon already has a duration.', 'servantly-sermon-importer' );
						} else {
							printf(
								/* translators: 1: sermons updated, 2: sermons still missing a duration. */
								esc_html__( 'Saved %1$d duration(s). %2$d sermon(s) still need one. This used 1 YouTube quota unit.', 'servantly-sermon-importer' ),
								(int) $duration_result['updated'],
								(int) $duration_result['remaining']
							);
						}
						?>
					</p>
				</div>
			<?php endif; ?>
			<form method="post">
				<?php wp_nonce_field( 'servantly_si_backfill_duration', 'servantly_si_duration_nonce' ); ?>
				<?php submit_button( __( 'Fetch missing durations', 'servantly-sermon-importer' ), 'secondary', 'servantly_si_backfill_duration', false ); ?>
			</form>
			<p class="description">
				<?php esc_html_e( 'WP-CLI does the same job: wp servantly sermons backfill-duration --batches=5', 'servantly-sermon-importer' ); ?>
			</p>
		<?php endif; ?>

	<?php elseif ( 'manage' === $active_tab ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/manage-sermons.php';
		servantly_si_render_manage_sermons_tab( $admin );
		?>

	<?php elseif ( 'bulk_merge' === $active_tab ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/bulk-merge-tab.php';
		servantly_si_render_bulk_merge_tab( $admin );
		?>

	<?php elseif ( 'schedule' === $active_tab ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/schedule-tab.php';
		servantly_si_render_schedule_tab( $admin );
		?>

	<?php elseif ( 'service_times' === $active_tab ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/service-times-tab.php';
		servantly_si_render_service_times_tab( $admin );
		?>

	<?php elseif ( 'design' === $active_tab ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/design-tab.php';
		servantly_si_render_design_tab( $admin );
		?>

	<?php elseif ( 'api_log' === $active_tab ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/api-log-tab.php';
		servantly_si_render_api_log_tab();
		?>

	<?php elseif ( 'shield' === $active_tab && SERVANTLY_SI_Admin::should_show_shield_upsell_tab() ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/shield-tab.php';
		servantly_si_render_shield_tab();
		?>

	<?php elseif ( 'signal' === $active_tab && SERVANTLY_SI_Admin::should_show_signal_upsell_tab() ) : ?>

		<?php
		require_once SERVANTLY_SI_DIR . 'views/signal-tab.php';
		servantly_si_render_signal_tab();
		?>

	<?php endif; ?>
</div>
	<?php
}
