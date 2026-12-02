<?php
/**
 * VideoObject structured data and social sharing images for sermon posts.
 *
 * When Yoast SEO is active the VideoObject is added to Yoast's graph. Otherwise
 * the same object is printed once, from wp_head. Social images use the sermon's
 * YouTube thumbnail through Yoast or Rank Math when one of those is active.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sermon VideoObject schema and og:image / twitter:image.
 */
class SERVANTLY_SI_Schema {

	/**
	 * True once this request has already output the VideoObject.
	 *
	 * @var bool
	 */
	private bool $emitted = false;

	/**
	 * True once a footer fallback has been scheduled.
	 *
	 * @var bool
	 */
	private bool $footer_waiting = false;

	/**
	 * Register schema and social-image hooks.
	 */
	public function register(): void {
		add_filter( 'wpseo_schema_graph', array( $this, 'filter_yoast_graph' ), 11 );
		add_action( 'wp_head', array( $this, 'print_video_schema' ), 99 );
		add_filter( 'wpseo_opengraph_image', array( $this, 'filter_social_image' ) );
		add_filter( 'wpseo_twitter_image', array( $this, 'filter_social_image' ) );
		add_filter( 'rank_math/opengraph/facebook/image', array( $this, 'filter_social_image' ) );
		add_filter( 'rank_math/opengraph/twitter/image', array( $this, 'filter_social_image' ) );
		add_action( 'wp_head', array( $this, 'print_social_images' ), 5 );
	}

	/**
	 * Add the sermon VideoObject to Yoast's existing graph.
	 *
	 * @param mixed $graph Schema pieces Yoast is about to print.
	 * @return mixed
	 */
	public function filter_yoast_graph( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}

		$post = $this->viewed_sermon();
		if ( ! $post || post_password_required( $post ) ) {
			return $graph;
		}

		$permalink = get_permalink( $post );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return $graph;
		}

		$video_schema_id = $permalink . '#video';
		foreach ( $graph as $piece ) {
			if ( is_array( $piece ) && isset( $piece['@id'] ) && (string) $piece['@id'] === $video_schema_id ) {
				$this->emitted = true;
				return $graph;
			}
		}

		$webpage_id = $this->find_piece_id( $graph, array( 'WebPage' ) );
		if ( '' === $webpage_id ) {
			$webpage_id = $permalink;
		}

		$publisher_id = $this->find_piece_id( $graph, array( 'Organization' ) );
		if ( '' === $publisher_id ) {
			$publisher_id = $this->publisher_reference( $graph );
		}
		if ( '' === $publisher_id ) {
			$publisher_id = $this->organization_id();
		}

		$piece = $this->build_video_piece( $post, $webpage_id, $publisher_id );
		if ( null === $piece ) {
			return $graph;
		}

		$graph         = $this->attach_video_property( $graph, (string) $piece['@id'] );
		$graph[]       = $piece;
		$this->emitted = true;

		return $graph;
	}

	/**
	 * Print the VideoObject when Yoast did not add it to its graph.
	 */
	public function print_video_schema(): void {
		if ( $this->emitted ) {
			return;
		}

		// Yoast normally builds its graph inside wpseo_head, early on wp_head.
		// If that action has not run yet, wait so we do not print a second block.
		if ( defined( 'WPSEO_VERSION' ) && ! did_action( 'wpseo_head' ) && doing_action( 'wp_head' ) ) {
			if ( ! $this->footer_waiting ) {
				$this->footer_waiting = true;
				add_action( 'wp_footer', array( $this, 'print_video_schema' ), 99 );
			}
			return;
		}

		$post = $this->viewed_sermon();
		if ( ! $post || post_password_required( $post ) ) {
			return;
		}

		$permalink = get_permalink( $post );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return;
		}

		$publisher_id = $this->organization_id();
		$piece        = $this->build_video_piece( $post, $permalink, $publisher_id );
		if ( null === $piece ) {
			return;
		}

		$rank_math = defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
		if ( $rank_math ) {
			$payload             = $piece;
			$payload['@context'] = 'https://schema.org';
		} else {
			$payload = array(
				'@context' => 'https://schema.org',
				'@graph'   => array(
					array(
						'@type' => 'Organization',
						'@id'   => $publisher_id,
						'name'  => wp_strip_all_tags( get_bloginfo( 'name' ) ),
						'url'   => home_url( '/' ),
					),
					array(
						'@type' => 'WebPage',
						'@id'   => $permalink,
						'url'   => $permalink,
						'name'  => $piece['name'],
						'video' => array( '@id' => $piece['@id'] ),
					),
					array(
						'@type'            => 'Article',
						'@id'              => $permalink . '#article',
						'headline'         => $piece['name'],
						'mainEntityOfPage' => array( '@id' => $permalink ),
						'publisher'        => array( '@id' => $publisher_id ),
						'video'            => array( '@id' => $piece['@id'] ),
					),
					$piece,
				),
			);
		}

		$json = wp_json_encode(
			$payload,
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( ! is_string( $json ) || '' === $json ) {
			return;
		}

		$this->emitted = true;
		echo '<script type="application/ld+json" class="servantly-si-video-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & hex-escaped.
	}

	/**
	 * Replace the default social image with this sermon's YouTube thumbnail.
	 *
	 * @param mixed $url Image URL Yoast or Rank Math was about to use.
	 * @return mixed
	 */
	public function filter_social_image( $url ) {
		$thumb = $this->social_image_url();
		if ( '' === $thumb ) {
			return $url;
		}
		if ( is_array( $url ) ) {
			return array( $thumb );
		}
		return $thumb;
	}

	/**
	 * Print og:image and twitter:image when no SEO plugin is doing it.
	 */
	public function print_social_images(): void {
		if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
			return;
		}

		$url = $this->social_image_url();
		if ( '' === $url ) {
			return;
		}

		echo '<meta property="og:image" content="' . esc_url( $url ) . '" />' . "\n";
		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		echo '<meta name="twitter:image" content="' . esc_url( $url ) . '" />' . "\n";
	}

	/**
	 * The sermon post currently being viewed, when it is a sermon page.
	 *
	 * @return WP_Post|null
	 */
	private function viewed_sermon(): ?WP_Post {
		if ( is_admin() || is_feed() || ! is_singular( 'post' ) ) {
			return null;
		}

		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		if ( ! in_category( 'sermons', $post ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read of the print view flag.
		$print = isset( $_GET['servantly_print'] ) ? sanitize_key( wp_unslash( $_GET['servantly_print'] ) ) : '';
		if ( 'notes' === $print || 'transcript' === $print ) {
			return null;
		}

		return $post;
	}

	/**
	 * Build the VideoObject. Empty values are left out.
	 *
	 * @param WP_Post $post         Sermon post.
	 * @param string  $webpage_id   @id of the page's WebPage node.
	 * @param string  $publisher_id @id of the site's Organization node.
	 * @return array<string, mixed>|null
	 */
	private function build_video_piece( WP_Post $post, string $webpage_id, string $publisher_id ): ?array {
		$video_id = sanitize_text_field( (string) get_post_meta( $post->ID, 'sermon_video_id', true ) );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{6,64}$/', $video_id ) ) {
			return null;
		}

		$permalink = get_permalink( $post );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return null;
		}

		$name = trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $name ) {
			return null;
		}

		$piece = array(
			'@type'     => 'VideoObject',
			'@id'       => $permalink . '#video',
			'name'      => $name,
			'embedUrl'  => 'https://www.youtube.com/embed/' . rawurlencode( $video_id ),
			'isPartOf'  => array( '@id' => $webpage_id ),
			'publisher' => array( '@id' => $publisher_id ),
		);

		$description = $this->summary_text( $post->ID );
		if ( '' !== $description ) {
			$piece['description'] = $description;
		}

		$thumbs = servantly_si_youtube_thumbnail_urls(
			$video_id,
			(string) get_post_meta( $post->ID, 'sermon_thumbnail', true )
		);
		if ( array() !== $thumbs ) {
			$piece['thumbnailUrl'] = $thumbs;
		}

		$uploaded = $this->upload_date( $post );
		if ( '' !== $uploaded ) {
			$piece['uploadDate'] = $uploaded;
		}

		$duration = $this->duration_iso( $post->ID );
		if ( '' !== $duration ) {
			$piece['duration'] = $duration;
		}

		$transcript = $this->transcript_text( $post->ID );
		if ( '' !== $transcript ) {
			$piece['transcript'] = $transcript;
		}

		/**
		 * Filter the VideoObject added to a sermon page.
		 *
		 * @param array<string, mixed> $piece   Schema piece, without @context.
		 * @param int                  $post_id Sermon post ID.
		 */
		$filtered = apply_filters( 'servantly_si_video_schema', $piece, $post->ID );
		if ( ! is_array( $filtered ) || empty( $filtered['@id'] ) ) {
			return null;
		}

		return $filtered;
	}

	/**
	 * Point Article and WebPage pieces at the VideoObject.
	 *
	 * @param array<int, mixed> $graph           Yoast graph.
	 * @param string            $video_schema_id VideoObject @id.
	 * @return array<int, mixed>
	 */
	private function attach_video_property( array $graph, string $video_schema_id ): array {
		$link_types = array( 'Article', 'BlogPosting', 'NewsArticle', 'WebPage' );
		foreach ( $graph as $index => $piece ) {
			if ( ! is_array( $piece ) ) {
				continue;
			}
			if ( array() === array_intersect( $link_types, $this->piece_types( $piece ) ) ) {
				continue;
			}
			$graph[ $index ]['video'] = array( '@id' => $video_schema_id );
		}
		return $graph;
	}

	/**
	 * Find the ID of the first graph piece with one of the given types.
	 *
	 * @param array<int, mixed> $graph Graph pieces.
	 * @param string[]          $types Schema types to match.
	 * @return string
	 */
	private function find_piece_id( array $graph, array $types ): string {
		foreach ( $graph as $piece ) {
			if ( ! is_array( $piece ) || empty( $piece['@id'] ) ) {
				continue;
			}
			if ( array() !== array_intersect( $types, $this->piece_types( $piece ) ) ) {
				return (string) $piece['@id'];
			}
		}
		return '';
	}

	/**
	 * Publisher @id already used by a piece in the graph.
	 *
	 * @param array<int, mixed> $graph Graph pieces.
	 * @return string
	 */
	private function publisher_reference( array $graph ): string {
		foreach ( $graph as $piece ) {
			if ( is_array( $piece ) && isset( $piece['publisher']['@id'] ) && is_string( $piece['publisher']['@id'] ) ) {
				return $piece['publisher']['@id'];
			}
		}
		return '';
	}

	/**
	 * Schema @type values on one graph piece.
	 *
	 * @param array<string, mixed> $piece Schema piece.
	 * @return string[]
	 */
	private function piece_types( array $piece ): array {
		if ( ! isset( $piece['@type'] ) ) {
			return array();
		}
		if ( is_string( $piece['@type'] ) ) {
			return array( $piece['@type'] );
		}
		if ( ! is_array( $piece['@type'] ) ) {
			return array();
		}
		$types = array();
		foreach ( $piece['@type'] as $type ) {
			if ( is_string( $type ) && '' !== $type ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	/**
	 * Site Organization @id, matching Yoast's `#organization` fragment.
	 *
	 * @return string
	 */
	private function organization_id(): string {
		return trailingslashit( home_url() ) . '#organization';
	}

	/**
	 * YouTube thumbnail used for og:image and twitter:image.
	 *
	 * The stored sermon_thumbnail is preferred because the importer already
	 * chose a size YouTube actually has. When that meta is empty, the
	 * maxresdefault image is used.
	 *
	 * @return string
	 */
	private function social_image_url(): string {
		$post = $this->viewed_sermon();
		if ( ! $post ) {
			return '';
		}

		$stored   = (string) get_post_meta( $post->ID, 'sermon_thumbnail', true );
		$video_id = sanitize_text_field( (string) get_post_meta( $post->ID, 'sermon_video_id', true ) );
		$stored   = esc_url_raw( $stored );
		if ( '' !== $stored ) {
			return $stored;
		}

		$urls = servantly_si_youtube_thumbnail_urls( $video_id, '' );
		return $urls[0] ?? '';
	}

	/**
	 * Summary paragraph when the sermon has one, otherwise the excerpt.
	 *
	 * @param int $post_id Sermon post ID.
	 * @return string
	 */
	private function summary_text( int $post_id ): string {
		$html    = (string) get_post_meta( $post_id, 'sermon_description', true );
		$summary = $this->extract_summary( $html );
		if ( '' !== $summary ) {
			return $summary;
		}

		$post    = get_post( $post_id );
		$excerpt = $post instanceof WP_Post ? trim( (string) $post->post_excerpt ) : '';
		if ( '' !== $excerpt ) {
			return $this->plain_text( $excerpt );
		}

		if ( '' !== trim( $html ) && ! preg_match( '/servantly-desc__|ccla-(?:sec|lead|takeaway|theme|ref)/', $html ) ) {
			return $this->plain_text( $html );
		}

		return '';
	}

	/**
	 * Plain text of the structured summary section, when the description has one.
	 *
	 * @param string $html sermon_description contents.
	 * @return string
	 */
	private function extract_summary( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		$section = '/<(?:section|div)\b[^>]*class=["\'][^"\']*(?:servantly-desc__sec--summary|ccla-sec--summary)[^"\']*["\'][^>]*>(.*?)<\/(?:section|div)>/is';
		$lead    = '/<p\b[^>]*class=["\'][^"\']*(?:servantly-desc__lead|ccla-lead)[^"\']*["\'][^>]*>(.*?)<\/p>/is';

		if ( preg_match( $section, $html, $block ) ) {
			if ( preg_match( $lead, $block[1], $para ) ) {
				return $this->plain_text( $para[1] );
			}
			return $this->plain_text( $block[1] );
		}

		if ( preg_match( $lead, $html, $para ) ) {
			return $this->plain_text( $para[1] );
		}

		return '';
	}

	/**
	 * Saved transcript with tags removed.
	 *
	 * @param int $post_id Sermon post ID.
	 * @return string
	 */
	private function transcript_text( int $post_id ): string {
		$html = (string) get_post_meta( $post_id, 'sermon_transcript_html', true );
		if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
			return '';
		}
		return $this->plain_text( $html );
	}

	/**
	 * ISO 8601 duration from sermon_duration, or from the stored seconds.
	 *
	 * @param int $post_id Sermon post ID.
	 * @return string
	 */
	private function duration_iso( int $post_id ): string {
		$iso = SERVANTLY_SI_YouTube_API::normalize_iso8601_duration( (string) get_post_meta( $post_id, 'sermon_duration', true ) );
		if ( '' !== $iso ) {
			return $iso;
		}

		$seconds = get_post_meta( $post_id, 'sermon_duration_seconds', true );
		if ( is_numeric( $seconds ) && (int) $seconds > 0 ) {
			return SERVANTLY_SI_YouTube_API::seconds_to_iso8601( (int) $seconds );
		}

		return '';
	}

	/**
	 * Publish date as ISO 8601 with the site timezone offset.
	 *
	 * @param WP_Post $post Sermon post.
	 * @return string
	 */
	private function upload_date( WP_Post $post ): string {
		$datetime = get_post_datetime( $post );
		if ( ! $datetime instanceof DateTimeInterface ) {
			return '';
		}
		return $datetime->format( DATE_ATOM );
	}

	/**
	 * Collapse HTML to plain text, keeping paragraph breaks.
	 *
	 * @param string $html HTML or plain text.
	 * @return string
	 */
	private function plain_text( string $html ): string {
		$html = str_replace(
			array( '<br>', '<br/>', '<br />', '</p>', '</div>', '</li>', '</h2>', '</h3>' ),
			"\n",
			$html
		);
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/", ' ', $text );
		$text = preg_replace( "/ *\n */", "\n", (string) $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", (string) $text );
		$text = trim( (string) $text );
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$text = wp_check_invalid_utf8( $text, true );
		}
		return $text;
	}
}
