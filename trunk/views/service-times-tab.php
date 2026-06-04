<?php
/**
 * Service Times admin tab.
 *
 * Lets the admin define weekly recurring service times so the
 * [servantly_latest_sermon] shortcode can display a live countdown.
 *
 * @package Servantly_Sermon_Importer
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the Service Times tab.
 *
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */
function servantly_si_render_service_times_tab( SERVANTLY_SI_Admin $admin ): void {
	$opts          = $admin->get_options();
	$service_times = $opts['service_times'] ?? array();
	$lc_before     = (int) ( $opts['live_check_before_minutes'] ?? 15 );
	$lc_service    = (int) ( $opts['live_check_service_length_minutes'] ?? 90 );
	$lc_after      = (int) ( $opts['live_check_after_minutes'] ?? 30 );

	$tz_wp = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '';
	if ( '' === $tz_wp && function_exists( 'wp_timezone' ) ) {
		try {
			$tz_wp = wp_timezone()->getName();
		} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			$tz_wp = '';
		}
	}
	$now_site = function_exists( 'wp_date' ) && function_exists( 'wp_timezone' )
	? wp_date(
		get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
		time(),
		wp_timezone()
	)
	: '';

	$upcoming_windows      = ( class_exists( 'SERVANTLY_SI_Live_Detector' ) )
	? SERVANTLY_SI_Live_Detector::get_upcoming_live_windows( $opts, 14 )
	: array();
	$last_live_probe       = ( class_exists( 'SERVANTLY_SI_Live_Detector' ) )
	? SERVANTLY_SI_Live_Detector::get_last_live_probe()
	: null;
	$win_min               = ( class_exists( 'SERVANTLY_SI_Live_Detector' ) )
	? SERVANTLY_SI_Live_Detector::get_live_window_minutes( $opts )
	: array(
		'before'  => $lc_before,
		'service' => $lc_service,
		'after'   => $lc_after,
	);
	$window_tight_warnings = array();
	if ( $lc_before < 5 ) {
		$window_tight_warnings[] = __( '“Minutes before start” is quite small. Consider at least 5–15 so checks begin before an early stream.', 'servantly-sermon-importer' );
	}
	if ( $lc_after < 15 ) {
		$window_tight_warnings[] = __( '“Minutes after service length” is small. Long closings or API lag can miss the very end—20–45 is common.', 'servantly-sermon-importer' );
	}
	if ( $lc_service < 45 ) {
		$window_tight_warnings[] = __( '“Typical service length” looks short. If services often run longer, the live window may end before you go offline.', 'servantly-sermon-importer' );
	}

	$days = array(
		0 => __( 'Sunday', 'servantly-sermon-importer' ),
		1 => __( 'Monday', 'servantly-sermon-importer' ),
		2 => __( 'Tuesday', 'servantly-sermon-importer' ),
		3 => __( 'Wednesday', 'servantly-sermon-importer' ),
		4 => __( 'Thursday', 'servantly-sermon-importer' ),
		5 => __( 'Friday', 'servantly-sermon-importer' ),
		6 => __( 'Saturday', 'servantly-sermon-importer' ),
	);
	?>
<form method="post" action="options.php">
	<?php settings_fields( 'servantly_si_settings' ); ?>
	<input type="hidden" name="servantly_si_options[_service_times_submit]" value="1">

	<h2><?php esc_html_e( 'Service Times', 'servantly-sermon-importer' ); ?></h2>
	<p>
		<?php
		esc_html_e( 'Add your weekly service times here. The shortcode will count down to the next one and can switch to a live banner when the stream is live.', 'servantly-sermon-importer' );
		?>
	</p>

	<?php if ( '' !== $tz_wp || '' !== $now_site ) : ?>
	<div class="notice notice-info inline" style="max-width:680px;padding:10px 14px;margin:12px 0;">
		<p style="margin:0 0 6px;">
			<strong><?php esc_html_e( 'Site clock (WordPress)', 'servantly-sermon-importer' ); ?></strong>
		</p>
		<ul style="margin:0 0 8px 1.2em;list-style:disc;">
			<?php if ( '' !== $tz_wp ) : ?>
				<li>
					<?php esc_html_e( 'Timezone:', 'servantly-sermon-importer' ); ?>
					<code><?php echo esc_html( $tz_wp ); ?></code>
				</li>
			<?php endif; ?>
			<?php if ( '' !== $now_site ) : ?>
				<li>
					<?php esc_html_e( 'Current date and time:', 'servantly-sermon-importer' ); ?>
					<strong><?php echo esc_html( $now_site ); ?></strong>
				</li>
			<?php endif; ?>
		</ul>
		<p class="description" style="margin:0;">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: link to Settings > General */
					__( 'Service times and live-check windows use this clock. If it ever looks wrong, confirm under %s.', 'servantly-sermon-importer' ),
					'<a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Settings → General', 'servantly-sermon-importer' ) . '</a>'
				),
				array(
					'a' => array( 'href' => array() ),
				)
			);
			?>
		</p>
	</div>
	<?php endif; ?>

	<table class="widefat striped" id="servantly-st-table" style="max-width:680px;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Label', 'servantly-sermon-importer' ); ?></th>
				<th><?php esc_html_e( 'Day', 'servantly-sermon-importer' ); ?></th>
				<th><?php esc_html_e( 'Time', 'servantly-sermon-importer' ); ?></th>
				<th><?php esc_html_e( 'Remove', 'servantly-sermon-importer' ); ?></th>
			</tr>
		</thead>
		<tbody id="servantly-st-rows">
		<?php if ( ! empty( $service_times ) ) : ?>
			<?php foreach ( $service_times as $i => $st ) : ?>
				<?php
				$st_day   = (int) ( $st['day'] ?? 0 );
				$st_time  = sanitize_text_field( $st['time'] ?? '09:00' );
				$st_label = sanitize_text_field( $st['label'] ?? '' );
				?>
			<tr class="servantly-st-row">
				<td>
					<input
						type="text"
						name="servantly_si_options[service_times][<?php echo (int) $i; ?>][label]"
						value="<?php echo esc_attr( $st_label ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. Sunday Morning', 'servantly-sermon-importer' ); ?>"
						style="width:100%;"
					>
				</td>
				<td>
					<select name="servantly_si_options[service_times][<?php echo (int) $i; ?>][day]" style="width:100%;">
						<?php foreach ( $days as $val => $label ) : ?>
							<option value="<?php echo (int) $val; ?>" <?php selected( $st_day, $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
				<td>
					<input
						type="time"
						name="servantly_si_options[service_times][<?php echo (int) $i; ?>][time]"
						value="<?php echo esc_attr( $st_time ); ?>"
						style="width:100%;"
					>
				</td>
				<td style="text-align:center;">
					<button type="button" class="button servantly-st-remove" style="color:#b32d2e;">&times;</button>
				</td>
			</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<p style="margin-top:10px;">
		<button type="button" class="button" id="servantly-st-add">
			<?php esc_html_e( '+ Add Service Time', 'servantly-sermon-importer' ); ?>
		</button>
	</p>

	<hr style="margin:2em 0;">

	<h2><?php esc_html_e( 'YouTube live detection window', 'servantly-sermon-importer' ); ?></h2>
	<p class="description" style="max-width:680px;">
		<?php
		esc_html_e( 'The site only calls the YouTube API to see if you are live during a window around each service time above (site timezone). Before: how many minutes before the listed start to begin checking. Service length: how long you expect the meeting to run. After: extra minutes after that for late endings or API lag.', 'servantly-sermon-importer' );
		?>
	</p>
	<table class="form-table" role="presentation" style="max-width:680px;">
		<tr>
			<th scope="row"><label for="ccla_lc_before"><?php esc_html_e( 'Minutes before start', 'servantly-sermon-importer' ); ?></label></th>
			<td>
				<input type="number" min="0" max="720" step="1" id="ccla_lc_before" name="servantly_si_options[live_check_before_minutes]" value="<?php echo esc_attr( (string) $lc_before ); ?>" class="small-text" />
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="ccla_lc_service"><?php esc_html_e( 'Typical service length (minutes)', 'servantly-sermon-importer' ); ?></label></th>
			<td>
				<input type="number" min="1" max="720" step="1" id="ccla_lc_service" name="servantly_si_options[live_check_service_length_minutes]" value="<?php echo esc_attr( (string) $lc_service ); ?>" class="small-text" />
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="ccla_lc_after"><?php esc_html_e( 'Minutes after service length', 'servantly-sermon-importer' ); ?></label></th>
			<td>
				<input type="number" min="0" max="720" step="1" id="ccla_lc_after" name="servantly_si_options[live_check_after_minutes]" value="<?php echo esc_attr( (string) $lc_after ); ?>" class="small-text" />
				<p class="description">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: minutes before start, 2: minutes after start (service length + after buffer) */
							__( 'Each listing: checks from %1$d minutes before that start until %2$d minutes after that start (service length + “after”). Defaults match a 9:30 AM row from 9:15 AM through 11:30 AM.', 'servantly-sermon-importer' ),
							(int) $lc_before,
							(int) ( $lc_service + $lc_after )
						)
					);
					?>
				</p>
			</td>
		</tr>
	</table>

	<?php if ( ! empty( $window_tight_warnings ) ) : ?>
	<div class="notice notice-warning inline" style="max-width:820px;padding:10px 14px;margin:16px 0;">
		<p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Live window may be tight', 'servantly-sermon-importer' ); ?></strong></p>
		<ul style="margin:0 0 0 1.2em;">
			<?php foreach ( $window_tight_warnings as $wmsg ) : ?>
				<li><?php echo esc_html( $wmsg ); ?></li>
			<?php endforeach; ?>
		</ul>
		<p class="description" style="margin:8px 0 0;">
			<?php
			printf(
				/* translators: %d: total minutes (before + service + after) */
				esc_html__( 'Current total span per service: about %d minutes from first possible check to last.', 'servantly-sermon-importer' ),
				(int) ( $win_min['before'] + $win_min['service'] + $win_min['after'] )
			);
			?>
		</p>
	</div>
	<?php endif; ?>

	<h2 style="margin-top:1.75em;"><?php esc_html_e( 'When YouTube live checks run', 'servantly-sermon-importer' ); ?></h2>
	<p class="description" style="max-width:820px;">
		<?php
		esc_html_e( 'These windows are computed from your service rows and the three numbers above. Outside them, the site does not call YouTube for live status.', 'servantly-sermon-importer' );
		?>
	</p>
	<?php if ( empty( $service_times ) ) : ?>
		<p class="description"><?php esc_html_e( 'Add at least one service time to see a preview.', 'servantly-sermon-importer' ); ?></p>
	<?php elseif ( empty( $upcoming_windows ) ) : ?>
		<p class="description"><?php esc_html_e( 'No valid windows in the next few weeks—check that each row has a day and a time.', 'servantly-sermon-importer' ); ?></p>
	<?php else : ?>
		<table class="widefat striped" style="max-width:820px;margin-top:8px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Service', 'servantly-sermon-importer' ); ?></th>
					<th><?php esc_html_e( 'Checks active (site time)', 'servantly-sermon-importer' ); ?></th>
					<th style="width:100px;"><?php esc_html_e( 'Status', 'servantly-sermon-importer' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $upcoming_windows as $uw ) : ?>
				<tr>
					<td><?php echo esc_html( $uw['label'] ); ?></td>
					<td>
						<?php
						echo esc_html( $uw['start_local'] );
						echo ' — ';
						echo esc_html( $uw['end_local'] );
						?>
					</td>
					<td>
						<?php if ( ! empty( $uw['in_window'] ) ) : ?>
							<strong style="color:#2e7d32;"><?php esc_html_e( 'Now', 'servantly-sermon-importer' ); ?></strong>
						<?php else : ?>
							<?php esc_html_e( 'Scheduled', 'servantly-sermon-importer' ); ?>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2 style="margin-top:1.75em;"><?php esc_html_e( 'Last YouTube live probe', 'servantly-sermon-importer' ); ?></h2>
	<p class="description" style="max-width:820px;">
		<?php
		esc_html_e( 'Updated whenever the site actually calls YouTube during a live-check window (not on every page view—cached checks do not appear here).', 'servantly-sermon-importer' );
		?>
	</p>
	<?php if ( empty( $last_live_probe ) ) : ?>
		<p class="description"><?php esc_html_e( 'No probe recorded yet—nothing has triggered a fresh API check inside a window, or the channel ID is not UC…', 'servantly-sermon-importer' ); ?></p>
	<?php else : ?>
		<table class="widefat" style="max-width:820px;margin-top:8px;">
			<tbody>
				<tr><th style="width:160px;text-align:left;padding:8px;"><?php esc_html_e( 'Time (site)', 'servantly-sermon-importer' ); ?></th><td style="padding:8px;"><?php echo esc_html( (string) ( $last_live_probe['at_local'] ?? '' ) ); ?></td></tr>
				<tr><th style="text-align:left;padding:8px;"><?php esc_html_e( 'Result', 'servantly-sermon-importer' ); ?></th><td style="padding:8px;">
					<?php
					$ok  = ! empty( $last_live_probe['ok'] );
					$det = (string) ( $last_live_probe['detail'] ?? '' );
					if ( $ok && 'live' === $det ) {
						esc_html_e( 'Live (stream detected)', 'servantly-sermon-importer' );
						if ( ! empty( $last_live_probe['video_id'] ) ) {
							echo ' — <code>' . esc_html( (string) $last_live_probe['video_id'] ) . '</code>';
						}
					} elseif ( $ok ) {
						esc_html_e( 'OK — not live', 'servantly-sermon-importer' );
					} else {
						esc_html_e( 'Error / incomplete', 'servantly-sermon-importer' );
					}
					?>
				</td></tr>
				<tr><th style="text-align:left;padding:8px;"><?php esc_html_e( 'Step', 'servantly-sermon-importer' ); ?></th><td style="padding:8px;"><code><?php echo esc_html( (string) ( $last_live_probe['phase'] ?? '' ) ); ?></code></td></tr>
				<tr><th style="text-align:left;padding:8px;"><?php esc_html_e( 'Detail', 'servantly-sermon-importer' ); ?></th><td style="padding:8px;"><?php echo esc_html( (string) ( $last_live_probe['message'] ?? '' ) ); ?></td></tr>
				<?php if ( array_key_exists( 'http', $last_live_probe ) ) : ?>
				<tr><th style="text-align:left;padding:8px;"><?php esc_html_e( 'HTTP', 'servantly-sermon-importer' ); ?></th><td style="padding:8px;"><?php echo (int) $last_live_probe['http']; ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		<p style="margin-top:10px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=servantly-sermon-importer&tab=api_log' ) ); ?>" class="button button-secondary">
				<?php esc_html_e( 'Open API log', 'servantly-sermon-importer' ); ?>
			</a>
		</p>
	<?php endif; ?>

	<?php submit_button( __( 'Save changes', 'servantly-sermon-importer' ) ); ?>
</form>
	<?php
}
