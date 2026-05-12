<?php
/**
 * Manage Sermons tab — inline-editable, sortable table of all sermon posts.
 *
 * $this (SERVANTLY_SI_Admin) is available from settings-page.php.
 *
 * @package Servantly_Sermon_Importer
 * @param SERVANTLY_SI_Admin $admin Admin instance (pass from settings shell).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the Manage Sermons tab (keeps variables off the global scope for PHPCS).
 *
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */
function servantly_si_render_manage_sermons_tab( SERVANTLY_SI_Admin $admin ): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only paging param.
	$current_page  = isset( $_GET['sermon_page'] ) ? max( 1, absint( $_GET['sermon_page'] ) ) : 1;
	$results       = $admin->get_manage_sermons( $current_page );
	$sermon_posts  = $results['posts'];
	$total_pages   = $results['pages'];
	$total_sermons = $results['total'];
	$ajax_nonce    = $admin->save_sermon_nonce();
	$all_speakers  = get_terms(
		array(
			'taxonomy'   => 'servantly_si_sermon_speaker',
			'hide_empty' => false,
		)
	);
	$all_books     = get_terms(
		array(
			'taxonomy'   => 'servantly_si_sermon_book',
			'hide_empty' => false,
		)
	);
	$all_series    = get_terms(
		array(
			'taxonomy'   => 'servantly_si_sermon_series',
			'hide_empty' => false,
		)
	);
	?>

<h2 style="margin-top:1.5em;">
	<?php
	printf(
		/* translators: %d: total sermon count */
		esc_html__( 'Manage Sermons (%d total)', 'servantly-sermon-importer' ),
		(int) $total_sermons
	);
	?>
</h2>

<p class="description">
	<?php esc_html_e( 'Edit any field and click Save. Saved sermons are "locked" — a future import will not overwrite your changes. Click any column header to sort.', 'servantly-sermon-importer' ); ?>
</p>

<div id="servantly-si-save-notice" style="display:none;" class="notice notice-success inline"><p></p></div>

	<?php if ( empty( $sermon_posts ) ) : ?>
	<p><?php esc_html_e( 'No sermons found. Run an import first.', 'servantly-sermon-importer' ); ?></p>
	<?php else : ?>

<div style="margin-bottom:10px;display:flex;align-items:center;gap:6px;">
	<span style="font-size:12px;color:#555;font-weight:600;"><?php esc_html_e( 'Filter:', 'servantly-sermon-importer' ); ?></span>
	<button type="button" class="button button-small servantly-si-lock-filter is-active" data-filter="all"><?php esc_html_e( 'All', 'servantly-sermon-importer' ); ?></button>
	<button type="button" class="button button-small servantly-si-lock-filter" data-filter="locked">&#128274; <?php esc_html_e( 'Locked', 'servantly-sermon-importer' ); ?></button>
	<button type="button" class="button button-small servantly-si-lock-filter" data-filter="unlocked">&#128275; <?php esc_html_e( 'Unlocked', 'servantly-sermon-importer' ); ?></button>
</div>

<table id="servantly-si-manage-table" class="widefat striped">
	<colgroup>
		<col class="col-thumb">
		<col class="col-title">
		<col class="col-speaker">
		<col class="col-book">
		<col class="col-series">
		<col class="col-scripture">
		<col class="col-tags">
		<col class="col-date">
		<col class="col-hide">
		<col class="col-action">
	</colgroup>
	<thead>
		<tr>
			<th data-col="0"><?php esc_html_e( 'Thumb', 'servantly-sermon-importer' ); ?></th>
			<th data-col="1"><span class="servantly-sort-icon"><?php esc_html_e( 'Title', 'servantly-sermon-importer' ); ?></span></th>
			<th data-col="2"><span class="servantly-sort-icon"><?php esc_html_e( 'Speaker', 'servantly-sermon-importer' ); ?></span></th>
			<th data-col="3"><span class="servantly-sort-icon"><?php esc_html_e( 'Book', 'servantly-sermon-importer' ); ?></span></th>
			<th data-col="4"><span class="servantly-sort-icon"><?php esc_html_e( 'Series', 'servantly-sermon-importer' ); ?></span></th>
			<th data-col="5"><?php esc_html_e( 'Scripture', 'servantly-sermon-importer' ); ?></th>
			<th data-col="6"><?php esc_html_e( 'Tags', 'servantly-sermon-importer' ); ?></th>
			<th data-col="7"><span class="servantly-sort-icon"><?php esc_html_e( 'Date', 'servantly-sermon-importer' ); ?></span></th>
			<th data-col="8" title="<?php esc_attr_e( 'Hide from public library', 'servantly-sermon-importer' ); ?>"><?php esc_html_e( 'Hide', 'servantly-sermon-importer' ); ?></th>
			<th data-col="9"><?php esc_html_e( 'Save', 'servantly-sermon-importer' ); ?></th>
		</tr>
	</thead>
	<tbody id="servantly-si-tbody">
		<?php
		foreach ( $sermon_posts as $sermon ) :
			$sermon_post_id = (int) $sermon->ID;
			$thumbnail      = get_post_meta( $sermon_post_id, 'sermon_thumbnail', true );
			$scripture      = get_post_meta( $sermon_post_id, 'sermon_scripture', true );
			$locked         = get_post_meta( $sermon_post_id, '_sermon_locked', true );
			$hidden         = get_post_meta( $sermon_post_id, '_sermon_hidden', true );
			$description    = get_post_meta( $sermon_post_id, 'sermon_description', true );

			$speaker_terms = wp_get_object_terms( $sermon_post_id, 'servantly_si_sermon_speaker', array( 'fields' => 'names' ) );
			$book_terms    = wp_get_object_terms( $sermon_post_id, 'servantly_si_sermon_book', array( 'fields' => 'names' ) );
			$series_terms  = wp_get_object_terms( $sermon_post_id, 'servantly_si_sermon_series', array( 'fields' => 'names' ) );
			$tag_objects   = wp_get_post_tags( $sermon_post_id, array( 'fields' => 'names' ) );

			$cur_speaker   = ! is_wp_error( $speaker_terms ) && ! empty( $speaker_terms ) ? $speaker_terms[0] : '';
			$cur_book      = ! is_wp_error( $book_terms ) && ! empty( $book_terms ) ? $book_terms[0] : '';
			$cur_series    = ! is_wp_error( $series_terms ) && ! empty( $series_terms ) ? $series_terms[0] : '';
			$cur_tags      = ! is_wp_error( $tag_objects ) && ! empty( $tag_objects )
						? implode( ', ', $tag_objects )
						: '';
			$post_date_iso = get_the_date( 'Y-m-d', $sermon_post_id );
			$post_date_fmt = get_the_date( 'M j, Y', $sermon_post_id );
			?>
	<tr data-post-id="<?php echo esc_attr( $sermon_post_id ); ?>">

	<!-- Thumb -->
	<td class="servantly-si-thumb" data-sort="">
		<div class="servantly-si-thumb-wrap" data-post-id="<?php echo esc_attr( $sermon_post_id ); ?>" title="<?php esc_attr_e( 'Click to change thumbnail', 'servantly-sermon-importer' ); ?>">
			<?php if ( $thumbnail ) : ?>
				<img src="<?php echo esc_url( $thumbnail ); ?>" alt="" loading="lazy">
			<?php else : ?>
				<span class="servantly-si-thumb-empty"><?php esc_html_e( 'None', 'servantly-sermon-importer' ); ?></span>
			<?php endif; ?>
			<div class="servantly-si-thumb-overlay">&#128247;</div>
		</div>
	</td>

		<!-- Title -->
		<td data-sort="<?php echo esc_attr( strtolower( $sermon->post_title ) ); ?>">
			<input
				type="text"
				class="servantly-si-field"
				data-field="title"
				value="<?php echo esc_attr( $sermon->post_title ); ?>"
			>
			<button
				type="button"
				class="servantly-si-lock-btn <?php echo $locked ? 'is-locked' : 'is-unlocked'; ?>"
				data-post-id="<?php echo esc_attr( $sermon_post_id ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'servantly_si_toggle_lock' ) ); ?>"
				title="<?php echo $locked ? esc_attr__( 'Locked — click to unlock', 'servantly-sermon-importer' ) : esc_attr__( 'Unlocked — click to lock', 'servantly-sermon-importer' ); ?>"
			><?php echo $locked ? '&#128274; ' . esc_html__( 'Locked', 'servantly-sermon-importer' ) : '&#128275; ' . esc_html__( 'Unlocked', 'servantly-sermon-importer' ); ?></button>
			<a class="servantly-si-edit-link" href="<?php echo esc_url( get_edit_post_link( $sermon_post_id ) ); ?>" target="_blank">
				<?php esc_html_e( 'Edit in WP ↗', 'servantly-sermon-importer' ); ?>
			</a>
		</td>

	<!-- Speaker -->
	<td data-sort="<?php echo esc_attr( strtolower( $cur_speaker ) ); ?>">
		<div class="servantly-si-ac-wrap">
			<input
				type="text"
				class="servantly-si-field servantly-si-ac-input"
				data-field="speaker"
				data-ac="speakers"
				autocomplete="off"
				value="<?php echo esc_attr( $cur_speaker ); ?>"
				placeholder="<?php esc_attr_e( 'Speaker', 'servantly-sermon-importer' ); ?>"
			>
			<ul class="servantly-si-ac-dropdown"></ul>
		</div>
	</td>

		<!-- Book -->
		<td data-sort="<?php echo esc_attr( strtolower( $cur_book ) ); ?>">
			<select class="servantly-si-field" data-field="book">
				<option value=""><?php esc_html_e( '— None —', 'servantly-sermon-importer' ); ?></option>
				<?php
				if ( ! is_wp_error( $all_books ) ) {
					foreach ( $all_books as $servantly_term ) {
						printf(
							'<option value="%s"%s>%s</option>',
							esc_attr( $servantly_term->name ),
							selected( $cur_book, $servantly_term->name, false ),
							esc_html( $servantly_term->name )
						);
					}
				}
				if ( $cur_book && ! in_array( $cur_book, wp_list_pluck( is_wp_error( $all_books ) ? array() : $all_books, 'name' ), true ) ) {
					printf(
						'<option value="%s" selected>%s</option>',
						esc_attr( $cur_book ),
						esc_html( $cur_book )
					);
				}
				?>
			</select>
		</td>

	<!-- Series -->
	<td data-sort="<?php echo esc_attr( strtolower( $cur_series ) ); ?>">
		<div class="servantly-si-ac-wrap">
			<input
				type="text"
				class="servantly-si-field servantly-si-ac-input"
				data-field="series"
				data-ac="series"
				autocomplete="off"
				value="<?php echo esc_attr( $cur_series ); ?>"
				placeholder="<?php esc_attr_e( 'Series', 'servantly-sermon-importer' ); ?>"
			>
			<ul class="servantly-si-ac-dropdown"></ul>
		</div>
	</td>

		<!-- Scripture -->
		<td data-sort="<?php echo esc_attr( strtolower( $scripture ) ); ?>">
			<input
				type="text"
				class="servantly-si-field"
				data-field="scripture"
				value="<?php echo esc_attr( $scripture ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. Romans 6:1', 'servantly-sermon-importer' ); ?>"
			>
		</td>

		<!-- Tags (post_tag) -->
		<td data-sort="<?php echo esc_attr( strtolower( $cur_tags ) ); ?>">
			<input
				type="text"
				class="servantly-si-field servantly-si-tag-input"
				data-field="post_tags"
				value="<?php echo esc_attr( $cur_tags ); ?>"
				placeholder="<?php esc_attr_e( 'tag one, tag two', 'servantly-sermon-importer' ); ?>"
			>
			<span class="servantly-si-tag-hint"><?php esc_html_e( 'comma-separated', 'servantly-sermon-importer' ); ?></span>
		</td>

		<!-- Date (editable) -->
		<td data-sort="<?php echo esc_attr( $post_date_iso ); ?>">
			<input
				type="date"
				class="servantly-si-field"
				data-field="post_date"
				value="<?php echo esc_attr( $post_date_iso ); ?>"
				style="width:100%;box-sizing:border-box;font-size:11px;"
			>
		</td>

		<!-- Hide from library -->
		<td class="servantly-si-hide-cell">
			<input
				type="checkbox"
				class="servantly-si-field servantly-si-hide-chk"
				data-field="hidden"
				id="servantly-hide-<?php echo esc_attr( $sermon_post_id ); ?>"
				<?php checked( $hidden, '1' ); ?>
			>
				<?php if ( $hidden ) : ?>
				<label for="servantly-hide-<?php echo esc_attr( $sermon_post_id ); ?>"><?php esc_html_e( 'Hidden', 'servantly-sermon-importer' ); ?></label>
			<?php endif; ?>
		</td>

		<!-- Save + description toggle -->
		<td>
			<button
				type="button"
				class="button button-primary servantly-si-save-btn"
				data-post-id="<?php echo esc_attr( $sermon_post_id ); ?>"
			><?php esc_html_e( 'Save', 'servantly-sermon-importer' ); ?></button>
			<button
				type="button"
				class="button servantly-si-desc-toggle"
				data-target="desc-<?php echo esc_attr( $sermon_post_id ); ?>"
				style="margin-top:4px;width:100%;font-size:11px!important;padding:2px 4px!important;height:auto!important;"
				title="<?php esc_attr_e( 'Edit description', 'servantly-sermon-importer' ); ?>"
			>Desc ▼</button>
		</td>

	</tr>

	<!-- Expandable description row -->
	<tr id="desc-<?php echo esc_attr( $sermon_post_id ); ?>" class="servantly-si-desc-row" style="display:none;" data-post-id="<?php echo esc_attr( $sermon_post_id ); ?>">
		<td colspan="10" style="padding:10px 8px;background:#f9f9f9;border-bottom:2px solid #ddd;">
			<label style="display:block;font-weight:600;font-size:12px;margin-bottom:4px;">
				<?php esc_html_e( 'Description (shown on sermon page below video):', 'servantly-sermon-importer' ); ?>
			</label>
			<textarea
				class="servantly-si-desc-textarea"
				rows="5"
				style="width:100%;box-sizing:border-box;font-size:12px;font-family:monospace;"
			><?php echo esc_textarea( $description ); ?></textarea>
			<button
				type="button"
				class="button button-primary servantly-si-desc-save-btn"
				data-post-id="<?php echo esc_attr( $sermon_post_id ); ?>"
				style="margin-top:6px;"
			><?php esc_html_e( 'Save Description', 'servantly-sermon-importer' ); ?></button>
			<span class="servantly-si-desc-status" style="margin-left:8px;font-size:12px;color:#2271b1;"></span>
		</td>
	</tr>

		<?php endforeach; ?>
	</tbody>
</table>


		<?php
		// Pagination.
		if ( $total_pages > 1 ) :
			$base_url = admin_url( 'admin.php?page=servantly-sermon-importer&tab=manage' );
			?>
	<div style="margin-top:16px;">
			<?php for ( $p = 1; $p <= $total_pages; $p++ ) : ?>
				<?php if ( $p === $current_page ) : ?>
				<strong style="display:inline-block;padding:4px 8px;background:#2271b1;color:#fff;border-radius:3px;margin:2px;"><?php echo esc_html( $p ); ?></strong>
			<?php else : ?>
				<a href="<?php echo esc_url( add_query_arg( 'sermon_page', $p, $base_url ) ); ?>"
					style="display:inline-block;padding:4px 8px;background:#f0f0f0;border-radius:3px;margin:2px;text-decoration:none;"
				><?php echo esc_html( $p ); ?></a>
			<?php endif; ?>
		<?php endfor; ?>
	</div>
			<?php
	endif;
		?>

	<?php endif; ?>
	<?php
}
