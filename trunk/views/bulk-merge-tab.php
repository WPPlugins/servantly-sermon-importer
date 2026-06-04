<?php
/**
 * Bulk & titles tab: merge duplicate taxonomy terms + optional YouTube title delimiter mapping.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the Bulk & titles tab.
 *
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */
function servantly_si_render_bulk_merge_tab( SERVANTLY_SI_Admin $admin ): void {
	$notice = isset( $GLOBALS['servantly_si_bulk_merge_notice'] ) && is_array( $GLOBALS['servantly_si_bulk_merge_notice'] )
		? $GLOBALS['servantly_si_bulk_merge_notice']
		: null;

	$opts     = $admin->get_options();
	$tm_on    = ! empty( $opts['title_map_enabled'] ) && '1' === (string) $opts['title_map_enabled'];
	$tm_del   = isset( $opts['title_map_delimiter'] ) ? sanitize_key( (string) $opts['title_map_delimiter'] ) : 'pipe';
	$tm_cust  = isset( $opts['title_map_custom_delimiter'] ) ? (string) $opts['title_map_custom_delimiter'] : '';
	$tm_n     = isset( $opts['title_map_segment_count'] ) ? min( 8, max( 2, absint( $opts['title_map_segment_count'] ) ) ) : 4;
	$tm_slots = isset( $opts['title_map_slots'] ) && is_array( $opts['title_map_slots'] ) ? $opts['title_map_slots'] : array();

	$tax_labels = array(
		'servantly_si_sermon_speaker' => __( 'Speaker', 'servantly-sermon-importer' ),
		'servantly_si_sermon_book'    => __( 'Bible book', 'servantly-sermon-importer' ),
		'servantly_si_sermon_series'  => __( 'Series', 'servantly-sermon-importer' ),
	);

	$slot_choices = array(
		'ignore'       => __( '— Ignore —', 'servantly-sermon-importer' ),
		'sermon_title' => __( 'Sermon title (post title)', 'servantly-sermon-importer' ),
		'scripture'    => __( 'Scripture reference', 'servantly-sermon-importer' ),
		'speaker'      => __( 'Speaker', 'servantly-sermon-importer' ),
		'series'       => __( 'Series', 'servantly-sermon-importer' ),
		'book'         => __( 'Bible book (explicit segment)', 'servantly-sermon-importer' ),
	);
	?>

	<p class="description" style="max-width:860px;margin-top:0;">
		<?php
		esc_html_e( 'Two tools on one screen: merge inconsistent taxonomy labels on existing posts, and optionally teach the importer how to split your church’s YouTube titles so new imports land in the right fields without manual fixes.', 'servantly-sermon-importer' );
		?>
	</p>

	<hr style="margin:28px 0;">

	<h2 style="margin-top:0;"><?php esc_html_e( 'Tool 1: Merge duplicate terms', 'servantly-sermon-importer' ); ?></h2>
	<p class="description" style="max-width:720px;">
		<?php
		esc_html_e( 'Fix inconsistent spellings by merging taxonomy terms on sermon posts. Each line maps one existing term name to the canonical name you want. Lines starting with # are ignored.', 'servantly-sermon-importer' );
		?>
	</p>

	<?php if ( $notice ) : ?>
		<?php
		$cls = ! empty( $notice['pairs_applied'] ) ? 'notice-success' : 'notice-warning';
		?>
		<div class="notice <?php echo esc_attr( $cls ); ?> inline" style="max-width:820px;padding:10px 14px;margin:16px 0;">
			<p><strong><?php esc_html_e( 'Merge finished', 'servantly-sermon-importer' ); ?></strong></p>
			<ul style="margin-left:1.2em;">
				<li>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: taxonomy label */
							__( 'Taxonomy: %s', 'servantly-sermon-importer' ),
							isset( $tax_labels[ $notice['taxonomy'] ] ) ? $tax_labels[ $notice['taxonomy'] ] : $notice['taxonomy']
						)
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %d: number of merge lines applied */
						esc_html__( 'Merge lines applied: %d', 'servantly-sermon-importer' ),
						(int) ( $notice['pairs_applied'] ?? 0 )
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %d: number of post updates */
						esc_html__( 'Post updates performed: %d', 'servantly-sermon-importer' ),
						(int) ( $notice['posts_updated'] ?? 0 )
					);
					?>
				</li>
				<?php if ( ! empty( $notice['removed_terms'] ) && is_array( $notice['removed_terms'] ) ) : ?>
					<li>
						<?php esc_html_e( 'Removed empty duplicate terms:', 'servantly-sermon-importer' ); ?>
						<code><?php echo esc_html( implode( ', ', array_map( 'strval', $notice['removed_terms'] ) ) ); ?></code>
					</li>
				<?php endif; ?>
			</ul>
			<?php if ( ! empty( $notice['warnings'] ) && is_array( $notice['warnings'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Notes', 'servantly-sermon-importer' ); ?></strong></p>
				<ul style="margin-left:1.2em;">
					<?php foreach ( $notice['warnings'] as $w ) : ?>
						<li><?php echo esc_html( (string) $w ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<form
		method="post"
		action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
		style="max-width:820px;margin-top:16px;"
		onsubmit="return window.confirm(<?php echo wp_json_encode( __( 'This will change taxonomy assignments on live sermon posts. Continue?', 'servantly-sermon-importer' ) ); ?>);"
	>
		<input type="hidden" name="action" value="servantly_si_bulk_tax_merge" />
		<?php wp_nonce_field( 'servantly_si_bulk_tax_merge' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="servantly_si_bulk_taxonomy"><?php esc_html_e( 'Field', 'servantly-sermon-importer' ); ?></label></th>
				<td>
					<select name="servantly_si_bulk_taxonomy" id="servantly_si_bulk_taxonomy">
						<option value="servantly_si_sermon_speaker"><?php echo esc_html( $tax_labels['servantly_si_sermon_speaker'] ); ?></option>
						<option value="servantly_si_sermon_book"><?php echo esc_html( $tax_labels['servantly_si_sermon_book'] ); ?></option>
						<option value="servantly_si_sermon_series"><?php echo esc_html( $tax_labels['servantly_si_sermon_series'] ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Speaker is selected by default when you open this tab.', 'servantly-sermon-importer' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="servantly_si_bulk_merge_map"><?php esc_html_e( 'Merge map', 'servantly-sermon-importer' ); ?></label></th>
				<td>
					<textarea name="servantly_si_bulk_merge_map" id="servantly_si_bulk_merge_map" rows="10" class="large-text code" placeholder="Pastor Jon => Pastor John&#10;Jon Smith | John Smith"></textarea>
					<p class="description">
						<?php
						esc_html_e( 'One mapping per line. Separator can be => or | or a tab. Example: Wrong spelling => Correct spelling', 'servantly-sermon-importer' );
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'After updating', 'servantly-sermon-importer' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="servantly_si_bulk_lock_after" value="1" checked />
						<?php esc_html_e( 'Lock each updated sermon so a future import does not overwrite taxonomy fields', 'servantly-sermon-importer' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Run merge', 'servantly-sermon-importer' ) ); ?>
	</form>

	<hr style="margin:36px 0;">

	<h2><?php esc_html_e( 'Tool 3: Fix exact-duplicate terms', 'servantly-sermon-importer' ); ?></h2>
	<p class="description" style="max-width:720px;">
		<?php
		esc_html_e( 'Scans all three sermon taxonomies for terms that share an identical name. When found, all duplicates are merged into the term with the most posts. Use this if the speaker (or book/series) dropdown on your sermon archive shows the same name twice.', 'servantly-sermon-importer' );
		?>
	</p>

	<?php
	// Collect duplicates across all three taxonomies for the live preview table.
	$dupe_taxonomies = array(
		'servantly_si_sermon_speaker' => __( 'Speaker', 'servantly-sermon-importer' ),
		'servantly_si_sermon_book'    => __( 'Bible book', 'servantly-sermon-importer' ),
		'servantly_si_sermon_series'  => __( 'Series', 'servantly-sermon-importer' ),
	);
	$all_dupes       = array();
	foreach ( $dupe_taxonomies as $tax_slug => $tax_label ) {
		foreach ( $admin->get_duplicate_terms( $tax_slug ) as $group ) {
			$group['tax_label'] = $tax_label;
			$all_dupes[]        = $group;
		}
	}

	// Show result notice if we just ran the merge.
	$dupes_notice = isset( $GLOBALS['servantly_si_fix_dupes_notice'] ) && is_array( $GLOBALS['servantly_si_fix_dupes_notice'] )
		? $GLOBALS['servantly_si_fix_dupes_notice']
		: null;
	?>

	<?php if ( $dupes_notice ) : ?>
		<div class="notice notice-success inline" style="max-width:820px;padding:10px 14px;margin:16px 0;">
			<p><strong><?php esc_html_e( 'Duplicate terms fixed', 'servantly-sermon-importer' ); ?></strong></p>
			<?php if ( empty( $dupes_notice['details'] ) ) : ?>
				<p><?php esc_html_e( 'No duplicates were found — everything was already clean.', 'servantly-sermon-importer' ); ?></p>
			<?php else : ?>
				<ul style="margin-left:1.2em;">
					<?php foreach ( $dupes_notice['details'] as $line ) : ?>
						<li><?php echo esc_html( (string) $line ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $all_dupes ) ) : ?>
		<table class="widefat striped" style="max-width:820px;margin:16px 0;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Field', 'servantly-sermon-importer' ); ?></th>
					<th><?php esc_html_e( 'Name (appears N times)', 'servantly-sermon-importer' ); ?></th>
					<th><?php esc_html_e( 'IDs / post counts', 'servantly-sermon-importer' ); ?></th>
					<th><?php esc_html_e( 'Action', 'servantly-sermon-importer' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $all_dupes as $group ) : ?>
					<tr>
						<td><?php echo esc_html( $group['tax_label'] ); ?></td>
						<td><strong><?php echo esc_html( $group['name'] ); ?></strong></td>
						<td>
							<?php
							$parts = array();
							foreach ( $group['counts'] as $tid => $cnt ) {
								$keep    = ( $tid === $group['canonical_id'] ) ? ' ✓' : '';
								$parts[] = sprintf( 'id %d (%d posts)%s', $tid, $cnt, $keep );
							}
							echo esc_html( implode( ' · ', $parts ) );
							?>
						</td>
						<td><?php esc_html_e( 'Will merge into ✓', 'servantly-sermon-importer' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<form
			method="post"
			action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			onsubmit="return window.confirm(<?php echo wp_json_encode( __( 'Merge all duplicate terms listed above into their canonical versions? This cannot be undone.', 'servantly-sermon-importer' ) ); ?>);"
		>
			<input type="hidden" name="action" value="servantly_si_fix_duplicate_terms" />
			<?php wp_nonce_field( 'servantly_si_fix_duplicate_terms' ); ?>
			<?php submit_button( __( 'Auto-merge all duplicates', 'servantly-sermon-importer' ), 'secondary' ); ?>
		</form>
	<?php else : ?>
		<p style="color:#3c763d;font-weight:600;">
			&#10003; <?php esc_html_e( 'No duplicate terms found — all three taxonomies are clean.', 'servantly-sermon-importer' ); ?>
		</p>
	<?php endif; ?>

	<hr style="margin:36px 0;">

	<h2><?php esc_html_e( 'Tool 2: YouTube title format (imports)', 'servantly-sermon-importer' ); ?></h2>
	<p class="description" style="max-width:820px;">
		<?php
		esc_html_e( 'If your channel uses a consistent separator in video titles (for example Title | John 3:16 | Pastor Name), enable this and map each part. The importer uses it only when the title splits into exactly the number of segments you configure — no empty parts. Otherwise it keeps using the built-in parser.', 'servantly-sermon-importer' );
		?>
	</p>

	<form method="post" action="options.php" style="max-width:860px;margin-top:16px;">
		<?php settings_fields( 'servantly_si_settings' ); ?>
		<input type="hidden" name="servantly_si_options[_bulk_title_map_save]" value="1" />

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Use custom split', 'servantly-sermon-importer' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="servantly_si_options[title_map_enabled]" value="1" <?php checked( $tm_on ); ?> />
						<?php esc_html_e( 'Split each new YouTube title on a delimiter and assign fields (see below)', 'servantly-sermon-importer' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ccla_tm_delim"><?php esc_html_e( 'Delimiter', 'servantly-sermon-importer' ); ?></label></th>
				<td>
					<select name="servantly_si_options[title_map_delimiter]" id="ccla_tm_delim">
						<option value="pipe" <?php selected( $tm_del, 'pipe' ); ?>><?php esc_html_e( 'Pipe (|)', 'servantly-sermon-importer' ); ?></option>
						<option value="comma" <?php selected( $tm_del, 'comma' ); ?>><?php esc_html_e( 'Comma (,)', 'servantly-sermon-importer' ); ?></option>
						<option value="semicolon" <?php selected( $tm_del, 'semicolon' ); ?>><?php esc_html_e( 'Semicolon (;)', 'servantly-sermon-importer' ); ?></option>
						<option value="tab" <?php selected( $tm_del, 'tab' ); ?>><?php esc_html_e( 'Tab', 'servantly-sermon-importer' ); ?></option>
						<option value="custom" <?php selected( $tm_del, 'custom' ); ?>><?php esc_html_e( 'Custom string', 'servantly-sermon-importer' ); ?></option>
					</select>
					<p style="margin-top:8px;">
						<label for="ccla_tm_custom_delim"><?php esc_html_e( 'Custom delimiter (max 20 characters)', 'servantly-sermon-importer' ); ?></label><br />
						<input type="text" class="regular-text" id="ccla_tm_custom_delim" name="servantly_si_options[title_map_custom_delimiter]" value="<?php echo esc_attr( $tm_cust ); ?>" maxlength="20" />
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ccla_tm_seg_count"><?php esc_html_e( 'Number of parts', 'servantly-sermon-importer' ); ?></label></th>
				<td>
					<select name="servantly_si_options[title_map_segment_count]" id="ccla_tm_seg_count">
						<?php for ( $k = 2; $k <= 8; $k++ ) : ?>
							<option value="<?php echo (int) $k; ?>" <?php selected( $tm_n, $k ); ?>><?php echo (int) $k; ?></option>
						<?php endfor; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Must match how many segments appear in each title after splitting (2–8).', 'servantly-sermon-importer' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Part → field', 'servantly-sermon-importer' ); ?></th>
				<td>
					<table class="widefat striped" style="max-width:640px;" id="ccla_tm_slots">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Part', 'servantly-sermon-importer' ); ?></th>
								<th><?php esc_html_e( 'Maps to', 'servantly-sermon-importer' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							for ( $i = 0; $i < $tm_n; $i++ ) {
								$cur = isset( $tm_slots[ $i ] ) ? sanitize_key( (string) $tm_slots[ $i ] ) : 'ignore';
								?>
								<tr>
									<td><strong><?php echo esc_html( (string) ( $i + 1 ) ); ?></strong></td>
									<td>
										<select name="servantly_si_options[title_map_slots][<?php echo (int) $i; ?>]">
											<?php foreach ( $slot_choices as $val => $label ) : ?>
												<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $cur, $val ); ?>><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
								<?php
							}
							?>
						</tbody>
					</table>
					<p class="description"><?php esc_html_e( 'Exactly one part should be the sermon title. If scripture is set but Bible book is not mapped, the book is guessed from the scripture text when possible.', 'servantly-sermon-importer' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ccla_tm_sample"><?php esc_html_e( 'Try a sample title', 'servantly-sermon-importer' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="ccla_tm_sample" placeholder="<?php esc_attr_e( 'Paste one real YouTube title', 'servantly-sermon-importer' ); ?>" />
					<p style="margin-top:8px;">
						<button type="button" class="button" id="ccla_tm_preview_btn"><?php esc_html_e( 'Preview parse', 'servantly-sermon-importer' ); ?></button>
					</p>
					<pre id="ccla_tm_preview_out" style="display:none;max-width:640px;overflow:auto;background:#1d2327;color:#f0f0f1;padding:12px;border-radius:4px;font-size:12px;margin-top:10px;"></pre>
				</td>
			</tr>
		</table>

	<?php submit_button( __( 'Save title mapping', 'servantly-sermon-importer' ) ); ?>
</form>
	<?php
}
