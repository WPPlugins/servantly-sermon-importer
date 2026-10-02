<?php
/**
 * [servantly_watch] shortcode — Watch Online page.
 *
 * When live: embeds the active YouTube stream with a LIVE badge and an optional
 * slide-out YouTube live chat (toggle on the player; loads on first open).
 * When offline: embeds the most recent sermon video.
 * Always shows a grid of recent messages below the player.
 * Clicking any thumbnail swaps it into the main player without a page reload.
 *
 * Usage: [servantly_watch]
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode handler for the Watch Online page.
 */
class SERVANTLY_SI_Watch {

	/** Shared transient key — same one used by SERVANTLY_SI_Shortcode and the REST endpoint. */
	const LIVE_TRANSIENT = 'servantly_si_live_status';

	/** Number of recent sermons to display in the grid below the player. */
	const GRID_COUNT = 6;

	/** Transient cache: post ID of a page (or post) that contains [servantly_watch]. */
	private const WATCH_PAGE_TRANSIENT = 'servantly_si_watch_page_id';

	/**
	 * Whether the Watch page may show the slide-out YouTube live chat (Settings).
	 *
	 * @param array<string, mixed> $opts Plugin options from get_option( 'servantly_si_options' ).
	 */
	public static function is_watch_live_chat_enabled( array $opts ): bool {
		return ! isset( $opts['watch_live_chat_enabled'] ) || '1' === (string) $opts['watch_live_chat_enabled'];
	}

	/**
	 * Register the shortcode and enqueue hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'servantly_watch', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'save_post', array( __CLASS__, 'invalidate_watch_page_cache' ), 10, 0 );
	}

	/**
	 * Clear cached watch page when any content is saved (content may add/remove the shortcode).
	 */
	public static function invalidate_watch_page_cache(): void {
		delete_transient( self::WATCH_PAGE_TRANSIENT );
	}

	/**
	 * Public URL for “Watch online” links from the hero and countdown script.
	 *
	 * Order: saved **Watch online page URL** (Settings) → cached auto-detected page
	 * with `[servantly_watch]` → `home_url( '/watch/' )`.
	 *
	 * @param array<string, mixed>|null $opts Plugin options; default from get_option.
	 */
	public static function resolve_watch_url( ?array $opts = null ): string {
		if ( null === $opts ) {
			$opts = get_option( 'servantly_si_options', array() );
		}
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}

		$manual = isset( $opts['watch_page_url'] ) ? trim( (string) $opts['watch_page_url'] ) : '';
		if ( '' !== $manual ) {
			$u = esc_url_raw( $manual );
			if ( $u && preg_match( '#^https?://#i', $u ) ) {
				return esc_url( $u );
			}
		}

		$cached = get_transient( self::WATCH_PAGE_TRANSIENT );
		$pid    = $cached ? absint( $cached ) : 0;
		if ( $pid && 'publish' === get_post_status( $pid ) ) {
			$content = get_post_field( 'post_content', $pid );
			if ( is_string( $content ) && has_shortcode( $content, 'servantly_watch' ) ) {
				return esc_url( (string) get_permalink( $pid ) );
			}
			delete_transient( self::WATCH_PAGE_TRANSIENT );
		}

		$found = self::find_watch_shortcode_page_id();
		if ( $found > 0 ) {
			set_transient( self::WATCH_PAGE_TRANSIENT, $found, DAY_IN_SECONDS );
			return esc_url( (string) get_permalink( $found ) );
		}

		return esc_url( home_url( '/watch/' ) );
	}

	/**
	 * Find the most recently modified published page or post that contains the watch shortcode.
	 */
	private static function find_watch_shortcode_page_id(): int {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one row; cached via transient at call site.
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = %s AND post_type IN ( 'page', 'post' ) AND post_content LIKE %s ORDER BY post_modified_gmt DESC LIMIT 1",
				'publish',
				'%' . $wpdb->esc_like( '[servantly_watch]' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! $id ) {
			return 0;
		}

		$content = get_post_field( 'post_content', $id );
		if ( ! is_string( $content ) || ! has_shortcode( $content, 'servantly_watch' ) ) {
			return 0;
		}

		return $id;
	}

	/**
	 * Enqueue assets when the shortcode is present on the page.
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		global $post;

		if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'servantly_watch' ) ) {
			return;
		}

		wp_enqueue_style(
			'servantly-si-sermons',
			SERVANTLY_SI_URL . 'assets/css/sermons.css',
			array(),
			SERVANTLY_SI_VERSION
		);

		wp_enqueue_script(
			'servantlyWatch',
			SERVANTLY_SI_URL . 'assets/js/servantly-watch.js',
			array(),
			SERVANTLY_SI_VERSION,
			true
		);

		$opts          = get_option( 'servantly_si_options', array() );
		$opts          = is_array( $opts ) ? $opts : array();
		$service_times = $opts['service_times'] ?? array();

		wp_localize_script(
			'servantlyWatch',
			'servantlyWatch',
			array(
				'liveApiUrl'      => rest_url( 'servantly-si/v1/live-status' ),
				'times'           => array_values( $service_times ),
				'liveChatEnabled' => self::is_watch_live_chat_enabled( $opts ) ? 1 : 0,
				'strings'         => array(
					'liveChatShow'  => __( 'Show live chat', 'servantly-sermon-importer' ),
					'liveChatHide'  => __( 'Hide live chat', 'servantly-sermon-importer' ),
					'liveChatTitle' => __( 'YouTube live chat', 'servantly-sermon-importer' ),
				),
			)
		);
	}

	/**
	 * Render the shortcode output.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render( $atts ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$live    = $this->get_live_stream();
		$sermons = $this->get_recent_sermons( self::GRID_COUNT + 1 );

		$opts_raw  = get_option( 'servantly_si_options', array() );
		$opts      = is_array( $opts_raw ) ? $opts_raw : array();
		$live_chat = self::is_watch_live_chat_enabled( $opts );

		// The first sermon is used for the offline main player.
		$featured = array_shift( $sermons );

		// Standard YouTube embed query string — applied to every player on this page.
		$yt_params = 'rel=0&iv_load_policy=3&color=white&playsinline=1';

		// Build main player embed URL and meta.
		if ( $live ) {
			$main_embed_url = 'https://www.youtube.com/embed/' . rawurlencode( $live['video_id'] ) . '?autoplay=1&' . $yt_params;
			$main_title     = $live['title'];
			$main_sub       = '';
			$main_link      = self::resolve_watch_url();
		} elseif ( $featured ) {
			$main_embed_url = $this->youtube_embed_url( (string) get_post_meta( $featured->ID, 'sermon_youtube_url', true ) ) . '?' . $yt_params;
			$main_title     = html_entity_decode( get_the_title( $featured->ID ), ENT_QUOTES, 'UTF-8' );
			$speaker        = $this->get_speaker( $featured->ID );
			$scripture      = (string) get_post_meta( $featured->ID, 'sermon_scripture', true );
			$main_sub       = implode( ' &nbsp;·&nbsp; ', array_filter( array( $speaker, $scripture ) ) );
			$main_link      = get_permalink( $featured->ID );
		} else {
			$main_embed_url = '';
			$main_title     = '';
			$main_sub       = '';
			$main_link      = '';
		}

		ob_start();
		?>
		<div class="servantly-watch">

			<?php /* ── Main player stage ──────────────────────────────────── */ ?>
			<div class="servantly-watch__stage">

				<?php if ( $live ) : ?>
					<div class="servantly-watch__badge servantly-watch__badge--live" aria-label="<?php esc_attr_e( 'Live now', 'servantly-sermon-importer' ); ?>">
						<span class="servantly-watch__live-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'Live Now', 'servantly-sermon-importer' ); ?>
					</div>
				<?php elseif ( $featured ) : ?>
					<div class="servantly-watch__badge servantly-watch__badge--recent">
						<?php esc_html_e( 'Most Recent Message', 'servantly-sermon-importer' ); ?>
					</div>
				<?php endif; ?>

				<?php if ( $main_embed_url ) : ?>
					<?php if ( $live && $live_chat && ! empty( $live['video_id'] ) ) : ?>
						<div class="servantly-watch__live-row">
							<div class="servantly-watch__live-main">
								<div class="servantly-watch__player-wrap">
									<iframe
										id="servantly-watch-iframe"
										src="<?php echo esc_url( $main_embed_url ); ?>"
										title="<?php echo esc_attr( $main_title ); ?>"
										allow="autoplay; encrypted-media; picture-in-picture"
										allowfullscreen
										loading="lazy"
									></iframe>
								</div>
								<button
									type="button"
									class="servantly-watch__chat-toggle"
									aria-expanded="false"
									aria-controls="servantly-watch-live-chat-shell"
									aria-label="<?php esc_attr_e( 'Show live chat', 'servantly-sermon-importer' ); ?>"
								>
									<span class="servantly-watch__chat-toggle-icon" aria-hidden="true">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M10 6L8.59 7.41 13.17 12l-4.58 4.59L10 18l6-6z"/></svg>
									</span>
								</button>
							</div>
							<div
								class="servantly-watch__live-chat-shell"
								id="servantly-watch-live-chat-shell"
								aria-hidden="true"
							>
								<div class="servantly-watch__live-chat-inner">
									<iframe
										class="servantly-watch__live-chat-iframe"
										id="servantly-watch-live-chat-iframe"
										title="<?php esc_attr_e( 'YouTube live chat', 'servantly-sermon-importer' ); ?>"
										data-video-id="<?php echo esc_attr( $live['video_id'] ); ?>"
										allow="autoplay; clipboard-write"
									></iframe>
								</div>
							</div>
						</div>
					<?php else : ?>
						<div class="servantly-watch__player-wrap">
							<iframe
								id="servantly-watch-iframe"
								src="<?php echo esc_url( $main_embed_url ); ?>"
								title="<?php echo esc_attr( $main_title ); ?>"
								allow="autoplay; encrypted-media; picture-in-picture"
								allowfullscreen
								loading="lazy"
							></iframe>
						</div>
					<?php endif; ?>
				<?php else : ?>
					<div class="servantly-watch__no-video">
						<p><?php esc_html_e( 'No video available right now. Check back soon.', 'servantly-sermon-importer' ); ?></p>
					</div>
				<?php endif; ?>

				<?php if ( $main_title ) : ?>
					<div class="servantly-watch__player-meta">
						<h1 class="servantly-watch__player-title">
							<?php if ( $main_link && ! $live ) : ?>
								<a href="<?php echo esc_url( $main_link ); ?>"><?php echo esc_html( $main_title ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $main_title ); ?>
							<?php endif; ?>
						</h1>
						<?php if ( $main_sub ) : ?>
							<p class="servantly-watch__player-sub"><?php echo wp_kses( $main_sub, array() ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

			</div><?php /* end .servantly-watch__stage */ ?>

			<?php /* ── Recent messages grid ──────────────────────────────── */ ?>
			<?php if ( ! empty( $sermons ) ) : ?>
				<div class="servantly-watch__recent">
					<div class="servantly-watch__recent-inner">
						<h2 class="servantly-watch__recent-heading">
							<?php esc_html_e( 'Recent Messages', 'servantly-sermon-importer' ); ?>
						</h2>
						<div class="servantly-watch__grid">
							<?php foreach ( $sermons as $sermon ) : ?>
								<?php
								$sid       = $sermon->ID;
								$thumb     = (string) get_post_meta( $sid, 'sermon_thumbnail', true );
								$yt_url    = (string) get_post_meta( $sid, 'sermon_youtube_url', true );
								$embed_url = $this->youtube_embed_url( $yt_url ) . '?autoplay=1&' . $yt_params;
								$title     = html_entity_decode( get_the_title( $sid ), ENT_QUOTES, 'UTF-8' );
								$speaker   = $this->get_speaker( $sid );
								$date      = get_the_date( 'M j, Y', $sid );
								$permalink = (string) get_permalink( $sid );
								?>
								<article
									class="servantly-watch-card"
									data-embed="<?php echo esc_url( $embed_url ); ?>"
									data-title="<?php echo esc_attr( $title ); ?>"
								>
									<button
										class="servantly-watch-card__thumb-btn"
										aria-label="<?php echo esc_attr( sprintf( /* translators: %s sermon title */ __( 'Play %s', 'servantly-sermon-importer' ), $title ) ); ?>"
									>
										<?php if ( $thumb ) : ?>
											<img
												src="<?php echo esc_url( $thumb ); ?>"
												alt=""
												loading="lazy"
												class="servantly-watch-card__img"
											>
										<?php else : ?>
											<div class="servantly-watch-card__img servantly-watch-card__img--placeholder"></div>
										<?php endif; ?>
										<span class="servantly-watch-card__play" aria-hidden="true">
											<svg viewBox="0 0 24 24" fill="currentColor" width="36" height="36"><path d="M8 5v14l11-7z"/></svg>
										</span>
									</button>
									<div class="servantly-watch-card__body">
										<h3 class="servantly-watch-card__title">
											<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a>
										</h3>
										<p class="servantly-watch-card__meta">
											<?php if ( $speaker ) : ?>
												<span class="servantly-watch-card__speaker"><?php echo esc_html( $speaker ); ?></span>
											<?php endif; ?>
											<?php if ( $date ) : ?>
												<span class="servantly-watch-card__date"><?php echo esc_html( $date ); ?></span>
											<?php endif; ?>
										</p>
									</div>
								</article>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			<?php endif; ?>

		</div><?php /* end .servantly-watch */ ?>

		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Check whether the YouTube channel currently has an active live stream.
	 *
	 * Delegates to SERVANTLY_SI_Live_Detector (uploads playlist + videos.list).
	 *
	 * @return array{video_id:string,url:string,title:string,thumbnail:string}|null
	 */
	private function get_live_stream(): ?array {
		return SERVANTLY_SI_Live_Detector::detect();
	}

	/**
	 * Query recent sermon posts, excluding hidden ones.
	 *
	 * @param int $count Number of posts to return.
	 * @return WP_Post[]
	 */
	private function get_recent_sermons( int $count ): array {
		$query = new WP_Query(
			servantly_si_merge_vertical_meta_query(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => $count,
					'category_name'  => 'sermons',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => '_sermon_hidden',
							'compare' => 'NOT EXISTS',
						),
					),
					'no_found_rows'  => true,
				)
			)
		);

		return $query->have_posts() ? $query->posts : array();
	}

	/**
	 * Convert a YouTube watch URL to an embed URL.
	 *
	 * Handles both youtube.com/watch?v=ID and youtu.be/ID formats.
	 *
	 * @param string $youtube_url YouTube watch URL from post meta.
	 * @return string Embed URL, or empty string on failure.
	 */
	private function youtube_embed_url( string $youtube_url ): string {
		if ( ! $youtube_url ) {
			return '';
		}
		$parsed   = wp_parse_url( $youtube_url );
		$video_id = '';

		if ( ! empty( $parsed['query'] ) ) {
			wp_parse_str( $parsed['query'], $params );
			$video_id = $params['v'] ?? '';
		}

		if ( ! $video_id && ! empty( $parsed['path'] ) ) {
			// youtu.be/VIDEO_ID format.
			$video_id = ltrim( $parsed['path'], '/' );
		}

		return $video_id ? 'https://www.youtube.com/embed/' . rawurlencode( $video_id ) : '';
	}

	/**
	 * Get the first speaker term name for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string Speaker name, or empty string.
	 */
	private function get_speaker( int $post_id ): string {
		$terms = get_the_terms( $post_id, 'servantly_si_sermon_speaker' );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			return $terms[0]->name;
		}
		return '';
	}
}
