<?php
/**
 * [servantly_latest_sermon] shortcode — homepage hero block.
 *
 * Outputs a self-contained hero section showing the most recent sermon,
 * using the same CSS classes as the full Sermons page hero so no extra
 * styling is required.
 *
 * Usage: [servantly_latest_sermon]
 *
 * Optional attributes:
 *   label       — eyebrow label text  (default: "The Message")
 *   sermons_url — URL for "All Sermons" button (default: /sermons/)
 *   watch_url   — URL for Play Now / live links (default: Settings → Watch online page, else auto page with [servantly_watch], else /watch/)
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode handler for the latest-sermon hero.
 */
class SERVANTLY_SI_Shortcode {

	/** Transient key for the live-stream check (expires every 5 minutes). */
	const LIVE_TRANSIENT = 'servantly_si_live_status';

	/**
	 * Register the shortcode and enqueue hook.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'servantly_latest_sermon', array( $this, 'render' ) );

		// Ensure the sermons stylesheet is available on any page using the shortcode.
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	/**
	 * Enqueue sermons.css and the countdown script when the shortcode is present.
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		global $post;

		if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'servantly_latest_sermon' ) ) {
			return;
		}

		wp_enqueue_style(
			'servantly-si-sermons',
			SERVANTLY_SI_URL . 'assets/css/sermons.css',
			array(),
			SERVANTLY_SI_VERSION
		);

		wp_enqueue_script(
			'servantlyCountdown',
			SERVANTLY_SI_URL . 'assets/js/servantly-countdown.js',
			array(),
			SERVANTLY_SI_VERSION,
			true
		);

		$opts          = get_option( 'servantly_si_options', array() );
		$service_times = $opts['service_times'] ?? array();
		$palette       = is_array( $opts ) ? SERVANTLY_SI_Palettes::resolve_tokens( $opts ) : SERVANTLY_SI_Palettes::get_resolved_tokens();

		$watch_fallback = class_exists( 'SERVANTLY_SI_Watch' )
			? SERVANTLY_SI_Watch::resolve_watch_url( is_array( $opts ) ? $opts : array() )
			: home_url( '/watch/' );

		wp_localize_script(
			'servantlyCountdown',
			'servantlyCountdown',
			array(
				'accentColor' => $palette['gold'] ?? '#d6754f',
				'times'       => array_values( $service_times ),
				'liveApiUrl'  => rest_url( 'servantly-si/v1/live-status' ),
				'watchUrl'    => $watch_fallback,
				'strings'     => array(
					'bufferMessage'    => __( 'The live stream will begin momentarily.', 'servantly-sermon-importer' ),
					'nextService'      => __( 'Next Service', 'servantly-sermon-importer' ),
					'liveDefaultTitle' => __( 'Live Stream', 'servantly-sermon-importer' ),
					'ariaLiveStream'   => __( 'Live stream', 'servantly-sermon-importer' ),
					'ariaLatestSermon' => __( 'Latest sermon', 'servantly-sermon-importer' ),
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
	public function render( $atts ): string {
		$opts              = get_option( 'servantly_si_options', array() );
		$saved_label       = ! empty( $opts['hero_label'] ) ? $opts['hero_label'] : __( 'The Message', 'servantly-sermon-importer' );
		$all_sermons_label = ! empty( $opts['all_sermons_label'] ) ? $opts['all_sermons_label'] : __( 'All Sermons', 'servantly-sermon-importer' );
		$hero_layout       = isset( $opts['hero_shortcode_layout'] ) ? sanitize_key( $opts['hero_shortcode_layout'] ) : 'classic';
		if ( ! in_array( $hero_layout, array( 'classic', 'split', 'cinematic', 'minimal' ), true ) ) {
			$hero_layout = 'classic';
		}

		$watch_default = class_exists( 'SERVANTLY_SI_Watch' )
			? SERVANTLY_SI_Watch::resolve_watch_url( is_array( $opts ) ? $opts : array() )
			: home_url( '/watch/' );

		$atts = shortcode_atts(
			array(
				'label'       => $saved_label,
				'sermons_url' => home_url( '/sermons/' ),
				'watch_url'   => '',
			),
			$atts,
			'servantly_latest_sermon'
		);

		$watch_url = trim( (string) $atts['watch_url'] );
		if ( '' !== $watch_url ) {
			$wu        = esc_url_raw( $watch_url );
			$watch_url = ( $wu && preg_match( '#^https?://#i', $wu ) ) ? esc_url( $wu ) : '';
		}
		if ( '' === $watch_url ) {
			$watch_url = $watch_default;
		}

		$sermon = $this->get_latest_sermon();

		if ( ! $sermon ) {
			return '';
		}

		$post_id   = $sermon->ID;
		$thumbnail = (string) get_post_meta( $post_id, 'sermon_thumbnail', true );
		$youtube   = (string) get_post_meta( $post_id, 'sermon_youtube_url', true );
		$scripture = (string) get_post_meta( $post_id, 'sermon_scripture', true );
		$speaker   = '';
		$terms     = get_the_terms( $post_id, 'servantly_si_sermon_speaker' );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$speaker = $terms[0]->name;
		}

		// Check for an active live stream on the channel.
		$live = $this->get_live_stream();

		// When live, swap the hero background to the stream's own thumbnail.
		$hero_bg      = $live && ! empty( $live['thumbnail'] ) ? $live['thumbnail'] : $thumbnail;
		$live_title   = $live && ! empty( $live['title'] ) ? $live['title'] : __( 'Live Stream', 'servantly-sermon-importer' );
		$sermon_title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );

		ob_start();
		?>
		<a
			id="servantly-live-banner"
			href="<?php echo esc_url( $watch_url ); ?>"
			class="servantly-live-banner"
			aria-label="<?php esc_attr_e( 'Watch live stream', 'servantly-sermon-importer' ); ?>"
			<?php
			if ( ! $live ) :
				?>
				style="display:none;"<?php endif; ?>
		>
			<span class="servantly-live-banner__dot" aria-hidden="true"></span>
			<span class="servantly-live-banner__label">
				<?php esc_html_e( 'Streaming Live Now', 'servantly-sermon-importer' ); ?>
				<?php
				if ( $live ) :
					?>
					&mdash; <?php echo esc_html( $live_title ); ?><?php endif; ?>
			</span>
			<span class="servantly-live-banner__cta"><?php esc_html_e( 'Join Us Live →', 'servantly-sermon-importer' ); ?></span>
		</a>
		<div id="servantly-countdown-banner" class="servantly-countdown-banner" style="display:none;" aria-live="polite">
			<span class="servantly-cd__label"></span>
			<div class="servantly-cd__timer">
				<div class="servantly-cd__unit">
					<span class="servantly-cd__num servantly-cd__days">00</span>
					<span class="servantly-cd__unit-label"><?php esc_html_e( 'days', 'servantly-sermon-importer' ); ?></span>
				</div>
				<span class="servantly-cd__sep">:</span>
				<div class="servantly-cd__unit">
					<span class="servantly-cd__num servantly-cd__hrs">00</span>
					<span class="servantly-cd__unit-label"><?php esc_html_e( 'hrs', 'servantly-sermon-importer' ); ?></span>
				</div>
				<span class="servantly-cd__sep">:</span>
				<div class="servantly-cd__unit">
					<span class="servantly-cd__num servantly-cd__mins">00</span>
					<span class="servantly-cd__unit-label"><?php esc_html_e( 'min', 'servantly-sermon-importer' ); ?></span>
				</div>
				<span class="servantly-cd__sep">:</span>
				<div class="servantly-cd__unit">
					<span class="servantly-cd__num servantly-cd__secs">00</span>
					<span class="servantly-cd__unit-label"><?php esc_html_e( 'sec', 'servantly-sermon-importer' ); ?></span>
				</div>
			</div>
		</div>
		<section
			class="servantly-hero servantly-hero--shortcode servantly-hero--<?php echo esc_attr( $hero_layout ); ?><?php echo $live ? ' servantly-hero--live' : ''; ?>"
			id="servantly-hero-shortcode"
			data-sermon-title="<?php echo esc_attr( $sermon_title ); ?>"
			data-sermon-permalink="<?php echo esc_url( get_permalink( $post_id ) ); ?>"
			data-sermon-thumbnail="<?php echo esc_url( $thumbnail ); ?>"
			data-sermon-scripture="<?php echo esc_attr( $scripture ); ?>"
			data-sermon-speaker="<?php echo esc_attr( $speaker ); ?>"
			<?php if ( $hero_bg && in_array( $hero_layout, array( 'classic', 'cinematic' ), true ) ) : ?>
				style="background-image: url(<?php echo esc_url( $hero_bg ); ?>);"
			<?php endif; ?>
			aria-label="<?php echo $live ? esc_attr__( 'Live stream', 'servantly-sermon-importer' ) : esc_attr__( 'Latest sermon', 'servantly-sermon-importer' ); ?>"
		>
			<?php if ( in_array( $hero_layout, array( 'classic', 'cinematic' ), true ) ) : ?>
			<div class="servantly-hero__overlay"></div>
			<?php endif; ?>

			<?php if ( in_array( $hero_layout, array( 'split', 'minimal' ), true ) && $hero_bg ) : ?>
			<div
				class="servantly-hero__thumbnail"
				aria-hidden="true"
				style="background-image: url(<?php echo esc_url( $hero_bg ); ?>);"
			></div>
			<?php endif; ?>

			<div class="servantly-hero__content">

				<p class="servantly-hero__eyebrow"><?php echo esc_html( $atts['label'] ); ?></p>

				<p class="servantly-hero__scripture"<?php echo ( $live || ! $scripture ) ? ' style="display:none;"' : ''; ?>>
					<?php echo esc_html( $scripture ); ?>
				</p>

				<h2 class="servantly-hero__title">
					<?php if ( $live ) : ?>
					<a href="<?php echo esc_url( $watch_url ); ?>"><?php echo esc_html( $live_title ); ?></a>
					<?php else : ?>
					<a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>"><?php echo esc_html( $sermon_title ); ?></a>
					<?php endif; ?>
				</h2>

				<p class="servantly-hero__speaker"<?php echo ( $live || ! $speaker ) ? ' style="display:none;"' : ''; ?>>
					<?php echo esc_html( $speaker ); ?>
				</p>

				<div class="servantly-hero__actions">
					<?php if ( $youtube ) : ?>
					<a href="<?php echo esc_url( $watch_url ); ?>" class="servantly-btn servantly-btn--primary">
						<svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M8 5v14l11-7z"/></svg>
						<?php esc_html_e( 'Play Now', 'servantly-sermon-importer' ); ?>
					</a>
					<?php endif; ?>

					<a href="<?php echo esc_url( $atts['sermons_url'] ); ?>" class="servantly-btn servantly-btn--outline">
						<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
						<?php echo esc_html( $all_sermons_label ); ?>
					</a>
				</div>

			</div>
		</section>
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
	 * Query the single most recent sermon post.
	 *
	 * @return WP_Post|null
	 */
	private function get_latest_sermon(): ?WP_Post {
		$query = new WP_Query(
			servantly_si_merge_vertical_meta_query(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 1,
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

		if ( $query->have_posts() ) {
			return $query->posts[0];
		}

		return null;
	}
}
