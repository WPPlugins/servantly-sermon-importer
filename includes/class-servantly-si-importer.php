<?php
/**
 * Orchestrates fetching from YouTube and creating WordPress posts.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the full import pipeline: fetch → parse → insert standard WP posts.
 *
 * Sermons are created as post_type=post, assigned to the "Sermons" category,
 * and tagged with sermon_speaker, sermon_book, and sermon_series taxonomies.
 * This keeps them compatible with Search & Filter without a custom post type.
 */
class SERVANTLY_SI_Importer {

	/**
	 * Newest videos to fetch for auto-import and the "latest" manual run (2 × 50 playlist items).
	 * Full manual import passes null to the YouTube layer for no limit.
	 */
	public const RECENT_IMPORT_MAX_VIDEOS = 100;

	/**
	 * YouTube API wrapper instance.
	 *
	 * @var SERVANTLY_SI_YouTube_API
	 */
	private SERVANTLY_SI_YouTube_API $youtube;

	/**
	 * Title parser instance.
	 *
	 * @var SERVANTLY_SI_Title_Parser
	 */
	private SERVANTLY_SI_Title_Parser $parser;

	/**
	 * Constructor.
	 *
	 * @param SERVANTLY_SI_YouTube_API  $youtube YouTube API wrapper.
	 * @param SERVANTLY_SI_Title_Parser $parser  Title parser.
	 */
	public function __construct( SERVANTLY_SI_YouTube_API $youtube, SERVANTLY_SI_Title_Parser $parser ) {
		$this->youtube = $youtube;
		$this->parser  = $parser;
	}

	/**
	 * Run the import. Returns a results summary or WP_Error.
	 *
	 * @param int|null $max_videos Pass self::RECENT_IMPORT_MAX_VIDEOS (or another cap) to only scan
	 *                               the newest uploads; null = entire uploads playlist.
	 * @return array{created: int, skipped: int, errors: string[], scope: 'recent'|'full'}|WP_Error
	 */
	public function run( ?int $max_videos = null ) {
		$videos = $this->youtube->get_all_videos( $max_videos );

		if ( is_wp_error( $videos ) ) {
			return $videos;
		}

		$videos = $this->attach_video_shapes( $videos );

		$created = 0;
		$skipped = 0;
		$errors  = array();

		foreach ( $videos as $video ) {
			$result = $this->import_video( $video );

			if ( is_wp_error( $result ) ) {
				$errors[] = sprintf(
					/* translators: 1: video title, 2: error message */
					__( '"%1$s": %2$s', 'servantly-sermon-importer' ),
					esc_html( $video['title'] ),
					$result->get_error_message()
				);
			} elseif ( 'skipped' === $result ) {
				++$skipped;
			} else {
				++$created;
			}
		}

		$result = array(
			'created' => $created,
			'skipped' => $skipped,
			'errors'  => $errors,
			'scope'   => null !== $max_videos ? 'recent' : 'full',
		);

		// Purge page caches only when new posts were actually created so that
		// cron imports that find nothing new never touch the cache at all.
		if ( $created > 0 ) {
			$this->purge_page_caches();
		}

		/**
		 * Fires after a Servantly import completes.
		 *
		 * @param array{created:int,skipped:int,errors:string[],scope:string} $result Import summary.
		 */
		do_action( 'servantly_si_after_import', $result );

		$opts = get_option( 'servantly_si_options', array() );
		$hide = is_array( $opts ) && ! empty( $opts['hide_vertical_videos'] ) && '1' === (string) $opts['hide_vertical_videos'];
		if ( $hide && function_exists( 'servantly_si_schedule_vertical_classify' ) ) {
			servantly_si_schedule_vertical_classify();
		}

		return $result;
	}

	/**
	 * Add is_vertical, duration_seconds, and the ISO 8601 duration onto playlist rows from videos.list.
	 *
	 * A failed lookup leaves the rows unchanged so the import still creates posts.
	 * The background classifier fills those in later when hiding is turned on.
	 *
	 * @param array<int, array<string, string>> $videos Playlist rows.
	 * @return array<int, array<string, string>>
	 */
	private function attach_video_shapes( array $videos ): array {
		$ids = array();
		foreach ( $videos as $video ) {
			if ( ! empty( $video['video_id'] ) ) {
				$ids[] = (string) $video['video_id'];
			}
		}
		if ( array() === $ids ) {
			return $videos;
		}

		$shapes = $this->youtube->classify_video_ids( $ids );
		if ( is_wp_error( $shapes ) ) {
			return $videos;
		}

		foreach ( $videos as $index => $video ) {
			$id = isset( $video['video_id'] ) ? (string) $video['video_id'] : '';
			if ( '' === $id || ! isset( $shapes[ $id ] ) ) {
				continue;
			}
			$videos[ $index ]['is_vertical'] = $shapes[ $id ]['is_vertical'];
			if ( isset( $shapes[ $id ]['duration'] ) && '' !== (string) $shapes[ $id ]['duration'] ) {
				$videos[ $index ]['duration'] = (string) $shapes[ $id ]['duration'];
			}
			if ( $shapes[ $id ]['duration_seconds'] >= 0 ) {
				$videos[ $index ]['duration_seconds'] = (string) $shapes[ $id ]['duration_seconds'];
			}
		}

		return $videos;
	}

	/**
	 * Store shape and length on the next sermons that do not have it yet.
	 *
	 * Locked sermons are included. Import skips their titles, but orientation
	 * is not an editorial field and is required for the hide-vertical filter.
	 *
	 * @return array{updated: int, remaining: int, failed: bool}
	 */
	public function classify_next_batch(): array {
		$query = new WP_Query(
			array(
				'post_type'              => 'post',
				'post_status'            => 'any',
				'posts_per_page'         => 50,
				'fields'                 => 'ids',
				'category_name'          => 'sermons',
				'no_found_rows'          => false,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'     => 'sermon_video_id',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'sermon_is_vertical',
						'compare' => 'NOT EXISTS',
					),
				),
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		$post_ids = array_map( 'intval', $query->posts );
		$found    = (int) $query->found_posts;
		if ( array() === $post_ids ) {
			return array(
				'updated'   => 0,
				'remaining' => 0,
				'failed'    => false,
			);
		}

		update_meta_cache( 'post', $post_ids );

		$by_video = array();
		foreach ( $post_ids as $post_id ) {
			$video_id = sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_video_id', true ) );
			if ( '' === $video_id ) {
				update_post_meta( $post_id, 'sermon_is_vertical', '0' );
				continue;
			}
			$by_video[ $video_id ][] = $post_id;
		}

		if ( array() === $by_video ) {
			return array(
				'updated'   => count( $post_ids ),
				'remaining' => max( 0, $found - count( $post_ids ) ),
				'failed'    => false,
			);
		}

		$shapes = $this->youtube->classify_video_ids( array_keys( $by_video ) );
		if ( is_wp_error( $shapes ) ) {
			return array(
				'updated'   => 0,
				'remaining' => $found,
				'failed'    => true,
			);
		}

		$updated = 0;
		foreach ( $post_ids as $post_id ) {
			$video_id = sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_video_id', true ) );
			if ( '' === $video_id ) {
				++$updated;
				continue;
			}
			$row = $shapes[ $video_id ] ?? array(
				'is_vertical'      => '0',
				'duration_seconds' => -1,
				'duration'         => '',
			);
			update_post_meta( $post_id, 'sermon_is_vertical', '1' === $row['is_vertical'] ? '1' : '0' );
			$this->persist_duration(
				$post_id,
				isset( $row['duration'] ) ? (string) $row['duration'] : '',
				isset( $row['duration_seconds'] ) ? (int) $row['duration_seconds'] : -1
			);
			++$updated;
		}

		return array(
			'updated'   => $updated,
			'remaining' => max( 0, $found - $updated ),
			'failed'    => false,
		);
	}

	/**
	 * Purge page caches after sermon listings change.
	 */
	public function purge_listing_caches(): void {
		$this->purge_page_caches();
	}

	/**
	 * Purge the page cache across all known caching plugins and hosting environments.
	 *
	 * Every check is a no-op when the corresponding plugin/host is not present,
	 * so this is safe to call on any WordPress install. CSS/JS minification caches
	 * are intentionally left alone — new sermon posts do not change site assets.
	 * A custom action `servantly_si_after_cache_purge` is fired last so site owners
	 * can hook in any additional cache layers not covered here.
	 */
	private function purge_page_caches(): void {
		// WordPress object cache (Redis, Memcached, APCu, etc.).
		wp_cache_flush();

		// SiteGround Speed Optimizer.
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		// WP Rocket.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		// LiteSpeed Cache.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'litespeed_purge_all' );

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}

		// WP Super Cache.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		// WP Fastest Cache.
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache();
		}

		// Autoptimize (CSS/JS minification — clears its own asset cache).
		if ( class_exists( 'AutoptimizeCache' ) && method_exists( 'AutoptimizeCache', 'clearall' ) ) {
			AutoptimizeCache::clearall();
		}

		// Breeze (Cloudways).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'breeze_clear_all_cache' );

		// Hummingbird (WPMU Dev).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'wphb_clear_page_cache' );

		// Cachify.
		if ( function_exists( 'cachify_flush_cache' ) ) {
			cachify_flush_cache();
		}

		// Comet Cache / ZenCache.
		if ( class_exists( 'comet_cache' ) && method_exists( 'comet_cache', 'clear' ) ) {
			comet_cache::clear();
		}

		// Swift Performance Lite / Pro.
		if ( class_exists( 'Swift_Performance_Cache' ) && method_exists( 'Swift_Performance_Cache', 'clear_all_cache' ) ) {
			Swift_Performance_Cache::clear_all_cache();
		}

		// Kinsta MU cache (available on Kinsta hosting).
		if ( isset( $GLOBALS['kinsta_cache'] ) && is_object( $GLOBALS['kinsta_cache'] )
			&& isset( $GLOBALS['kinsta_cache']->kinsta_cache_purge )
			&& method_exists( $GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_complete_caches' )
		) {
			$GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_caches();
		}

		// Nginx Cache (nginx-helper plugin).
		if ( function_exists( 'rt_nginx_helper_purge_all' ) ) {
			rt_nginx_helper_purge_all();
		}

		/**
		 * Fires after Servantly purges all known page caches following a successful import.
		 * Hook here to purge any additional cache layers not covered above (e.g. custom CDNs).
		 */
		do_action( 'servantly_si_after_cache_purge' );
	}

	/**
	 * Parse YouTube title using optional delimiter map, then built-in parser, then filter.
	 *
	 * @param string $title    Video title.
	 * @param string $video_id YouTube video ID.
	 * @return array<string, mixed>
	 */
	private function parse_video_title( string $title, string $video_id ): array {
		$opts = get_option( 'servantly_si_options', array() );

		$parsed = null;
		if ( class_exists( 'SERVANTLY_SI_Title_Map' ) ) {
			$parsed = SERVANTLY_SI_Title_Map::try_parse( $title, is_array( $opts ) ? $opts : array() );
		}

		if ( null === $parsed ) {
			$parsed = $this->parser->parse( $title );
		}

		/**
		 * Filter parsed sermon metadata from a YouTube title.
		 *
		 * @param array<string,mixed> $parsed   Parsed fields.
		 * @param string              $title    Original title.
		 * @param string              $video_id YouTube video ID.
		 */
		return apply_filters( 'servantly_si_parsed_title', $parsed, $title, $video_id );
	}

	/**
	 * Import or refresh a single video as a sermon post.
	 *
	 * New posts are inserted as draft, tagged with sermon_video_id, then
	 * published so concurrent imports cannot both create a published post
	 * for the same YouTube ID (which would double-fire push notifications).
	 *
	 * @param array<string, string> $video Video payload from API.
	 * @return int|string|WP_Error Post ID, 'skipped', or error.
	 */
	private function import_video( array $video ) {
		$video_id = isset( $video['video_id'] ) ? (string) $video['video_id'] : '';
		if ( '' === $video_id ) {
			return new WP_Error(
				'servantly_si_missing_video_id',
				__( 'Video is missing a YouTube ID.', 'servantly-sermon-importer' )
			);
		}

		// Skip if a post with this video ID already exists.
		$existing = $this->find_post_by_video_id( $video_id );

		if ( $existing > 0 ) {
			$parsed = $this->parse_video_title( $video['title'], $video_id );

			if ( ! get_post_meta( $existing, '_sermon_locked', true ) ) {
				// Unlocked: refresh title, excerpt, taxonomy terms, and meta.
				wp_update_post(
					array(
						'ID'           => $existing,
						'post_title'   => $parsed['sermon_title'],
						'post_excerpt' => $this->build_sermon_excerpt( $parsed, $video ),
					)
				);
				$this->update_terms_and_meta( $existing, $video, $parsed );

				// Finish a draft left behind if a previous import crashed after insert.
				$status = get_post_status( $existing );
				if ( in_array( $status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
					$this->maybe_disable_push( $existing, $video );
					$published = wp_update_post(
						array(
							'ID'          => $existing,
							'post_status' => 'publish',
							'post_date'   => $this->format_date( $video['published'] ),
						),
						true
					);
					if ( ! is_wp_error( $published ) ) {
						return $existing;
					}
				}
			}
			// Duration is not an editorial field. Refresh it on locked posts too.
			if ( get_post_meta( $existing, '_sermon_locked', true ) ) {
				$this->persist_duration(
					$existing,
					isset( $video['duration'] ) ? (string) $video['duration'] : '',
					isset( $video['duration_seconds'] ) && is_numeric( $video['duration_seconds'] ) ? (int) $video['duration_seconds'] : -1
				);
			}
			return 'skipped';
		}

		// Claim this YouTube ID so a concurrent import cannot also insert it.
		if ( ! $this->claim_video_import( $video_id ) ) {
			return 'skipped';
		}

		try {
			// Re-check after claiming -- the other worker may have finished.
			$existing = $this->find_post_by_video_id( $video_id );
			if ( $existing > 0 ) {
				return 'skipped';
			}

			$parsed    = $this->parse_video_title( $video['title'], $video_id );
			$post_date = $this->format_date( $video['published'] );
			$content   = $this->build_post_content( $video );

			// Draft first so push hooks do not fire before sermon_video_id exists.
			$post_id = wp_insert_post(
				array(
					'post_type'      => 'post',
					'post_title'     => $parsed['sermon_title'],
					'post_content'   => $content,
					'post_excerpt'   => $this->build_sermon_excerpt( $parsed, $video ),
					'post_status'    => 'draft',
					'post_date'      => $post_date,
					'post_author'    => get_current_user_id(),
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				),
				true
			);

			if ( is_wp_error( $post_id ) ) {
				return $post_id;
			}

			// Assign to the "Sermons" category -- create it if it doesn't exist yet.
			$sermons_cat_id = $this->get_or_create_sermons_category();
			if ( $sermons_cat_id > 0 ) {
				wp_set_post_categories( $post_id, array( $sermons_cat_id ) );
			}

			// Write sermon_video_id (and other meta) before publishing.
			$this->update_terms_and_meta( $post_id, $video, $parsed );
			$this->maybe_disable_push( $post_id, $video );

			$published = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'publish',
					'post_date'   => $post_date,
				),
				true
			);

			if ( is_wp_error( $published ) ) {
				return $published;
			}

			return $post_id;
		} finally {
			$this->release_video_import_claim( $video_id );
		}
	}

	/**
	 * Flag a hidden vertical sermon so WhoKnew Signal skips its publish push.
	 *
	 * Must run while the post is still a draft. Signal reads _wkspn_disable_push
	 * when the post transitions to publish.
	 *
	 * @param int                   $post_id Draft post ID.
	 * @param array<string, string> $video   Video payload with optional is_vertical and duration_seconds.
	 */
	private function maybe_disable_push( int $post_id, array $video ): void {
		$opts = get_option( 'servantly_si_options', array() );
		if ( ! is_array( $opts ) || empty( $opts['hide_vertical_no_push'] ) || '1' !== (string) $opts['hide_vertical_no_push'] ) {
			return;
		}

		$is_vertical = isset( $video['is_vertical'] ) ? (string) $video['is_vertical'] : '';
		$duration    = isset( $video['duration_seconds'] ) && is_numeric( $video['duration_seconds'] ) ? (int) $video['duration_seconds'] : -1;

		if ( servantly_si_is_hidden_vertical( $is_vertical, $duration ) ) {
			update_post_meta( $post_id, '_wkspn_disable_push', 1 );
		}
	}

	/**
	 * Find an existing sermon post by YouTube video ID.
	 *
	 * @param string $video_id YouTube video ID.
	 * @return int Post ID or 0.
	 */
	private function find_post_by_video_id( string $video_id ): int {
		$existing = get_posts(
			array(
				'post_type'      => 'post',
				'posts_per_page' => 1,
				'post_status'    => 'any',
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Intentional; field should be indexed on high-volume installs.
				'meta_key'       => 'sermon_video_id',
				'meta_value'     => $video_id,
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'         => 'ids',
			)
		);

		return ! empty( $existing ) ? (int) $existing[0] : 0;
	}

	/**
	 * Atomically claim a YouTube video ID for import.
	 *
	 * @param string $video_id YouTube video ID.
	 * @return bool True if this request owns the claim.
	 */
	private function claim_video_import( string $video_id ): bool {
		$key    = $this->video_import_claim_key( $video_id );
		$now    = time();
		$expiry = $now + ( 10 * MINUTE_IN_SECONDS );

		if ( add_option( $key, $expiry, '', 'no' ) ) {
			return true;
		}

		$existing = get_option( $key );
		if ( is_numeric( $existing ) && (int) $existing > $now ) {
			return false;
		}

		delete_option( $key );

		return (bool) add_option( $key, $expiry, '', 'no' );
	}

	/**
	 * Release a per-video import claim.
	 *
	 * @param string $video_id YouTube video ID.
	 */
	private function release_video_import_claim( string $video_id ): void {
		delete_option( $this->video_import_claim_key( $video_id ) );
	}

	/**
	 * Option key for a per-video import claim.
	 *
	 * Hashed so YouTube IDs stay case-sensitive and option names stay safe.
	 *
	 * @param string $video_id YouTube video ID.
	 * @return string
	 */
	private function video_import_claim_key( string $video_id ): string {
		return 'servantly_si_importing_' . md5( $video_id );
	}

	/**
	 * Write (or refresh) taxonomy terms and post meta for a given sermon post.
	 *
	 * Called both on first import and on subsequent re-imports for non-locked posts.
	 *
	 * @param int                   $post_id Post ID to update.
	 * @param array<string, string> $video   Video data from SERVANTLY_SI_YouTube_API.
	 * @param array<string, string> $parsed  Parsed metadata from SERVANTLY_SI_Title_Parser.
	 */
	private function update_terms_and_meta( int $post_id, array $video, array $parsed ): void {
		// Store post meta.
		$meta_map = array(
			'sermon_video_id'    => $video['video_id'],
			'sermon_youtube_url' => $video['youtube_url'],
			'sermon_embed_url'   => $video['embed_url'],
			'sermon_thumbnail'   => $video['thumbnail'],
			'sermon_scripture'   => $parsed['scripture'],
			'sermon_description' => $video['description'],
		);

		if ( isset( $video['is_vertical'] ) && in_array( (string) $video['is_vertical'], array( '0', '1' ), true ) ) {
			$meta_map['sermon_is_vertical'] = (string) $video['is_vertical'];
		}

		foreach ( $meta_map as $key => $value ) {
			if ( '' !== $value ) {
				update_post_meta( $post_id, $key, $value );
			}
		}

		$this->persist_duration(
			$post_id,
			isset( $video['duration'] ) ? (string) $video['duration'] : '',
			isset( $video['duration_seconds'] ) && is_numeric( $video['duration_seconds'] ) ? (int) $video['duration_seconds'] : -1
		);

		// Assign custom taxonomy terms.
		// Pass term IDs instead of name strings when the term already exists so WordPress
		// never has to run term_exists() against a cold cache and accidentally creates a duplicate.
		$speaker = $this->normalize_speaker_for_import( $parsed['speaker'] );
		if ( '' !== $speaker ) {
			wp_set_object_terms( $post_id, $this->resolve_term_id( $speaker, 'servantly_si_sermon_speaker' ), 'servantly_si_sermon_speaker' );
		}

		if ( '' !== $parsed['book'] ) {
			wp_set_object_terms( $post_id, $this->resolve_term_id( $parsed['book'], 'servantly_si_sermon_book' ), 'servantly_si_sermon_book' );
		}

		if ( '' !== $parsed['series'] ) {
			wp_set_object_terms( $post_id, $this->resolve_term_id( $parsed['series'], 'servantly_si_sermon_series' ), 'servantly_si_sermon_series' );
		}

		// Convert YouTube hashtags to standard WP post_tags (append, don't replace).
		if ( ! empty( $parsed['hashtags'] ) ) {
			wp_set_object_terms( $post_id, $parsed['hashtags'], 'post_tag', true );
		}
	}

	/**
	 * Resolve a term name to an existing term ID so WordPress never creates a duplicate.
	 *
	 * When wp_set_object_terms() receives a string it internally calls term_exists(), which
	 * uses a transient cache. If the cache is cold (after a purge) or two cron imports overlap,
	 * term_exists() can return false for a term that already exists and WordPress creates a
	 * second term with the same name. Passing an integer ID bypasses that lookup entirely.
	 *
	 * If multiple terms with the same name already exist (a previous duplicate), the one with
	 * the highest post count is treated as canonical and its ID is returned so future imports
	 * naturally consolidate onto it.
	 *
	 * @param string $name     Term name to resolve.
	 * @param string $taxonomy Target taxonomy slug.
	 * @return int|string      Integer term_id when the term exists, original string when it does not.
	 */
	private function resolve_term_id( string $name, string $taxonomy ) {
		if ( '' === $name ) {
			return $name;
		}

		$found = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'name'                   => $name,
				'hide_empty'             => false,
				'number'                 => 0,
				'update_term_meta_cache' => false,
			)
		);

		if ( is_wp_error( $found ) || empty( $found ) ) {
			return $name;
		}

		if ( 1 === count( $found ) ) {
			return (int) $found[0]->term_id;
		}

		// Multiple terms share this name; pick the one with the most posts as canonical.
		usort(
			$found,
			static function ( $a, $b ) {
				return (int) $b->count - (int) $a->count;
			}
		);

		return (int) $found[0]->term_id;
	}

	/**
	 * Optionally strip a leading “Pastor ” from the speaker string before assigning sermon_speaker.
	 *
	 * @param string $speaker Raw speaker from the title parser.
	 * @return string Sanitized speaker for taxonomy, or empty string.
	 */
	private function normalize_speaker_for_import( string $speaker ): string {
		$opts  = get_option( 'servantly_si_options', array() );
		$strip = ! empty( $opts['strip_pastor_prefix_on_import'] ) && '1' === $opts['strip_pastor_prefix_on_import'];

		if ( ! $strip ) {
			return $speaker;
		}

		$s = trim( $speaker );
		if ( '' === $s ) {
			return '';
		}

		$out = preg_replace( '/^Pastor\s+/iu', '', $s );

		if ( ! is_string( $out ) ) {
			return $speaker;
		}

		return sanitize_text_field( trim( $out ) );
	}

	/**
	 * Get the ID of the "Sermons" category, creating it if it doesn't exist.
	 *
	 * @return int Category ID, or 0 on failure.
	 */
	private function get_or_create_sermons_category(): int {
		$cat = get_category_by_slug( 'sermons' );

		if ( $cat instanceof WP_Term ) {
			return (int) $cat->term_id;
		}

		$result = wp_insert_category(
			array(
				'cat_name'          => __( 'Sermons', 'servantly-sermon-importer' ),
				'category_nicename' => 'sermons',
			)
		);

		return is_int( $result ) && $result > 0 ? $result : 0;
	}

	/**
	 * Build Gutenberg block content for the sermon post.
	 *
	 * @param array<string, string> $video Video data from SERVANTLY_SI_YouTube_API.
	 * @return string Post content with WP embed block and optional description paragraph.
	 */
	/**
	 * Build a clean post excerpt from parsed sermon fields and, when structured
	 * data is sparse, the opening sentence of the YouTube description.
	 *
	 * Priority:
	 *  1. Structured fields (title + scripture + speaker) when more than one present.
	 *  2. First clean sentence of the description when it is not a URL or boilerplate.
	 *  3. Just the sermon/video title — always better than a raw YouTube description.
	 *
	 * @param array<string,string> $parsed Parsed fields from parse_video_title().
	 * @param array<string,string> $video  Raw video payload from the YouTube API.
	 * @return string Plain-text excerpt, max ~160 characters.
	 */
	private function build_sermon_excerpt( array $parsed, array $video ): string {
		$opts   = get_option( 'servantly_si_options', array() );
		$source = isset( $opts['import_excerpt_source'] ) ? (string) $opts['import_excerpt_source'] : 'structured';

		if ( 'youtube_description' === $source ) {
			return substr( trim( $video['description'] ?? '' ), 0, 500 );
		}

		$parts = array_filter(
			array(
				$parsed['sermon_title'] ?? '',
				$parsed['scripture'] ?? '',
				$parsed['speaker'] ?? '',
			)
		);

		if ( count( $parts ) > 1 ) {
			return implode( ' — ', $parts );
		}

		$desc = trim( $video['description'] ?? '' );
		if ( '' !== $desc && ! preg_match( '#^https?://#', $desc ) ) {
			$sentences = preg_split( '/(?<=[.!?])\s+/u', $desc, 2 );
			$first     = $sentences[0] ?? '';
			if ( strlen( $first ) >= 20 && strlen( $first ) <= 160 ) {
				return $first;
			}
		}

		return implode( ' — ', $parts );
	}

	/**
	 * Build the post content block markup: a YouTube embed block followed by
	 * the first 500 characters of the video description as a paragraph block.
	 *
	 * @param array<string,string> $video Video payload from SERVANTLY_SI_YouTube_API.
	 * @return string Serialized block markup for post_content.
	 */
	private function build_post_content( array $video ): string {
		$url   = esc_url( $video['youtube_url'] );
		$embed = sprintf(
			'<!-- wp:embed {"url":"%1$s","type":"video","providerNameSlug":"youtube","responsive":true} -->' . "\n" .
			'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube">' .
			'<div class="wp-block-embed__wrapper">' . "\n" .
			'%1$s' . "\n" .
			'</div></figure>' . "\n" .
			'<!-- /wp:embed -->',
			$url
		);

		$description = '';
		if ( '' !== $video['description'] ) {
			$description = "\n\n" . sprintf(
				'<!-- wp:paragraph --><p>%s</p><!-- /wp:paragraph -->',
				wp_kses_post( substr( $video['description'], 0, 500 ) )
			);
		}

		return $embed . $description;
	}

	/**
	 * Convert a YouTube ISO 8601 date string to a site-local MySQL datetime.
	 *
	 * WordPress expects post_date in the site timezone. UTC values (gmdate) are
	 * interpreted as local clock time and can schedule posts hours in the future.
	 *
	 * @param string $published_at Date string from YouTube (e.g. "2024-01-15T18:00:00Z").
	 * @return string Site-local MySQL datetime or empty string.
	 */
	private function format_date( string $published_at ): string {
		if ( '' === $published_at ) {
			return '';
		}

		$timestamp = strtotime( $published_at );
		if ( ! $timestamp ) {
			return '';
		}

		// If the YouTube publish date is in the future, use now instead.
		// A future post_date with post_status='publish' causes WordPress to
		// silently schedule the post as 'future', which then publishes via
		// WP-Cron hours later in an HTTP context — triggering cache rebuilds
		// with http:// URLs on reverse-proxy hosts (mixed-content breakage).
		if ( $timestamp > time() ) {
			return current_time( 'mysql' );
		}

		return wp_date( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * How many sermons one duration backfill request asks YouTube about.
	 *
	 * YouTube's videos.list accepts 50 IDs and costs 1 quota unit per request.
	 */
	public const DURATION_BACKFILL_BATCH = 50;

	/**
	 * Save the ISO 8601 duration and the seconds used by the vertical-video filter.
	 *
	 * Existing seconds are left alone when YouTube did not return a length, so a
	 * failed lookup cannot wipe a duration that is already stored.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $iso     Raw or normalized ISO 8601 duration.
	 * @param int    $seconds Length in seconds, or -1 when unknown.
	 * @return bool True when a duration was stored.
	 */
	private function persist_duration( int $post_id, string $iso, int $seconds ): bool {
		$iso = SERVANTLY_SI_YouTube_API::normalize_iso8601_duration( $iso );
		if ( '' === $iso && $seconds > 0 ) {
			$iso = SERVANTLY_SI_YouTube_API::seconds_to_iso8601( $seconds );
		}
		if ( '' === $iso ) {
			return false;
		}

		$parsed = SERVANTLY_SI_YouTube_API::parse_iso8601_duration( $iso );
		if ( $parsed < 1 ) {
			return false;
		}

		update_post_meta( $post_id, 'sermon_duration', $iso );
		update_post_meta( $post_id, 'sermon_duration_seconds', (string) $parsed );
		delete_post_meta( $post_id, '_sermon_duration_skip' );

		return true;
	}

	/**
	 * Fetch durations for the next sermons that do not have one yet.
	 *
	 * One call is a single videos.list request (1 quota unit, up to 50 videos).
	 * Sermons YouTube no longer has a length for are marked so the next click
	 * moves on instead of asking about the same IDs forever.
	 *
	 * @return array{updated: int, remaining: int, failed: bool, error: string}
	 */
	public function backfill_duration_batch(): array {
		$query = new WP_Query(
			array(
				'post_type'              => 'post',
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'         => self::DURATION_BACKFILL_BATCH,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => false,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'     => 'sermon_video_id',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'sermon_duration',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_sermon_duration_skip',
						'compare' => 'NOT EXISTS',
					),
				),
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		$post_ids = array_map( 'intval', $query->posts );
		$found    = (int) $query->found_posts;
		if ( array() === $post_ids ) {
			return array(
				'updated'   => 0,
				'remaining' => 0,
				'failed'    => false,
				'error'     => '',
			);
		}

		update_meta_cache( 'post', $post_ids );

		$by_video = array();
		foreach ( $post_ids as $post_id ) {
			$video_id = sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_video_id', true ) );
			if ( '' === $video_id ) {
				update_post_meta( $post_id, '_sermon_duration_skip', '1' );
				continue;
			}
			$by_video[ $video_id ][] = $post_id;
		}

		if ( array() === $by_video ) {
			return array(
				'updated'   => 0,
				'remaining' => max( 0, $found - count( $post_ids ) ),
				'failed'    => false,
				'error'     => '',
			);
		}

		$shapes = $this->youtube->classify_video_ids( array_keys( $by_video ) );
		if ( is_wp_error( $shapes ) ) {
			return array(
				'updated'   => 0,
				'remaining' => $found,
				'failed'    => true,
				'error'     => $shapes->get_error_message(),
			);
		}

		$updated = 0;
		foreach ( $post_ids as $post_id ) {
			$video_id = sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_video_id', true ) );
			if ( '' === $video_id || ! isset( $shapes[ $video_id ] ) ) {
				continue;
			}
			$row   = $shapes[ $video_id ];
			$saved = $this->persist_duration(
				$post_id,
				isset( $row['duration'] ) ? (string) $row['duration'] : '',
				isset( $row['duration_seconds'] ) ? (int) $row['duration_seconds'] : -1
			);
			if ( $saved ) {
				++$updated;
				continue;
			}
			update_post_meta( $post_id, '_sermon_duration_skip', '1' );
		}

		return array(
			'updated'   => $updated,
			'remaining' => max( 0, $found - count( $post_ids ) ),
			'failed'    => false,
			'error'     => '',
		);
	}
}
