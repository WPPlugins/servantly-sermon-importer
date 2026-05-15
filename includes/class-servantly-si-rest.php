<?php
/**
 * REST API endpoints for the sermon archive page.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles two REST routes:
 *
 * GET /wp-json/servantly-si/v1/sermons  — paginated, filterable sermon list.
 * GET /wp-json/servantly-si/v1/filters  — all available filter options (speakers / books may be grouped for optgroups).
 */
class SERVANTLY_SI_REST {

	private const NAMESPACE = 'servantly-si/v1';
	private const PER_PAGE  = 12;

	/**
	 * Register REST routes. Called on `rest_api_init`.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/sermons',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_sermons' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'speaker' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'book'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'series'  => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'year'    => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'sort'    => array(
						'type'              => 'string',
						'default'           => 'date_desc',
						'enum'              => array( 'date_desc', 'date_asc', 'title_asc' ),
						'sanitize_callback' => 'sanitize_key',
					),
					'page'    => array(
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/filters',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_filters' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/live-status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_live_status' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'refresh' => array(
						'description'       => __( 'When true, bypasses the short-lived server cache at most once per cooldown window (tab refocus / fresh checks).', 'servantly-sermon-importer' ),
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * Return whether the YouTube channel is currently live streaming.
	 *
	 * Delegates to SERVANTLY_SI_Live_Detector (uploads playlist + videos.list, 2 quota units per refresh
	 * when inside a service-time window; outside the window, no YouTube call).
	 * Result is cached via transient (shorter TTL while live; see live detector).
	 * Optional ?refresh=1 clears that cache when allowed by a short site-wide
	 * cooldown so a tab that regains focus can re-query YouTube without waiting
	 * for the offline transient to expire.
	 *
	 * @param WP_REST_Request $request Request (optional refresh flag).
	 * @return WP_REST_Response
	 */
	public function get_live_status( WP_REST_Request $request ): WP_REST_Response {
		if ( $request->get_param( 'refresh' ) ) {
			$gate_key = 'servantly_si_live_status_refresh_gate';
			if ( ! get_transient( $gate_key ) ) {
				delete_transient( SERVANTLY_SI_Live_Detector::TRANSIENT_KEY );
				set_transient( $gate_key, 1, 45 );
			}
		}

		$live     = SERVANTLY_SI_Live_Detector::detect();
		$data     = $live ?? array( 'live' => false );
		$response = new WP_REST_Response( $data, 200 );

		// Tell every caching layer — server, CDN, browser — never to cache this.
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Expires', '0' );

		return $response;
	}

	/**
	 * Return a paginated, filtered list of sermons.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public function get_sermons( WP_REST_Request $request ): WP_REST_Response {
		$speaker = $request->get_param( 'speaker' );
		$book    = $request->get_param( 'book' );
		$series  = $request->get_param( 'series' );
		$year    = (int) $request->get_param( 'year' );
		$sort    = $request->get_param( 'sort' );
		$page    = (int) $request->get_param( 'page' );

		$query_args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $page,
			'category_name'  => 'sermons',
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'     => array(
				array(
					'key'     => '_sermon_hidden',
					'compare' => 'NOT EXISTS',
				),
			),
			// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);

		// Ordering.
		switch ( $sort ) {
			case 'date_asc':
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'ASC';
				break;
			case 'title_asc':
				$query_args['orderby'] = 'title';
				$query_args['order']   = 'ASC';
				break;
			default:
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'DESC';
		}

		// Year filter via date query.
		if ( $year > 0 ) {
			$query_args['date_query'] = array(
				array(
					'year' => $year,
				),
			);
		}

		// Taxonomy filters.
		$tax_query = array( 'relation' => 'AND' );

		if ( '' !== $speaker ) {
			$tax_query[] = array(
				'taxonomy' => 'servantly_si_sermon_speaker',
				'field'    => 'slug',
				'terms'    => $speaker,
			);
		}

		if ( '' !== $book ) {
			$tax_query[] = array(
				'taxonomy' => 'servantly_si_sermon_book',
				'field'    => 'slug',
				'terms'    => $book,
			);
		}

		if ( '' !== $series ) {
			$tax_query[] = array(
				'taxonomy' => 'servantly_si_sermon_series',
				'field'    => 'slug',
				'terms'    => $series,
			);
		}

		if ( count( $tax_query ) > 1 ) {
			$query_args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		}

		$query = new WP_Query( $query_args );

		$sermons = array();
		foreach ( $query->posts as $post ) {
			$sermons[] = $this->format_sermon( $post );
		}

		$response = new WP_REST_Response(
			array(
				'sermons'     => $sermons,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
				'page'        => $page,
			),
			200
		);

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Expires', '0' );

		return $response;
	}

	/**
	 * Return all available filter options (speakers, books, series, years).
	 *
	 * @return WP_REST_Response
	 */
	public function get_filters(): WP_REST_Response {
		$speakers_flat = $this->get_terms_for_filter( 'servantly_si_sermon_speaker' );
		$speakers      = $this->build_speakers_filter_payload( $speakers_flat );
		$books_flat    = $this->get_terms_for_filter( 'servantly_si_sermon_book' );
		$books         = $this->build_books_filter_payload( $books_flat );
		$series        = $this->get_terms_for_filter( 'servantly_si_sermon_series' );
		$years         = $this->get_sermon_years();

		$response = new WP_REST_Response(
			array(
				'speakers' => $speakers,
				'books'    => $books,
				'series'   => $series,
				'years'    => $years,
			),
			200
		);

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Expires', '0' );

		return $response;
	}

	/**
	 * Format a single post as a sermon data array for the REST response.
	 *
	 * @param WP_Post $post The sermon post.
	 * @return array<string, string|int>
	 */
	private function format_sermon( WP_Post $post ): array {
		$scripture   = (string) get_post_meta( $post->ID, 'sermon_scripture', true );
		$youtube_url = (string) get_post_meta( $post->ID, 'sermon_youtube_url', true );
		$thumbnail   = (string) get_post_meta( $post->ID, 'sermon_thumbnail', true );

		$speaker_terms = wp_get_post_terms( $post->ID, 'servantly_si_sermon_speaker', array( 'fields' => 'names' ) );
		$book_terms    = wp_get_post_terms( $post->ID, 'servantly_si_sermon_book', array( 'fields' => 'names' ) );
		$series_terms  = wp_get_post_terms( $post->ID, 'servantly_si_sermon_series', array( 'fields' => 'names' ) );

		$speaker = ! is_wp_error( $speaker_terms ) && ! empty( $speaker_terms ) ? $speaker_terms[0] : '';
		$book    = ! is_wp_error( $book_terms ) && ! empty( $book_terms ) ? $book_terms[0] : '';
		$series  = ! is_wp_error( $series_terms ) && ! empty( $series_terms ) ? $series_terms[0] : '';

		return array(
			'id'          => $post->ID,
			'title'       => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'permalink'   => get_permalink( $post ),
			'thumbnail'   => esc_url( $thumbnail ),
			'scripture'   => sanitize_text_field( $scripture ),
			'speaker'     => sanitize_text_field( $speaker ),
			'book'        => sanitize_text_field( $book ),
			'series'      => sanitize_text_field( $series ),
			'youtube_url' => esc_url( $youtube_url ),
			'date'        => get_the_date( 'm/d/Y', $post ),
			'year'        => (int) get_the_date( 'Y', $post ),
		);
	}

	/**
	 * Get taxonomy terms formatted for a filter dropdown.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<int, array{label: string, slug: string}>
	 */
	private function get_terms_for_filter( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$options = array();
		foreach ( $terms as $term ) {
			$options[] = array(
				'label' => $term->name,
				'slug'  => $term->slug,
			);
		}

		return $options;
	}

	/**
	 * Flat speaker list, or grouped blocks for the archive filter (optgroups in JS).
	 *
	 * @param array<int, array{label: string, slug: string}> $flat_options Alphabetical options from get_terms.
	 * @return array<int, array{label: string, slug: string}|array{group: string, options: array<int, array{label: string, slug: string}>}>
	 */
	private function build_speakers_filter_payload( array $flat_options ): array {
		$opts   = get_option( 'servantly_si_options', array() );
		$senior = isset( $opts['speaker_priority_senior'] ) ? trim( (string) $opts['speaker_priority_senior'] ) : '';
		$assoc  = isset( $opts['speaker_priority_associates'] ) && is_array( $opts['speaker_priority_associates'] )
			? $opts['speaker_priority_associates']
			: array();

		if ( '' === $senior && empty( $assoc ) ) {
			return $flat_options;
		}

		$used_slugs = array();
		$grouped    = array();

		if ( '' !== $senior ) {
			$match = $this->find_speaker_option_by_priority_line( $senior, $flat_options );
			if ( null !== $match ) {
				$used_slugs[ $match['slug'] ] = true;
				$grouped[]                    = array(
					'group'   => __( 'Senior Pastor', 'servantly-sermon-importer' ),
					'options' => array( $match ),
				);
			}
		}

		$assoc_opts = array();
		foreach ( $assoc as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			$match = $this->find_speaker_option_by_priority_line( $line, $flat_options );
			if ( null !== $match && empty( $used_slugs[ $match['slug'] ] ) ) {
				$used_slugs[ $match['slug'] ] = true;
				$assoc_opts[]                 = $match;
			}
		}
		if ( ! empty( $assoc_opts ) ) {
			$grouped[] = array(
				'group'   => __( 'Associate Pastor', 'servantly-sermon-importer' ),
				'options' => $assoc_opts,
			);
		}

		$rest = array();
		foreach ( $flat_options as $opt ) {
			if ( empty( $used_slugs[ $opt['slug'] ] ) ) {
				$rest[] = $opt;
			}
		}
		if ( ! empty( $rest ) ) {
			$grouped[] = array(
				'group'   => __( 'All Speakers', 'servantly-sermon-importer' ),
				'options' => $rest,
			);
		}

		return ! empty( $grouped ) ? $grouped : $flat_options;
	}

	/**
	 * Match a settings line to a speaker option (label case-insensitive or slug).
	 *
	 * @param string                                         $line    Single line from settings.
	 * @param array<int, array{label: string, slug: string}> $options Flat speaker options.
	 * @return array{label: string, slug: string}|null
	 */
	private function find_speaker_option_by_priority_line( string $line, array $options ): ?array {
		$line = trim( $line );
		if ( '' === $line ) {
			return null;
		}

		foreach ( $options as $opt ) {
			if ( $opt['slug'] === $line ) {
				return $opt;
			}
			if ( function_exists( 'mb_strtolower' ) ) {
				if ( mb_strtolower( $opt['label'], 'UTF-8' ) === mb_strtolower( $line, 'UTF-8' ) ) {
					return $opt;
				}
			} elseif ( 0 === strcasecmp( $opt['label'], $line ) ) {
				return $opt;
			}
		}

		$slug_guess = sanitize_title( $line );
		if ( '' !== $slug_guess ) {
			foreach ( $options as $opt ) {
				if ( $opt['slug'] === $slug_guess ) {
					return $opt;
				}
			}
		}

		return null;
	}

	/**
	 * Protestant canon, Old Testament display order (for filter dropdown).
	 *
	 * @return string[]
	 */
	private function get_ot_book_canon_names(): array {
		return array(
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
		);
	}

	/**
	 * Protestant canon, New Testament display order (for filter dropdown).
	 *
	 * @return string[]
	 */
	private function get_nt_book_canon_names(): array {
		return array(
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
		);
	}

	/**
	 * Normalize a Bible book label for canon matching (lowercase, aliases).
	 *
	 * @param string $label Term name or canonical title.
	 * @return string Lowercase normalized key.
	 */
	private function normalize_book_label_key( string $label ): string {
		$s = trim( wp_strip_all_tags( $label ) );
		if ( function_exists( 'mb_strtolower' ) ) {
			$s = mb_strtolower( $s, 'UTF-8' );
		} else {
			$s = strtolower( $s );
		}
		$s = preg_replace( '/\s+/', ' ', $s );

		static $aliases = array(
			'song of songs'         => 'song of solomon',
			'canticle of canticles' => 'song of solomon',
			'psalm'                 => 'psalms',
			'i samuel'              => '1 samuel',
			'first samuel'          => '1 samuel',
			'ii samuel'             => '2 samuel',
			'second samuel'         => '2 samuel',
			'i kings'               => '1 kings',
			'first kings'           => '1 kings',
			'ii kings'              => '2 kings',
			'second kings'          => '2 kings',
			'i chronicles'          => '1 chronicles',
			'first chronicles'      => '1 chronicles',
			'ii chronicles'         => '2 chronicles',
			'second chronicles'     => '2 chronicles',
			'i corinthians'         => '1 corinthians',
			'first corinthians'     => '1 corinthians',
			'ii corinthians'        => '2 corinthians',
			'second corinthians'    => '2 corinthians',
			'i thessalonians'       => '1 thessalonians',
			'first thessalonians'   => '1 thessalonians',
			'ii thessalonians'      => '2 thessalonians',
			'second thessalonians'  => '2 thessalonians',
			'i timothy'             => '1 timothy',
			'first timothy'         => '1 timothy',
			'ii timothy'            => '2 timothy',
			'second timothy'        => '2 timothy',
			'i peter'               => '1 peter',
			'first peter'           => '1 peter',
			'ii peter'              => '2 peter',
			'second peter'          => '2 peter',
			'i john'                => '1 john',
			'first john'            => '1 john',
			'ii john'               => '2 john',
			'second john'           => '2 john',
			'iii john'              => '3 john',
			'third john'            => '3 john',
			'apocalypse'            => 'revelation',
			'apocalypse of john'    => 'revelation',
			'revelations'           => 'revelation',
		);

		if ( isset( $aliases[ $s ] ) ) {
			$s = $aliases[ $s ];
		}

		return $s;
	}

	/**
	 * Find an unused book option matching a canonical Protestant name.
	 *
	 * @param string                                         $canon_name Standard book title (e.g. "1 Samuel").
	 * @param array<int, array{label: string, slug: string}> $flat       All sermon_book terms.
	 * @param array<string, true>                            $used_slugs Slugs already assigned.
	 * @return array{label: string, slug: string}|null
	 */
	private function find_book_option_for_canonical_name( string $canon_name, array $flat, array &$used_slugs ): ?array {
		$canon_name = trim( $canon_name );
		if ( '' === $canon_name ) {
			return null;
		}

		$key_target  = $this->normalize_book_label_key( $canon_name );
		$slug_target = sanitize_title( $canon_name );

		foreach ( $flat as $opt ) {
			if ( ! empty( $used_slugs[ $opt['slug'] ] ) ) {
				continue;
			}
			if ( '' !== $slug_target && $opt['slug'] === $slug_target ) {
				return $opt;
			}
			if ( $this->normalize_book_label_key( $opt['label'] ) === $key_target ) {
				return $opt;
			}
			$slug_from_label = sanitize_title( $opt['label'] );
			if ( '' !== $slug_target && $slug_from_label === $slug_target ) {
				return $opt;
			}
		}

		return null;
	}

	/**
	 * Group sermon_book filter options: Old Testament, New Testament, then other terms A–Z.
	 *
	 * @param array<int, array{label: string, slug: string}> $flat_options From get_terms_for_filter.
	 * @return array<int, array{label: string, slug: string}|array{group: string, options: array<int, array{label: string, slug: string}>}>
	 */
	private function build_books_filter_payload( array $flat_options ): array {
		if ( empty( $flat_options ) ) {
			return array();
		}

		$used_slugs = array();
		$ot_opts    = array();
		foreach ( $this->get_ot_book_canon_names() as $canon ) {
			$match = $this->find_book_option_for_canonical_name( $canon, $flat_options, $used_slugs );
			if ( null !== $match ) {
				$used_slugs[ $match['slug'] ] = true;
				$ot_opts[]                    = $match;
			}
		}

		$nt_opts = array();
		foreach ( $this->get_nt_book_canon_names() as $canon ) {
			$match = $this->find_book_option_for_canonical_name( $canon, $flat_options, $used_slugs );
			if ( null !== $match ) {
				$used_slugs[ $match['slug'] ] = true;
				$nt_opts[]                    = $match;
			}
		}

		$rest = array();
		foreach ( $flat_options as $opt ) {
			if ( empty( $used_slugs[ $opt['slug'] ] ) ) {
				$rest[] = $opt;
			}
		}
		if ( ! empty( $rest ) ) {
			usort(
				$rest,
				static function ( array $a, array $b ): int {
					return strnatcasecmp( $a['label'], $b['label'] );
				}
			);
		}

		$grouped = array();
		if ( ! empty( $ot_opts ) ) {
			$grouped[] = array(
				'group'   => __( 'Old Testament', 'servantly-sermon-importer' ),
				'options' => $ot_opts,
			);
		}
		if ( ! empty( $nt_opts ) ) {
			$grouped[] = array(
				'group'   => __( 'New Testament', 'servantly-sermon-importer' ),
				'options' => $nt_opts,
			);
		}
		if ( ! empty( $rest ) ) {
			$grouped[] = array(
				'group'   => __( 'Other books', 'servantly-sermon-importer' ),
				'options' => $rest,
			);
		}

		return ! empty( $grouped ) ? $grouped : $flat_options;
	}

	/**
	 * Get the list of years that have at least one published sermon.
	 *
	 * @return int[]
	 */
	private function get_sermon_years(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT YEAR(p.post_date)
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
				INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
				WHERE p.post_status = %s
				AND p.post_type = %s
				AND tt.taxonomy = %s
				AND t.slug = %s
				ORDER BY YEAR(p.post_date) DESC",
				'publish',
				'post',
				'category',
				'sermons'
			)
		);

		return array_map( 'intval', $results );
	}
}
