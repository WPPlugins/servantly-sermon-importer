<?php
/**
 * Auto-Import Schedule tab view.
 *
 * $this (SERVANTLY_SI_Admin) is available from settings-page.php.
 *
 * @package Servantly_Sermon_Importer
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the Auto-Import schedule tab.
 *
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */
function servantly_si_render_schedule_tab( SERVANTLY_SI_Admin $admin ): void {
	$opts     = $admin->get_options();
	$enabled  = ! empty( $opts['auto_import_enabled'] ) && '1' === $opts['auto_import_enabled'];
	$resolved = class_exists( 'SERVANTLY_SI_Scheduler' )
	? SERVANTLY_SI_Scheduler::resolve_auto_import_day_hours( $opts )
	: array();

	$day_labels = array(
		0 => __( 'Sunday', 'servantly-sermon-importer' ),
		1 => __( 'Monday', 'servantly-sermon-importer' ),
		2 => __( 'Tuesday', 'servantly-sermon-importer' ),
		3 => __( 'Wednesday', 'servantly-sermon-importer' ),
		4 => __( 'Thursday', 'servantly-sermon-importer' ),
		5 => __( 'Friday', 'servantly-sermon-importer' ),
		6 => __( 'Saturday', 'servantly-sermon-importer' ),
	);

	$tz          = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$hour_labels = array();
	for ( $h = 0; $h < 24; $h++ ) {
		$dt                = ( new DateTimeImmutable( 'now', $tz ) )->setTime( $h, 0, 0 );
		$hour_labels[ $h ] = wp_date( get_option( 'time_format', 'g:i a' ), $dt->getTimestamp(), $tz );
	}

	$last_run = SERVANTLY_SI_Scheduler::get_last_run();
	$next_ts  = wp_next_scheduled( SERVANTLY_SI_Scheduler::HOOK );
	?>

<h2 style="margin-top:1.5em;"><?php esc_html_e( 'Auto-Import Schedule', 'servantly-sermon-importer' ); ?></h2>
<p class="description">
	<?php
	printf(
		/* translators: %d: number of newest videos scanned per run (matches manual "Import latest"). */
		esc_html__( 'When enabled, the importer runs automatically on the days and hours you set below. Each run only checks the newest %d uploads (same as the Import tab\'s "Import latest"), which keeps API usage low. WordPress checks once per hour; a run happens only when the current day and hour match your schedule.', 'servantly-sermon-importer' ),
		(int) SERVANTLY_SI_Importer::RECENT_IMPORT_MAX_VIDEOS
	);
	?>
</p>

<!-- Status card -->
<div style="background:#fff;border:1px solid #ddd;border-radius:6px;padding:16px 20px;margin:16px 0;max-width:600px;">
	<strong><?php esc_html_e( 'Status', 'servantly-sermon-importer' ); ?></strong>
	<table style="margin-top:8px;width:100%;font-size:13px;border-collapse:collapse;">
		<tr>
			<td style="padding:4px 0;width:140px;color:#666;"><?php esc_html_e( 'Auto-import', 'servantly-sermon-importer' ); ?></td>
			<td>
				<?php if ( $enabled ) : ?>
					<span style="color:#2e7d32;font-weight:600;">&#9679; <?php esc_html_e( 'Enabled', 'servantly-sermon-importer' ); ?></span>
				<?php else : ?>
					<span style="color:#999;">&#9675; <?php esc_html_e( 'Disabled', 'servantly-sermon-importer' ); ?></span>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<td style="padding:4px 0;color:#666;"><?php esc_html_e( 'Next check', 'servantly-sermon-importer' ); ?></td>
			<td>
				<?php
				if ( $next_ts ) {
					echo esc_html(
						sprintf(
							/* translators: %s: formatted local date/time */
							__( '%s (site time)', 'servantly-sermon-importer' ),
							get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_ts ), 'M j, Y g:i A' )
						)
					);
				} else {
					esc_html_e( 'Not scheduled', 'servantly-sermon-importer' );
				}
				?>
			</td>
		</tr>
		<tr>
			<td style="padding:4px 0;color:#666;"><?php esc_html_e( 'Last ran', 'servantly-sermon-importer' ); ?></td>
			<td>
				<?php if ( $last_run ) : ?>
					<?php echo esc_html( $last_run['time'] ); ?> &mdash;
					<?php
					printf(
						/* translators: 1: number created, 2: number skipped */
						esc_html__( '%1$d created, %2$d skipped', 'servantly-sermon-importer' ),
						(int) $last_run['created'],
						(int) $last_run['skipped']
					);
					?>
					<?php if ( ! empty( $last_run['errors'] ) ) : ?>
						<span style="color:#b32d2e;"> (<?php echo (int) count( $last_run['errors'] ); ?> <?php esc_html_e( 'errors', 'servantly-sermon-importer' ); ?>)</span>
					<?php endif; ?>
				<?php else : ?>
					<?php esc_html_e( 'Never', 'servantly-sermon-importer' ); ?>
				<?php endif; ?>
			</td>
		</tr>
	</table>
</div>

<!-- Schedule form -->
<form method="post" action="options.php" style="max-width:880px;">
	<?php settings_fields( 'servantly_si_settings' ); ?>

	<input type="hidden" name="servantly_si_options[_schedule_tab_save]" value="1" />
	<input type="hidden" name="servantly_si_options[auto_import_enabled]" value="0" />

	<table class="form-table" role="presentation">

		<tr>
			<th scope="row"><?php esc_html_e( 'Enable auto-import', 'servantly-sermon-importer' ); ?></th>
			<td>
				<label>
					<input
						type="checkbox"
						name="servantly_si_options[auto_import_enabled]"
						value="1"
						<?php checked( $enabled ); ?>
					>
					<?php esc_html_e( 'Automatically import new YouTube videos when the schedule below matches', 'servantly-sermon-importer' ); ?>
				</label>
			</td>
		</tr>

		<tr>
			<th scope="row" style="vertical-align:top;padding-top:12px;">
				<?php esc_html_e( 'Weekly schedule', 'servantly-sermon-importer' ); ?>
			</th>
			<td>
				<p class="description" style="margin-top:0;">
					<?php
					printf(
						/* translators: %d: max hours per day (2). */
						esc_html__( 'For each day, choose whether to run and pick up to %d different hours (site timezone). Example: Sunday at noon only, Wednesday at night only — no more “every selected time on every selected day.”', 'servantly-sermon-importer' ),
						(int) SERVANTLY_SI_Scheduler::MAX_IMPORT_HOURS_PER_DAY
					);
					?>
				</p>
				<table class="widefat striped" style="margin-top:10px;max-width:820px;">
					<thead>
						<tr>
							<th scope="col" style="width:36px;"><?php esc_html_e( 'On', 'servantly-sermon-importer' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Day', 'servantly-sermon-importer' ); ?></th>
							<th scope="col"><?php esc_html_e( 'First hour', 'servantly-sermon-importer' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Second hour (optional)', 'servantly-sermon-importer' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $day_labels as $day_num => $day_label ) : ?>
							<?php
							$day_hours = isset( $resolved[ $day_num ] ) ? $resolved[ $day_num ] : array();
							$on        = ! empty( $day_hours );
							$h1        = $on && isset( $day_hours[0] ) ? (int) $day_hours[0] : 12;
							$h2        = $on && isset( $day_hours[1] ) ? (string) (int) $day_hours[1] : '';
							?>
							<tr>
								<td style="text-align:center;">
									<input
										type="checkbox"
										name="servantly_si_options[auto_import_schedule][<?php echo esc_attr( (string) $day_num ); ?>][enabled]"
										value="1"
										<?php checked( $on ); ?>
									/>
								</td>
								<td><strong><?php echo esc_html( $day_label ); ?></strong></td>
								<td>
									<label class="screen-reader-text" for="servantly_si_h1_<?php echo esc_attr( (string) $day_num ); ?>">
										<?php echo esc_html( sprintf( /* translators: %s: weekday */ __( 'First run hour for %s', 'servantly-sermon-importer' ), $day_label ) ); ?>
									</label>
									<select
										name="servantly_si_options[auto_import_schedule][<?php echo esc_attr( (string) $day_num ); ?>][h1]"
										id="servantly_si_h1_<?php echo esc_attr( (string) $day_num ); ?>"
									>
										<?php for ( $h = 0; $h < 24; $h++ ) : ?>
											<option value="<?php echo esc_attr( (string) $h ); ?>" <?php selected( $h, $h1 ); ?>>
												<?php echo esc_html( sprintf( '%02d — %s', $h, $hour_labels[ $h ] ) ); ?>
											</option>
										<?php endfor; ?>
									</select>
								</td>
								<td>
									<label class="screen-reader-text" for="servantly_si_h2_<?php echo esc_attr( (string) $day_num ); ?>">
										<?php echo esc_html( sprintf( /* translators: %s: weekday */ __( 'Second run hour for %s (optional)', 'servantly-sermon-importer' ), $day_label ) ); ?>
									</label>
									<select
										name="servantly_si_options[auto_import_schedule][<?php echo esc_attr( (string) $day_num ); ?>][h2]"
										id="servantly_si_h2_<?php echo esc_attr( (string) $day_num ); ?>"
									>
										<option value="" <?php selected( '', $h2 ); ?>><?php esc_html_e( '— None —', 'servantly-sermon-importer' ); ?></option>
										<?php for ( $h = 0; $h < 24; $h++ ) : ?>
											<option value="<?php echo esc_attr( (string) $h ); ?>" <?php selected( (string) $h, $h2 ); ?>>
												<?php echo esc_html( sprintf( '%02d — %s', $h, $hour_labels[ $h ] ) ); ?>
											</option>
										<?php endfor; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</td>
		</tr>

	</table>

	<?php submit_button( __( 'Save Schedule', 'servantly-sermon-importer' ) ); ?>
</form>

	<?php if ( $last_run && ! empty( $last_run['errors'] ) ) : ?>
<div style="margin-top:16px;">
	<strong style="color:#b32d2e;"><?php esc_html_e( 'Last run errors:', 'servantly-sermon-importer' ); ?></strong>
	<ul style="margin-top:6px;">
			<?php foreach ( $last_run['errors'] as $err ) : ?>
			<li><?php echo esc_html( $err ); ?></li>
		<?php endforeach; ?>
	</ul>
</div>
	<?php endif; ?>
	<?php
}
