<?php
/**
 * Template Name: Sermon Archive
 *
 * Full-width sermon archive with hero, recent strip, filter bar, and AJAX results.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Sermon Archive page template.
 */
function servantly_si_render_page_sermons_template(): void {
	get_header();

	$_si_opts                = get_option( 'servantly_si_options', array() );
	$_si_load_more_label     = ! empty( $_si_opts['load_more_label'] )
		? (string) $_si_opts['load_more_label']
		: __( 'Load More Sermons', 'servantly-sermon-importer' );
	$_si_hero_eyebrow        = ! empty( $_si_opts['hero_label'] )
		? (string) $_si_opts['hero_label']
		: __( 'The Message', 'servantly-sermon-importer' );
	$_si_details_label       = ! empty( $_si_opts['sermon_details_label'] )
		? (string) $_si_opts['sermon_details_label']
		: __( 'Sermon Details', 'servantly-sermon-importer' );
	$_si_most_recent_heading = ! empty( $_si_opts['most_recent_heading'] )
		? (string) $_si_opts['most_recent_heading']
		: __( 'Most Recent Sermons', 'servantly-sermon-importer' );
	$_si_library_heading     = ! empty( $_si_opts['library_heading'] )
		? (string) $_si_opts['library_heading']
		: __( 'Teaching Library', 'servantly-sermon-importer' );
	$_si_sort_name_label     = ! empty( $_si_opts['sort_name_label'] )
		? (string) $_si_opts['sort_name_label']
		: __( 'Sermon Name (A–Z)', 'servantly-sermon-importer' );
	$_si_no_results_label    = ! empty( $_si_opts['no_results_label'] )
		? (string) $_si_opts['no_results_label']
		: __( 'No sermons found. Try adjusting your filters.', 'servantly-sermon-importer' );

	// Fetch the latest sermon for the hero.
	$hero_query = new WP_Query(
		servantly_si_merge_vertical_meta_query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'category_name'  => 'sermons',
				'orderby'        => 'date',
				'order'          => 'DESC',
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'     => '_sermon_hidden',
						'compare' => 'NOT EXISTS',
					),
				),
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		)
	);

	$hero_post      = $hero_query->have_posts() ? $hero_query->posts[0] : null;
	$hero_thumbnail = $hero_post ? esc_url( (string) get_post_meta( $hero_post->ID, 'sermon_thumbnail', true ) ) : '';
	$hero_scripture = $hero_post ? esc_html( (string) get_post_meta( $hero_post->ID, 'sermon_scripture', true ) ) : '';
	$hero_youtube   = $hero_post ? esc_url( (string) get_post_meta( $hero_post->ID, 'sermon_youtube_url', true ) ) : '';

	$hero_speaker_terms = $hero_post ? wp_get_post_terms( $hero_post->ID, 'servantly_si_sermon_speaker', array( 'fields' => 'names' ) ) : array();
	$hero_speaker       = ! is_wp_error( $hero_speaker_terms ) && ! empty( $hero_speaker_terms ) ? esc_html( $hero_speaker_terms[0] ) : '';

	// Archive layout: grid (default), magazine, or list.
	$_si_archive_layout = isset( $_si_opts['archive_layout'] ) ? sanitize_key( $_si_opts['archive_layout'] ) : 'grid';
	if ( ! in_array( $_si_archive_layout, array( 'grid', 'magazine', 'list' ), true ) ) {
		$_si_archive_layout = 'grid';
	}

	// Fetch 8 most recent sermons for the recent strip.
	$recent_query = new WP_Query(
		servantly_si_merge_vertical_meta_query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 8,
				'category_name'  => 'sermons',
				'orderby'        => 'date',
				'order'          => 'DESC',
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'     => array(
					array(
						'key'     => '_sermon_hidden',
						'compare' => 'NOT EXISTS',
					),
				),
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		)
	);
	?>

<div class="servantly-sermons-page servantly-sermons-page--<?php echo esc_attr( $_si_archive_layout ); ?>">

	<?php if ( $hero_post ) : ?>
	<!-- ═══════════════════════════════ HERO ══════════════════════════════ -->
	<section
		class="servantly-hero"
		style="<?php echo $hero_thumbnail ? 'background-image: url(' . esc_url( $hero_thumbnail ) . ');' : ''; ?>"
		aria-label="<?php esc_attr_e( 'Latest sermon', 'servantly-sermon-importer' ); ?>"
	>
		<div class="servantly-hero__overlay"></div>
		<div class="servantly-hero__content">
			<p class="servantly-hero__eyebrow"><?php echo esc_html( $_si_hero_eyebrow ); ?></p>
			<?php if ( $hero_scripture ) : ?>
				<p class="servantly-hero__scripture"><?php echo esc_html( $hero_scripture ); ?></p>
			<?php endif; ?>
			<h1 class="servantly-hero__title">
				<a href="<?php echo esc_url( get_permalink( $hero_post ) ); ?>">
					<?php echo esc_html( get_the_title( $hero_post ) ); ?>
				</a>
			</h1>
			<?php if ( $hero_speaker ) : ?>
				<p class="servantly-hero__speaker"><?php echo esc_html( $hero_speaker ); ?></p>
			<?php endif; ?>
			<div class="servantly-hero__actions">
				<?php if ( $hero_youtube ) : ?>
					<a
						href="<?php echo esc_url( $hero_youtube ); ?>"
						class="servantly-btn servantly-btn--primary"
						target="_blank"
						rel="noopener noreferrer"
					>
						<svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M8 5v14l11-7z"/></svg>
						<?php esc_html_e( 'Watch Now', 'servantly-sermon-importer' ); ?>
					</a>
				<?php endif; ?>
				<a href="<?php echo esc_url( get_permalink( $hero_post ) ); ?>" class="servantly-btn servantly-btn--outline">
					<?php echo esc_html( $_si_details_label ); ?>
				</a>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<!-- ══════════════════════════ RECENT STRIP ═══════════════════════════ -->
	<?php if ( $recent_query->have_posts() ) : ?>
	<section class="servantly-recent" aria-label="<?php esc_attr_e( 'Most recent sermons', 'servantly-sermon-importer' ); ?>">
		<div class="servantly-recent__inner">
			<h2 class="servantly-recent__heading"><?php echo esc_html( $_si_most_recent_heading ); ?></h2>
			<div class="servantly-recent__track">
				<?php
				foreach ( $recent_query->posts as $recent_post ) {
					$r_thumb     = esc_url( servantly_si_card_thumbnail( (string) get_post_meta( $recent_post->ID, 'sermon_thumbnail', true ) ) );
					$r_scripture = esc_html( (string) get_post_meta( $recent_post->ID, 'sermon_scripture', true ) );
					$r_duration  = servantly_si_duration_label_for_post( $recent_post->ID );
					$r_spk       = wp_get_post_terms( $recent_post->ID, 'servantly_si_sermon_speaker', array( 'fields' => 'names' ) );
					$r_ser       = wp_get_post_terms( $recent_post->ID, 'servantly_si_sermon_series', array( 'fields' => 'names' ) );
					$r_speaker   = ! is_wp_error( $r_spk ) && ! empty( $r_spk ) ? esc_html( $r_spk[0] ) : '';
					$r_series    = ! is_wp_error( $r_ser ) && ! empty( $r_ser ) ? esc_html( $r_ser[0] ) : '';
					?>
					<a class="servantly-card servantly-card--compact" href="<?php echo esc_url( get_permalink( $recent_post ) ); ?>">
						<div class="servantly-card__thumb" style="<?php echo $r_thumb ? 'background-image:url(' . esc_url( $r_thumb ) . ')' : ''; ?>">
							<span class="servantly-card__play" aria-hidden="true"><svg viewBox="0 0 60 60" width="48" height="48" xmlns="http://www.w3.org/2000/svg"><circle cx="30" cy="30" r="29" fill="rgba(0,0,0,0.55)" stroke="rgba(255,255,255,0.85)" stroke-width="2"/><polygon points="24,18 24,42 45,30" fill="white"/></svg></span>
						</div>
						<div class="servantly-card__body">
							<?php if ( $r_scripture ) : ?>
								<p class="servantly-card__scripture"><?php echo esc_html( $r_scripture ); ?></p>
							<?php endif; ?>
							<h3 class="servantly-card__title"><?php echo esc_html( get_the_title( $recent_post ) ); ?></h3>
							<p class="servantly-card__meta">
								<?php if ( $r_series ) : ?>
									<span class="servantly-card__series"><?php echo esc_html( $r_series ); ?></span>
								<?php endif; ?>
								<?php if ( $r_speaker ) : ?>
									<span class="servantly-card__speaker"><?php echo esc_html( $r_speaker ); ?></span>
								<?php endif; ?>
								<span class="servantly-card__date"><?php echo esc_html( get_the_date( 'm/d/Y', $recent_post ) ); ?></span>
								<?php if ( '' !== $r_duration ) : ?>
									<span class="servantly-card__duration"><?php echo esc_html( $r_duration ); ?></span>
								<?php endif; ?>
							</p>
						</div>
					</a>
					<?php
				}
				?>
			</div>
		</div>
	</section>
	<?php endif; ?>

	<!-- ══════════════════════════ TEACHING LIBRARY ═══════════════════════ -->
	<section class="servantly-library" aria-label="<?php esc_attr_e( 'Teaching library', 'servantly-sermon-importer' ); ?>">
		<div class="servantly-library__inner">
			<h2 class="servantly-library__heading"><?php echo esc_html( $_si_library_heading ); ?></h2>

			<!-- Filter bar -->
			<div class="servantly-filters" role="search" aria-label="<?php esc_attr_e( 'Filter sermons', 'servantly-sermon-importer' ); ?>">
				<select id="servantly-filter-speaker" class="servantly-filter__select" aria-label="<?php esc_attr_e( 'Filter by speaker', 'servantly-sermon-importer' ); ?>">
					<option value=""><?php esc_html_e( 'All Speakers', 'servantly-sermon-importer' ); ?></option>
				</select>

				<select id="servantly-filter-book" class="servantly-filter__select" aria-label="<?php esc_attr_e( 'Filter by book', 'servantly-sermon-importer' ); ?>">
					<option value=""><?php esc_html_e( 'All Books', 'servantly-sermon-importer' ); ?></option>
				</select>

				<select id="servantly-filter-series" class="servantly-filter__select" aria-label="<?php esc_attr_e( 'Filter by series', 'servantly-sermon-importer' ); ?>">
					<option value=""><?php esc_html_e( 'All Series', 'servantly-sermon-importer' ); ?></option>
				</select>

				<select id="servantly-filter-year" class="servantly-filter__select" aria-label="<?php esc_attr_e( 'Filter by year', 'servantly-sermon-importer' ); ?>">
					<option value=""><?php esc_html_e( 'All Years', 'servantly-sermon-importer' ); ?></option>
				</select>

				<select id="servantly-filter-sort" class="servantly-filter__select servantly-filter__select--sort" aria-label="<?php esc_attr_e( 'Sort sermons', 'servantly-sermon-importer' ); ?>">
					<option value="date_desc"><?php esc_html_e( 'Date (Newest First)', 'servantly-sermon-importer' ); ?></option>
					<option value="date_asc"><?php esc_html_e( 'Date (Oldest First)', 'servantly-sermon-importer' ); ?></option>
					<option value="title_asc"><?php echo esc_html( $_si_sort_name_label ); ?></option>
				</select>
			</div>

			<!-- Results -->
			<div id="servantly-results" class="servantly-grid" aria-live="polite" aria-busy="false">
				<div class="servantly-loading" aria-label="<?php esc_attr_e( 'Loading sermons…', 'servantly-sermon-importer' ); ?>">
					<span class="servantly-spinner"></span>
				</div>
			</div>

			<!-- Load more -->
			<div class="servantly-loadmore-wrap">
				<button id="servantly-load-more" class="servantly-btn servantly-btn--outline" hidden>
					<?php echo esc_html( $_si_load_more_label ); ?>
				</button>
				<p id="servantly-no-results" class="servantly-no-results" hidden>
					<?php echo esc_html( $_si_no_results_label ); ?>
				</p>
			</div>
		</div>
	</section>

</div><!-- .servantly-sermons-page -->

	<?php get_footer(); ?>
	<?php
}

servantly_si_render_page_sermons_template();
