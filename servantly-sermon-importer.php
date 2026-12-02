<?php
/**
 * Plugin bootstrap file.
 *
 * @package Servantly_Sermon_Importer
 *
 * Plugin Name:       Servantly Sermon Archive with YouTube Import and Live Detection
 * Plugin URI:        https://servantly.org
 * Description:       Pulls videos from the YouTube channel you connect (any church or ministry) and imports them as standard WordPress posts in the Sermons category, with custom taxonomies compatible with Search & Filter.
 * Version:           2.3.11
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WhoKnew.io
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       servantly-sermon-importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Reverse-proxy HTTPS detection — must run before WordPress generates any URLs.
 *
 * Hosts like SiteGround, WP Engine, and Cloudflare terminate SSL at a load
 * balancer and forward requests to PHP over plain HTTP. Without this,
 * is_ssl() returns false during WP-Cron runs, causing caching plugins to
 * preload pages with http:// asset URLs (mixed-content breakage).
 */
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
$servantly_si_forwarded_proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? strtolower( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) : '';
if ( ! is_ssl() && 'https' === $servantly_si_forwarded_proto ) {
	$_SERVER['HTTPS'] = 'on';
}
unset( $servantly_si_forwarded_proto );

define( 'SERVANTLY_SI_VERSION', '2.3.11' );
define( 'SERVANTLY_SI_FILE', __FILE__ );
define( 'SERVANTLY_SI_DIR', plugin_dir_path( __FILE__ ) );
define( 'SERVANTLY_SI_URL', plugin_dir_url( __FILE__ ) );

require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-api-error-log.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-comments-policy.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-youtube-api.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-title-parser.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-title-map.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-importer.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-admin.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-palettes.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-rest.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-template.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-scheduler.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-live-detector.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-shortcode.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-watch.php';
require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-schema.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SERVANTLY_SI_DIR . 'includes/class-servantly-si-cli.php';
	SERVANTLY_SI_CLI::register();
}

/**
 * Protestant canon in reading order: 39 Old Testament books, then 27 New Testament books.
 *
 * @return array{old: string[], new: string[]}
 */
function servantly_si_bible_canon_groups(): array {
	return array(
		'old' => array(
			'Genesis',
			'Exodus',
			'Leviticus',
			'Numbers',
			'Deuteronomy',
			'Joshua',
			'Judges',
			'Ruth',
			'1 Samuel',
			'2 Samuel',
			'1 Kings',
			'2 Kings',
			'1 Chronicles',
			'2 Chronicles',
			'Ezra',
			'Nehemiah',
			'Esther',
			'Job',
			'Psalms',
			'Proverbs',
			'Ecclesiastes',
			'Song of Solomon',
			'Isaiah',
			'Jeremiah',
			'Lamentations',
			'Ezekiel',
			'Daniel',
			'Hosea',
			'Joel',
			'Amos',
			'Obadiah',
			'Jonah',
			'Micah',
			'Nahum',
			'Habakkuk',
			'Zephaniah',
			'Haggai',
			'Zechariah',
			'Malachi',
		),
		'new' => array(
			'Matthew',
			'Mark',
			'Luke',
			'John',
			'Acts',
			'Romans',
			'1 Corinthians',
			'2 Corinthians',
			'Galatians',
			'Ephesians',
			'Philippians',
			'Colossians',
			'1 Thessalonians',
			'2 Thessalonians',
			'1 Timothy',
			'2 Timothy',
			'Titus',
			'Philemon',
			'Hebrews',
			'James',
			'1 Peter',
			'2 Peter',
			'1 John',
			'2 John',
			'3 John',
			'Jude',
			'Revelation',
		),
	);
}

/**
 * Register custom taxonomies against the standard 'post' type.
 *
 * Slugs must match whatever Search & Filter is configured to use.
 */
function servantly_si_register_taxonomies(): void {
	register_taxonomy(
		'servantly_si_sermon_speaker',
		'post',
		array(
			'labels'            => array(
				'name'          => __( 'Speakers', 'servantly-sermon-importer' ),
				'singular_name' => __( 'Speaker', 'servantly-sermon-importer' ),
				'search_items'  => __( 'Search Speakers', 'servantly-sermon-importer' ),
				'all_items'     => __( 'All Speakers', 'servantly-sermon-importer' ),
				'edit_item'     => __( 'Edit Speaker', 'servantly-sermon-importer' ),
				'update_item'   => __( 'Update Speaker', 'servantly-sermon-importer' ),
				'add_new_item'  => __( 'Add New Speaker', 'servantly-sermon-importer' ),
				'new_item_name' => __( 'New Speaker Name', 'servantly-sermon-importer' ),
				'menu_name'     => __( 'Speakers', 'servantly-sermon-importer' ),
			),
			'public'            => true,
			'show_in_rest'      => true,
			'hierarchical'      => false,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => 'sermon-speaker' ),
		)
	);

	register_taxonomy(
		'servantly_si_sermon_book',
		'post',
		array(
			'labels'            => array(
				'name'          => __( 'Bible Books', 'servantly-sermon-importer' ),
				'singular_name' => __( 'Bible Book', 'servantly-sermon-importer' ),
				'search_items'  => __( 'Search Bible Books', 'servantly-sermon-importer' ),
				'all_items'     => __( 'All Bible Books', 'servantly-sermon-importer' ),
				'edit_item'     => __( 'Edit Bible Book', 'servantly-sermon-importer' ),
				'update_item'   => __( 'Update Bible Book', 'servantly-sermon-importer' ),
				'add_new_item'  => __( 'Add New Bible Book', 'servantly-sermon-importer' ),
				'new_item_name' => __( 'New Bible Book Name', 'servantly-sermon-importer' ),
				'menu_name'     => __( 'Bible Books', 'servantly-sermon-importer' ),
			),
			'public'            => true,
			'show_in_rest'      => true,
			'hierarchical'      => false,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => 'sermon-book' ),
		)
	);

	register_taxonomy(
		'servantly_si_sermon_series',
		'post',
		array(
			'labels'            => array(
				'name'          => __( 'Series', 'servantly-sermon-importer' ),
				'singular_name' => __( 'Series', 'servantly-sermon-importer' ),
				'search_items'  => __( 'Search Series', 'servantly-sermon-importer' ),
				'all_items'     => __( 'All Series', 'servantly-sermon-importer' ),
				'edit_item'     => __( 'Edit Series', 'servantly-sermon-importer' ),
				'update_item'   => __( 'Update Series', 'servantly-sermon-importer' ),
				'add_new_item'  => __( 'Add New Series', 'servantly-sermon-importer' ),
				'new_item_name' => __( 'New Series Name', 'servantly-sermon-importer' ),
				'menu_name'     => __( 'Series', 'servantly-sermon-importer' ),
			),
			'public'            => true,
			'show_in_rest'      => true,
			'hierarchical'      => true,
			'show_admin_column' => true,
			'rewrite'           => array( 'slug' => 'sermon-series' ),
		)
	);
}
add_action( 'init', 'servantly_si_register_taxonomies' );

/**
 * Register post meta fields used by sermon posts.
 */
function servantly_si_register_meta(): void {
	$string_fields = array(
		'sermon_youtube_url',
		'sermon_video_id',
		'sermon_scripture',
		'sermon_thumbnail',
		'sermon_embed_url',
		// Download resource fields.
		'sermon_mp3_enabled',
		'sermon_mp3_url',
		'sermon_notes_enabled',
		'sermon_notes_type',
		'sermon_notes_pdf_url',
		'sermon_transcript_enabled',
		'sermon_transcript_type',
		'sermon_transcript_pdf_url',
	);

	foreach ( $string_fields as $key ) {
		register_post_meta(
			'post',
			$key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	register_post_meta(
		'post',
		'sermon_is_vertical',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => static function ( $value ): string {
				return '1' === (string) $value ? '1' : '0';
			},
			'auth_callback'     => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		)
	);

	register_post_meta(
		'post',
		'sermon_duration_seconds',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		)
	);

	register_post_meta(
		'post',
		'transcript_word_count',
		array(
			'type'              => 'integer',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => 'absint',
			'auth_callback'     => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		)
	);

	// ISO 8601 length from YouTube contentDetails.duration, for example PT48M12S.
	// sermon_duration_seconds stays in place for the vertical-video filter.
	register_post_meta(
		'post',
		'sermon_duration',
		array(
			'type'              => 'string',
			'single'            => true,
			'show_in_rest'      => true,
			'sanitize_callback' => array( 'SERVANTLY_SI_YouTube_API', 'normalize_iso8601_duration' ),
			'auth_callback'     => static function (): bool {
				return current_user_can( 'edit_posts' );
			},
		)
	);

	// HTML/text fields — sanitize but allow HTML tags.
	foreach ( array( 'sermon_description', 'sermon_notes_html', 'sermon_transcript_html' ) as $html_key ) {
		register_post_meta(
			'post',
			$html_key,
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'wp_kses_post',
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}
}
add_action( 'init', 'servantly_si_register_meta' );

/**
 * Word count of a saved sermon transcript.
 *
 * Tags and the "About this transcript" note are not part of the sermon.
 *
 * @param string $html Transcript HTML.
 * @return int
 */
function servantly_si_transcript_word_count( string $html ): int {
	$html = (string) preg_replace(
		'/<div\b[^>]*>\s*<p\b[^>]*>\s*About this transcript\s*<\/p>.*?<\/div>/is',
		'',
		$html
	);
	$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	if ( '' === $text ) {
		return 0;
	}

	$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
	return is_array( $words ) ? count( $words ) : 0;
}

/**
 * Keep transcript_word_count in step with the transcript that was just saved.
 *
 * @param int    $meta_id    Meta row ID.
 * @param int    $post_id    Post ID.
 * @param string $meta_key   Meta key.
 * @param mixed  $meta_value Saved value.
 */
function servantly_si_sync_transcript_word_count( $meta_id, $post_id, $meta_key, $meta_value ): void {
	unset( $meta_id );
	if ( 'sermon_transcript_html' !== $meta_key ) {
		return;
	}

	$count = servantly_si_transcript_word_count( (string) $meta_value );
	if ( $count > 0 ) {
		update_post_meta( (int) $post_id, 'transcript_word_count', $count );
		return;
	}

	delete_post_meta( (int) $post_id, 'transcript_word_count' );
}
add_action( 'added_post_meta', 'servantly_si_sync_transcript_word_count', 10, 4 );
add_action( 'updated_post_meta', 'servantly_si_sync_transcript_word_count', 10, 4 );

/**
 * Drop the count when the transcript itself is removed.
 *
 * @param array<int> $meta_ids Deleted meta row IDs.
 * @param int        $post_id  Post ID.
 * @param string     $meta_key Meta key.
 */
function servantly_si_clear_transcript_word_count( $meta_ids, $post_id, $meta_key ): void {
	unset( $meta_ids );
	if ( 'sermon_transcript_html' !== $meta_key ) {
		return;
	}
	delete_post_meta( (int) $post_id, 'transcript_word_count' );
}
add_action( 'deleted_post_meta', 'servantly_si_clear_transcript_word_count', 10, 3 );

/**
 * Count words for sermons that already have a transcript.
 */
function servantly_si_backfill_transcript_word_counts(): void {
	if ( get_option( 'servantly_si_transcript_word_count_backfill' ) ) {
		return;
	}

	$post_ids = get_posts(
		array(
			'post_type'              => 'post',
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'sermon_transcript_html',
					'compare' => 'EXISTS',
				),
			),
		)
	);

	foreach ( $post_ids as $post_id ) {
		$html  = (string) get_post_meta( (int) $post_id, 'sermon_transcript_html', true );
		$count = servantly_si_transcript_word_count( $html );
		if ( $count > 0 ) {
			update_post_meta( (int) $post_id, 'transcript_word_count', $count );
		} else {
			delete_post_meta( (int) $post_id, 'transcript_word_count' );
		}
	}

	update_option( 'servantly_si_transcript_word_count_backfill', '1', false );
}
add_action( 'admin_init', 'servantly_si_backfill_transcript_word_counts' );

/**
 * Meta query clause that drops vertical sermons when the setting is on.
 *
 * Unclassified posts (no sermon_is_vertical yet) stay visible. Horizontal
 * videos stay visible at any length. Scope "short" also keeps vertical videos
 * longer than YouTube's 3-minute Shorts cap.
 *
 * @return array<string, mixed> Empty when hiding is off.
 */
function servantly_si_vertical_meta_clause(): array {
	$opts = get_option( 'servantly_si_options', array() );
	if ( ! is_array( $opts ) || empty( $opts['hide_vertical_videos'] ) || '1' !== (string) $opts['hide_vertical_videos'] ) {
		return array();
	}

	$scope = isset( $opts['hide_vertical_scope'] ) ? sanitize_key( (string) $opts['hide_vertical_scope'] ) : 'short';
	if ( ! in_array( $scope, array( 'short', 'all' ), true ) ) {
		$scope = 'short';
	}

	$not_vertical = array(
		'relation' => 'OR',
		array(
			'key'     => 'sermon_is_vertical',
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => 'sermon_is_vertical',
			'value'   => '1',
			'compare' => '!=',
		),
	);

	if ( 'all' === $scope ) {
		return $not_vertical;
	}

	return array(
		'relation' => 'OR',
		$not_vertical,
		array(
			'relation' => 'AND',
			array(
				'key'     => 'sermon_is_vertical',
				'value'   => '1',
				'compare' => '=',
			),
			array(
				'key'     => 'sermon_duration_seconds',
				'value'   => SERVANTLY_SI_YouTube_API::VERTICAL_SHORT_MAX_SECONDS,
				'type'    => 'NUMERIC',
				'compare' => '>',
			),
		),
		array(
			'relation' => 'AND',
			array(
				'key'     => 'sermon_is_vertical',
				'value'   => '1',
				'compare' => '=',
			),
			array(
				'key'     => 'sermon_duration_seconds',
				'compare' => 'NOT EXISTS',
			),
		),
	);
}

/**
 * Whether a video with this shape is hidden from sermon listings.
 *
 * Must agree with servantly_si_vertical_meta_clause(): unclassified videos stay
 * visible, and scope "short" keeps vertical videos of unknown length.
 *
 * @param string $is_vertical      '1', '0', or '' when unknown.
 * @param int    $duration_seconds Length in seconds, or -1 when unknown.
 */
function servantly_si_is_hidden_vertical( string $is_vertical, int $duration_seconds ): bool {
	$opts = get_option( 'servantly_si_options', array() );
	if ( ! is_array( $opts ) || empty( $opts['hide_vertical_videos'] ) || '1' !== (string) $opts['hide_vertical_videos'] ) {
		return false;
	}
	if ( '1' !== $is_vertical ) {
		return false;
	}

	$scope = isset( $opts['hide_vertical_scope'] ) ? sanitize_key( (string) $opts['hide_vertical_scope'] ) : 'short';
	if ( 'all' === $scope ) {
		return true;
	}

	return $duration_seconds >= 0 && $duration_seconds <= SERVANTLY_SI_YouTube_API::VERTICAL_SHORT_MAX_SECONDS;
}

/**
 * Append the vertical-video exclusion to a sermon WP_Query argument list.
 *
 * @param array<string, mixed> $args Query arguments.
 * @return array<string, mixed>
 */
function servantly_si_merge_vertical_meta_query( array $args ): array {
	$clause = servantly_si_vertical_meta_clause();
	if ( array() === $clause ) {
		return $args;
	}

	// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	if ( empty( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
		$args['meta_query'] = array( $clause );
		return $args;
	}

	$args['meta_query'][] = $clause;
	if ( ! isset( $args['meta_query']['relation'] ) ) {
		$args['meta_query']['relation'] = 'AND';
	}
	// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

	return $args;
}

/**
 * The 640px version of a full-size YouTube thumbnail, for small cards.
 *
 * YouTube always has the 640px "sddefault" image when it has "maxresdefault",
 * so only that swap is made. It is letterboxed to 4:3, so use it only in
 * 16:9 boxes that crop to cover. Any other URL is returned unchanged.
 *
 * @param string $url Stored sermon thumbnail URL.
 * @return string
 */
function servantly_si_card_thumbnail( string $url ): string {
	return (string) preg_replace( '#^(https://i\.ytimg\.com/vi(?:_webp)?/[A-Za-z0-9_-]+/)maxresdefault(_live)?\.(jpg|webp)#', '$1sddefault$2.$3', $url );
}

/**
 * YouTube thumbnail URLs for a video, largest first.
 *
 * The maxresdefault image is listed first. sddefault and hqdefault follow so a
 * consumer can use the next image when the larger one does not exist. A stored
 * thumbnail that is not already one of those three is appended.
 *
 * @param string $video_id YouTube video ID.
 * @param string $stored   sermon_thumbnail value, if any.
 * @return array<int, string>
 */
function servantly_si_youtube_thumbnail_urls( string $video_id, string $stored = '' ): array {
	$urls     = array();
	$video_id = sanitize_text_field( $video_id );
	if ( preg_match( '/^[A-Za-z0-9_-]{6,64}$/', $video_id ) ) {
		$id = rawurlencode( $video_id );
		foreach ( array( 'maxresdefault', 'sddefault', 'hqdefault' ) as $size ) {
			$urls[] = 'https://i.ytimg.com/vi/' . $id . '/' . $size . '.jpg';
		}
	}

	$stored = esc_url_raw( trim( $stored ) );
	if ( '' !== $stored && ! in_array( $stored, $urls, true ) ) {
		$urls[] = $stored;
	}

	return $urls;
}

/**
 * Readable sermon length for cards and the single sermon page.
 *
 * Uses the stored seconds when present, otherwise the ISO 8601 duration.
 *
 * @param int $post_id Sermon post ID.
 * @return string Label such as "48 min", or '' when the length is unknown.
 */
function servantly_si_duration_label_for_post( int $post_id ): string {
	$seconds = get_post_meta( $post_id, 'sermon_duration_seconds', true );
	if ( ! is_numeric( $seconds ) || (int) $seconds < 1 ) {
		$seconds = SERVANTLY_SI_YouTube_API::parse_iso8601_duration( (string) get_post_meta( $post_id, 'sermon_duration', true ) );
	}

	return SERVANTLY_SI_YouTube_API::format_duration_label( (int) $seconds );
}

/**
 * Queue a background pass that stores shape and length on existing sermons.
 */
function servantly_si_schedule_vertical_classify(): void {
	if ( wp_next_scheduled( 'servantly_si_classify_vertical_batch' ) ) {
		return;
	}
	wp_schedule_single_event( time() + 1, 'servantly_si_classify_vertical_batch' );
}

/**
 * Classify one or more batches of sermons that do not yet have a vertical flag.
 *
 * Stops after about 20 seconds and reschedules when sermons remain, so a large
 * library does not run inside a single request.
 */
function servantly_si_run_vertical_classify_batch(): void {
	$opts = get_option( 'servantly_si_options', array() );
	if ( ! is_array( $opts ) || empty( $opts['hide_vertical_videos'] ) || '1' !== (string) $opts['hide_vertical_videos'] ) {
		return;
	}
	if ( empty( $opts['api_key'] ) || empty( $opts['channel_id'] ) ) {
		return;
	}

	$lock_key = 'servantly_si_vertical_classify_lock';
	$expiry   = time() + ( 2 * MINUTE_IN_SECONDS );
	if ( ! add_option( $lock_key, $expiry, '', 'no' ) ) {
		$existing = get_option( $lock_key );
		if ( is_numeric( $existing ) && (int) $existing > time() ) {
			return;
		}
		delete_option( $lock_key );
		if ( ! add_option( $lock_key, $expiry, '', 'no' ) ) {
			return;
		}
	}

	$updated_any = false;
	$remaining   = 0;
	$failed      = false;

	try {
		$importer = new SERVANTLY_SI_Importer(
			new SERVANTLY_SI_YouTube_API( (string) $opts['api_key'], (string) $opts['channel_id'] ),
			new SERVANTLY_SI_Title_Parser()
		);
		$started  = time();

		do {
			$batch = $importer->classify_next_batch();
			if ( $batch['updated'] > 0 ) {
				$updated_any = true;
			}
			$remaining = (int) $batch['remaining'];
			$failed    = ! empty( $batch['failed'] );
			if ( $failed || $remaining < 1 ) {
				break;
			}
		} while ( ( time() - $started ) < 20 );

		if ( $updated_any ) {
			$importer->purge_listing_caches();
		}
	} finally {
		delete_option( $lock_key );
	}

	if ( $failed || $remaining > 0 ) {
		wp_schedule_single_event( time() + ( $failed ? 5 * MINUTE_IN_SECONDS : 30 ), 'servantly_si_classify_vertical_batch' );
	}
}
add_action( 'servantly_si_classify_vertical_batch', 'servantly_si_run_vertical_classify_batch' );

/**
 * Boot the admin class on admin requests only.
 * A single shared instance handles both settings registration and the menu page.
 *
 * @return SERVANTLY_SI_Admin
 */
function servantly_si_boot_admin(): SERVANTLY_SI_Admin {
	static $admin = null;

	if ( null === $admin ) {
		$admin = new SERVANTLY_SI_Admin();
	}

	return $admin;
}

add_action(
	'admin_init',
	function (): void {
		servantly_si_boot_admin()->register();
	}
);

add_action(
	'admin_menu',
	function (): void {
		servantly_si_boot_admin()->add_menu_page();
	}
);

// Load WP media library scripts on the plugin's Manage Sermons tab.
add_action(
	'admin_enqueue_scripts',
	function ( string $hook ): void {
		if ( 'toplevel_page_servantly-sermon-importer' !== $hook ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['tab'] ) && 'manage' !== sanitize_key( $_GET['tab'] ) ) {
			return;
		}
		wp_enqueue_media();
	}
);

// REST API.
add_action(
	'rest_api_init',
	function (): void {
		( new SERVANTLY_SI_REST() )->register_routes();
	}
);

// Page template + asset loading.
( new SERVANTLY_SI_Template() )->register();

// VideoObject schema and social sharing images.
( new SERVANTLY_SI_Schema() )->register();

// Homepage hero shortcode.
( new SERVANTLY_SI_Shortcode() )->register();

// Watch Online page shortcode.
( new SERVANTLY_SI_Watch() )->register();

// Auto-import scheduler — boots on every request so WP-Cron can fire.
add_action(
	'init',
	static function (): void {
		$opts      = get_option( 'servantly_si_options', array() );
		$api_key   = $opts['api_key'] ?? '';
		$ch_id     = $opts['channel_id'] ?? '';
		$scheduler = new SERVANTLY_SI_Scheduler(
			new SERVANTLY_SI_YouTube_API( $api_key, $ch_id ),
			new SERVANTLY_SI_Title_Parser()
		);
		$scheduler->init();
	}
);

// Clear cron events on plugin deactivation.
register_deactivation_hook( SERVANTLY_SI_FILE, array( 'SERVANTLY_SI_Scheduler', 'unschedule' ) );
register_deactivation_hook(
	SERVANTLY_SI_FILE,
	static function (): void {
		wp_unschedule_hook( 'servantly_si_classify_vertical_batch' );
	}
);

// Optional comment / ping control (Settings → Comments policy).
add_action( 'plugins_loaded', array( 'SERVANTLY_SI_Comments_Policy', 'init' ), 5 );
