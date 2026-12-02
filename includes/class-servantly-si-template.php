<?php
/**
 * Registers the sermon archive page template, enqueues assets,
 * and injects sermon metadata into single post views.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes the plugin's page-sermons.php available as a selectable
 * WordPress page template, loads CSS/JS on both the archive and
 * individual sermon posts, and injects speaker/scripture/tag metadata
 * into the single post view.
 */
class SERVANTLY_SI_Template {

	private const TEMPLATE_FILE = 'page-sermons.php';
	private const TEMPLATE_NAME = 'Sermon Archive';

	/**
	 * Background colour applied to single sermon pages.
	 * Defined once so the CSS and JS override share the same value.
	 */
	private const SERMON_BG = '#e9e8e7';

	/**
	 * Allowed values for the single_sermon_layout setting.
	 */
	public const SINGLE_LAYOUTS = array( 'classic', 'hero', 'minimal', 'sidebar', 'editorial', 'showcase' );

	/**
	 * Query argument that opens the printable view of a notes or transcript drawer.
	 */
	public const PRINT_QUERY_VAR = 'servantly_print';

	/**
	 * Reduce a font-family value to characters that are safe inside a CSS declaration.
	 *
	 * Keeps letters, digits, spaces, commas, quotes, hyphens, underscores and dots.
	 * A quote type that appears an odd number of times is removed entirely, so an
	 * unclosed string can never swallow the rest of the inline stylesheet.
	 *
	 * @since 2.2.0
	 * @param mixed $value Raw value.
	 * @return string Font stack, or '' when nothing usable remains.
	 */
	public static function sanitize_font_stack( $value ): string {
		$stack = sanitize_text_field( (string) $value );
		$stack = (string) preg_replace( '/[^A-Za-z0-9 ,\'"\-_.]/', '', $stack );
		foreach ( array( '"', "'" ) as $quote ) {
			if ( 1 === substr_count( $stack, $quote ) % 2 ) {
				$stack = str_replace( $quote, '', $stack );
			}
		}
		$stack = trim( (string) preg_replace( '/\s+/', ' ', $stack ), ' ,' );
		return substr( $stack, 0, 200 );
	}

	/**
	 * Whether the "Use custom fonts" Design setting is on.
	 *
	 * @param array $opts Plugin options.
	 * @return bool
	 */
	private static function custom_fonts_enabled( array $opts ): bool {
		return isset( $opts['single_custom_fonts'] ) && '1' === (string) $opts['single_custom_fonts'];
	}

	/**
	 * Register hooks. Called once from the main plugin file.
	 */
	public function register(): void {
		add_filter( 'theme_page_templates', array( $this, 'add_template' ) );
		add_filter( 'template_include', array( $this, 'load_template' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_print_view' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_head', array( $this, 'print_breadcrumb_schema' ) );
		add_filter( 'body_class', array( $this, 'add_sermon_body_class' ) );
		// Priority 8 runs before do_blocks (priority 9), so we can strip raw
		// paragraph block markup before WordPress ever renders it to HTML.
		add_filter( 'the_content', array( $this, 'strip_raw_paragraph_blocks' ), 8 );
		add_filter( 'the_content', array( $this, 'inject_sermon_meta' ) );

		// Thumbnail fallback: use the stored YouTube thumbnail URL on any page
		// that renders sermon posts (archive, taxonomy, category, tag, single).
		add_filter( 'has_post_thumbnail', array( $this, 'maybe_has_youtube_thumbnail' ), 10, 3 );
		add_filter( 'post_thumbnail_html', array( $this, 'maybe_use_youtube_thumbnail' ), 10, 5 );
	}

	/**
	 * Add a reliable body class to all sermon-related pages.
	 *
	 * WordPress does not always add category/taxonomy slugs to the body
	 * class in all theme/caching configurations, so we inject our own
	 * class to guarantee that CSS selectors match on every sermon context.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public function add_sermon_body_class( array $classes ): array {
		if ( $this->is_single_sermon() || $this->is_sermon_taxonomy() ) {
			$classes[] = 'servantly-sermon-page';
		}
		return $classes;
	}

	/**
	 * Tell WordPress (and Salient) that a post "has a thumbnail" whenever
	 * the sermon_thumbnail meta exists, even if no media-library attachment
	 * has been set as the featured image.
	 *
	 * This lets themes that guard get_the_post_thumbnail() with has_post_thumbnail()
	 * still render the YouTube thumbnail on archive and taxonomy pages.
	 *
	 * @param bool             $has        Current result.
	 * @param WP_Post|int|null $post       Post object or ID.
	 * @param int|false        $_thumb_id  Attachment ID (unused; 0/false when not set).
	 * @return bool
	 */
	public function maybe_has_youtube_thumbnail( bool $has, $post, $_thumb_id ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $has ) {
			return true;
		}

		$post_obj = get_post( $post );
		if ( ! $post_obj || 'post' !== $post_obj->post_type ) {
			return $has;
		}

		return ! empty( get_post_meta( $post_obj->ID, 'sermon_thumbnail', true ) );
	}

	/**
	 * Inject the YouTube thumbnail as the featured-image HTML when no
	 * media-library attachment has been set.
	 *
	 * Fires on the post_thumbnail_html filter, which WordPress calls from
	 * get_the_post_thumbnail() even when $html would otherwise be empty.
	 *
	 * @param string       $html      Current thumbnail HTML (may be '').
	 * @param int          $post_id   Post ID.
	 * @param int          $_thumb_id Attachment ID (unused; 0 when not set).
	 * @param string|int[] $size      Requested thumbnail size.
	 * @param string|array $_attr     Extra HTML attributes (unused).
	 * @return string
	 */
	public function maybe_use_youtube_thumbnail( string $html, int $post_id, int $_thumb_id, $size, $_attr ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $html || 'post' !== get_post_type( $post_id ) ) {
			return $html;
		}

		$url = get_post_meta( $post_id, 'sermon_thumbnail', true );
		if ( ! $url ) {
			return $html;
		}

		// Use a higher-res YouTube thumbnail when a large size is requested.
		$large_sizes = array( 'large', 'full', 'post-thumbnail', 1200, 900, 800, 600 );
		if ( in_array( $size, $large_sizes, true ) ) {
			$url = preg_replace( '/\/(hq|mq|sd|default)default\.jpg$/i', '/maxresdefault.jpg', $url );
		}

		return sprintf(
			'<img src="%s" alt="%s" class="wp-post-image attachment-post-thumbnail size-post-thumbnail" loading="lazy">',
			esc_url( $url ),
			esc_attr( get_the_title( $post_id ) )
		);
	}

	/**
	 * Add the sermon archive template to the page template dropdown.
	 *
	 * @param array<string, string> $templates Existing registered templates.
	 * @return array<string, string>
	 */
	public function add_template( array $templates ): array {
		$templates[ self::TEMPLATE_FILE ] = self::TEMPLATE_NAME;
		return $templates;
	}

	/**
	 * Swap in the plugin template when the page uses it.
	 *
	 * @param string $template Resolved template path from WordPress.
	 * @return string
	 */
	public function load_template( string $template ): string {
		if ( ! is_page() ) {
			return $template;
		}

		$page_template = get_post_meta( get_the_ID(), '_wp_page_template', true );

		if ( self::TEMPLATE_FILE !== $page_template ) {
			return $template;
		}

		$plugin_template = SERVANTLY_SI_DIR . 'templates/' . self::TEMPLATE_FILE;

		if ( file_exists( $plugin_template ) ) {
			return $plugin_template;
		}

		return $template;
	}

	/**
	 * Enqueue CSS and JS assets.
	 *
	 * CSS loads globally (scoped via body-class selectors) so Salient's AJAX
	 * navigation never causes it to be missing on a sermon page visited
	 * without a full page reload.
	 *
	 * On single sermon posts, inline CSS is appended to the stylesheet handle
	 * (via wp_add_inline_style) and the background-fix script is enqueued to
	 * counter any JavaScript-applied background colour from the theme/footer.
	 *
	 * On the sermon archive page, the AJAX filtering script is enqueued.
	 */
	public function enqueue_assets(): void {
		wp_enqueue_style(
			'servantlySermons',
			SERVANTLY_SI_URL . 'assets/css/sermons.css',
			array(),
			SERVANTLY_SI_VERSION
		);

		wp_add_inline_style(
			'servantlySermons',
			SERVANTLY_SI_Palettes::build_root_css( SERVANTLY_SI_Palettes::get_resolved_tokens() )
		);

		// On single sermon posts, enqueue the JS override so Salient's
		// runtime setProperty call is countered after DOMContentLoaded.
		if ( $this->is_single_sermon() ) {
			$opts   = get_option( 'servantly_si_options', array() );
			$raw_bg = isset( $opts['single_bg_color'] ) ? sanitize_hex_color( $opts['single_bg_color'] ) : '';
			// Prefer the page_bg token from the resolved palette; fall back to the
			// legacy single_bg_color option, then the hardcoded constant.
			$resolved_tokens = SERVANTLY_SI_Palettes::get_resolved_tokens();
			$bg              = $raw_bg ? $raw_bg : ( $resolved_tokens['page_bg'] ?? self::SERMON_BG );

			wp_add_inline_style(
				'servantlySermons',
				'body.servantly-sermon-page .container-wrap{background-color:' . esc_attr( $bg ) . ' !important;background:' . esc_attr( $bg ) . ' !important;}'
			);

			$font_layout = isset( $opts['single_sermon_layout'] ) ? sanitize_key( $opts['single_sermon_layout'] ) : 'classic';
			if ( in_array( $font_layout, array( 'editorial', 'showcase' ), true ) && self::custom_fonts_enabled( is_array( $opts ) ? $opts : array() ) ) {
				$font_vars = '';
				foreach ( array(
					'single_font_heading' => '--servantly-font-heading',
					'single_font_body'    => '--servantly-font-body',
				) as $key => $var ) {
					$stack = self::sanitize_font_stack( $opts[ $key ] ?? '' );
					if ( '' !== $stack ) {
						$font_vars .= $var . ':' . $stack . ';';
					}
				}
				if ( '' !== $font_vars ) {
					wp_add_inline_style( 'servantlySermons', ':root{' . $font_vars . '}' );
				}
			}

			wp_enqueue_script(
				'servantlySermonBgFix',
				SERVANTLY_SI_URL . 'assets/js/sermon-bg-fix.js',
				array(),
				SERVANTLY_SI_VERSION,
				true
			);

			wp_localize_script(
				'servantlySermonBgFix',
				'servantlySermonBgFix',
				array( 'bg' => $bg )
			);

			wp_enqueue_script(
				'servantlySermonResources',
				SERVANTLY_SI_URL . 'assets/js/sermon-resources.js',
				array(),
				SERVANTLY_SI_VERSION,
				true
			);
		}

		if ( $this->is_sermon_archive_page() ) {
			wp_enqueue_script(
				'servantlySermons',
				SERVANTLY_SI_URL . 'assets/js/sermons.js',
				array(),
				SERVANTLY_SI_VERSION,
				true
			);

			$_si_opts = get_option( 'servantly_si_options', array() );
			wp_localize_script(
				'servantlySermons',
				'servantlySermons',
				array(
					'restUrl'        => esc_url_raw( rest_url( 'servantly-si/v1' ) ),
					'nonce'          => wp_create_nonce( 'wp_rest' ),
					'loadErrorLabel' => ! empty( $_si_opts['load_error_label'] )
						? (string) $_si_opts['load_error_label']
						: __( 'Could not load sermons. Please try again.', 'servantly-sermon-importer' ),
				)
			);
		}
	}

	/**
	 * Inject sermon metadata into single sermon post views.
	 *
	 * Before content: speaker + date byline (CCCH style), optional series
	 * badge, scripture reference, and Watch on YouTube button.
	 * After content: unified dark-badge tag row (book, series, speaker, and
	 * standard WP post tags), all as clickable archive links.
	 *
	 * @param string $content The original post content.
	 * @return string Modified content with sermon metadata injected.
	 */
	/**
	 * Remove raw wp:paragraph block markup from sermon post content before
	 * do_blocks() renders it. The description is shown via sermon_description
	 * meta instead, so the paragraph block would produce a duplicate.
	 *
	 * Runs at priority 8, before do_blocks at priority 9.
	 *
	 * @param string $content Raw post content (may still contain block comments).
	 * @return string Content with paragraph blocks removed.
	 */
	public function strip_raw_paragraph_blocks( string $content ): string {
		if ( ! $this->is_single_sermon() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		return trim(
			(string) preg_replace(
				'/<!--\s*wp:paragraph[\s\S]*?<!--\s*\/wp:paragraph\s*-->/s',
				'',
				$content
			)
		);
	}

	/**
	 * Inject sermon metadata before and after the post content on single sermon pages.
	 *
	 * @param string $content The original post content.
	 * @return string Modified content with sermon metadata injected.
	 */
	public function inject_sermon_meta( string $content ): string {
		if ( ! $this->is_single_sermon() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		// Remove any bare YouTube URLs from the content so WordPress's auto-embed
		// doesn't produce a second player alongside our injected iframe.
		$content = $this->strip_youtube_auto_embeds( $content );

		// Load options once at the top so every section of this method can use them.
		$opts = get_option( 'servantly_si_options', array() );

		$post_id   = get_the_ID();
		$title     = esc_html( get_the_title( $post_id ) );
		$scripture = sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_scripture', true ) );
		$youtube   = esc_url( (string) get_post_meta( $post_id, 'sermon_youtube_url', true ) );
		$post_date = get_the_date( 'F j, Y', $post_id );

		$layout = isset( $opts['single_sermon_layout'] ) ? sanitize_key( $opts['single_sermon_layout'] ) : 'classic';
		if ( ! in_array( $layout, self::SINGLE_LAYOUTS, true ) ) {
			$layout = 'classic';
		}

		$speaker_terms = wp_get_post_terms( $post_id, 'servantly_si_sermon_speaker' );
		$book_terms    = wp_get_post_terms( $post_id, 'servantly_si_sermon_book' );
		$series_terms  = wp_get_post_terms( $post_id, 'servantly_si_sermon_series' );

		$speaker_term = ! is_wp_error( $speaker_terms ) && ! empty( $speaker_terms ) ? $speaker_terms[0] : null;
		$book_term    = ! is_wp_error( $book_terms ) && ! empty( $book_terms ) ? $book_terms[0] : null;
		$series_term  = ! is_wp_error( $series_terms ) && ! empty( $series_terms ) ? $series_terms[0] : null;

		$speaker = $speaker_term ? esc_html( $speaker_term->name ) : '';
		$book    = $book_term ? esc_html( $book_term->name ) : '';
		$series  = $series_term ? esc_html( $series_term->name ) : '';

		$speaker_url = $this->term_url( $speaker_term, 'servantly_si_sermon_speaker' );
		$book_url    = $this->term_url( $book_term, 'servantly_si_sermon_book' );
		$series_url  = $this->term_url( $series_term, 'servantly_si_sermon_series' );

		// Speaker — Date (CCCH pattern: "Jack Hibbs – 04/12/2026").
		$byline = '<p class="servantly-single__byline">';
		if ( $speaker ) {
			$byline .= $speaker_url
				? '<a href="' . esc_url( $speaker_url ) . '" class="servantly-single__speaker-link">' . $speaker . '</a>'
				: '<span class="servantly-single__speaker">' . $speaker . '</span>';
		}
		if ( $speaker && $post_date ) {
			$byline .= '<span class="servantly-single__byline-sep"> &bull; </span>';
		}
		if ( $post_date ) {
			$byline .= '<span class="servantly-single__date">' . esc_html( $post_date ) . '</span>';
		}
		$duration_label = servantly_si_duration_label_for_post( (int) $post_id );
		if ( '' !== $duration_label ) {
			if ( $speaker || $post_date ) {
				$byline .= '<span class="servantly-single__byline-sep"> &bull; </span>';
			}
			$byline .= '<span class="servantly-single__duration">' . esc_html( $duration_label ) . '</span>';
		}
		$byline .= '</p>';

		// Series badge (shown as a pill just below the byline if present).
		$series_line = '';
		if ( $series ) {
			$series_line = '<p class="servantly-single__series-line">'
				. ( $series_url
					? '<a href="' . esc_url( $series_url ) . '" class="servantly-single__series-badge">' . $series . '</a>'
					: '<span class="servantly-single__series-badge">' . $series . '</span>' )
				. '</p>';
		}

		// Scripture reference.
		$bible_url = '';
		if ( $scripture && ! empty( $opts['scripture_link_enabled'] ) && '1' === $opts['scripture_link_enabled'] ) {
			$bible_url = $this->build_bible_url( $scripture, sanitize_text_field( $opts['scripture_link_translation'] ?? '100' ) );
		}

		$scripture_line = '';
		if ( $scripture ) {
			$scripture_line = '<p class="servantly-single__scripture">'
				. '<span class="servantly-single__scripture-label">' . esc_html__( 'Reference:', 'servantly-sermon-importer' ) . '</span> '
				. ( $bible_url ? $this->bible_link( $scripture, $bible_url, 'servantly-single__scripture-link' ) : esc_html( $scripture ) )
				. '</p>';
		}

		// Embedded video player.
		$player = '';
		if ( $youtube ) {
			$embed_url = $this->youtube_embed_url( $youtube );
			if ( $embed_url ) {
				$player = '<div class="servantly-single__player-wrap">'
					. '<iframe'
					. ' src="' . esc_url( $embed_url . '?rel=0&iv_load_policy=3&color=white&playsinline=1' ) . '"'
					. ' title="' . esc_attr( get_the_title( $post_id ) ) . '"'
					. ' allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"'
					. ' allowfullscreen'
					. ' loading="lazy"'
					. '></iframe>'
					. '</div>';
			}
		}

		// ── Download resource buttons ─────────────────────────────────────
		$resources = $this->build_resource_buttons( $post_id );

		// ── Tag badges (after content) ────────────────────────────────────
		// All tags share the same .servantly-single__tag class (one dark style,
		// matching CCCH's uniform badge presentation).
		$tags = array();

		if ( $book_term ) {
			$tags[] = $book_url
				? '<a href="' . esc_url( $book_url ) . '" class="servantly-single__tag">' . $book . '</a>'
				: '<span class="servantly-single__tag">' . $book . '</span>';
		}

		if ( $series_term ) {
			$tags[] = $series_url
				? '<a href="' . esc_url( $series_url ) . '" class="servantly-single__tag">' . $series . '</a>'
				: '<span class="servantly-single__tag">' . $series . '</span>';
		}

		if ( $speaker_term ) {
			$tags[] = $speaker_url
				? '<a href="' . esc_url( $speaker_url ) . '" class="servantly-single__tag">' . $speaker . '</a>'
				: '<span class="servantly-single__tag">' . $speaker . '</span>';
		}

		// Standard WordPress post tags.
		$post_tag_terms = get_the_tags( $post_id );
		if ( $post_tag_terms && ! is_wp_error( $post_tag_terms ) ) {
			foreach ( $post_tag_terms as $tag ) {
				$tags[] = '<a href="' . esc_url( get_tag_link( $tag->term_id ) ) . '" class="servantly-single__tag">'
					. esc_html( $tag->name )
					. '</a>';
			}
		}

		$tags_html = '';
		if ( ! empty( $tags ) ) {
			$tags_html = '<div class="servantly-single__tags">'
				. '<span class="servantly-single__tags-label">' . esc_html__( 'Tags:', 'servantly-sermon-importer' ) . '</span>'
				. implode( '', $tags )
				. '</div>';
		}

		// Sermon description (editable note / summary below the video).
		// Stored via wp_kses_post so HTML is allowed. Only plain-text entries get
		// newlines converted to <br> tags: HTML descriptions usually have a newline
		// after every tag, and converting those produces large vertical gaps.
		$description = (string) get_post_meta( $post_id, 'sermon_description', true );
		$desc_body   = '';
		if ( '' !== $description ) {
			$has_html  = trim( $description ) !== wp_strip_all_tags( $description );
			$desc_body = $has_html ? $description : nl2br( $description );
		}

		// Showcase moves a structured "scripture references" section into the sidebar.
		$refs_html = '';
		if ( 'showcase' === $layout && '' !== $desc_body ) {
			$split = $this->extract_refs_section( $desc_body );
			if ( null !== $split ) {
				$desc_body = $split['description'];
				$refs_html = $split['refs'];
			}
		}

		$description_html = '';
		if ( '' !== $desc_body ) {
			$desc_style_raw   = isset( $opts['description_style'] ) ? sanitize_key( $opts['description_style'] ) : 'article';
			$desc_style       = in_array( $desc_style_raw, array( 'classic', 'article', 'summary', 'minimal', 'cards' ), true ) ? $desc_style_raw : 'article';
			$desc_class       = 'servantly-single__description servantly-single__description--' . $desc_style;
			$description_html = '<div class="' . esc_attr( $desc_class ) . '">'
				. wp_kses_post( $desc_body )
				. '</div>';
		}

		ob_start();
		/**
		 * Fires right after the sermon description on single sermon pages, in every layout.
		 *
		 * Echo any HTML to output it. Fires even when the sermon has no description.
		 *
		 * @since 2.2.0
		 *
		 * @param int $post_id Sermon post ID.
		 */
		do_action( 'servantly_si_single_after_description', $post_id );
		$after_description = (string) ob_get_clean();

		// Wrap everything in a full-width div with the background colour set as a
		// PHP-rendered inline style. This div sits INSIDE .container-wrap and
		// visually fills it completely — exactly what WPBakery full-width rows do.
		// Because it is rendered server-side before Salient's JS runs, the theme
		// can never override it, and no JavaScript counter-attack is needed.
		$raw_bg     = isset( $opts['single_bg_color'] ) ? sanitize_hex_color( $opts['single_bg_color'] ) : '';
		$bg         = $raw_bg ? $raw_bg : self::SERMON_BG;
		$wrap_class = 'servantly-single__bg-wrap servantly-single__bg-wrap--' . $layout;
		if ( in_array( $layout, array( 'editorial', 'showcase' ), true ) && self::custom_fonts_enabled( is_array( $opts ) ? $opts : array() ) ) {
			$wrap_class .= ' servantly-single__bg-wrap--custom-fonts';
		}
		$wrap_open = '<div class="' . $wrap_class . '" style="background-color:' . esc_attr( $bg ) . ';">';

		$nav_opts = is_array( $opts ) ? $opts : array();
		$nav      = $this->build_nav( $post_id, $nav_opts, in_array( $layout, array( 'hero', 'showcase' ), true ) );

		if ( 'editorial' === $layout ) {
			return $wrap_open
				. '<div class="servantly-single__content-inner">'
				. '<header class="servantly-single__header">'
				. $nav
				. $this->build_eyebrow( $scripture, $bible_url, $series, $series_url )
				. '<h1 class="servantly-single__title">' . $title . '</h1>'
				. $byline
				. '</header>'
				. $player
				. $resources
				. $content
				. $description_html
				. $after_description
				. $tags_html
				. '</div></div>';
		}

		if ( 'showcase' === $layout ) {
			return $wrap_open . $this->build_showcase(
				array(
					'post_id'           => $post_id,
					'nav'               => $nav,
					'title'             => $title,
					'eyebrow'           => $this->build_eyebrow( $scripture, $bible_url, $series, $series_url ),
					'byline'            => $byline,
					'player'            => $player,
					'resources'         => $resources,
					'content'           => $content,
					'description'       => $description_html,
					'after_description' => $after_description,
					'refs'              => $refs_html,
					'tags'              => $tags,
					'scripture'         => $scripture,
					'bible_url'         => $bible_url,
					'speaker'           => $speaker,
					'speaker_url'       => $speaker_url,
					'series'            => $series,
					'series_url'        => $series_url,
					'post_date'         => $post_date,
					'duration'          => $duration_label,
				)
			) . '</div>';
		}

		// Hero layout: prepend a full-bleed thumbnail header with gradient overlay.
		if ( 'hero' === $layout ) {
			$thumbnail_url = esc_url( (string) get_post_meta( $post_id, 'sermon_thumbnail', true ) );
			$bg_style      = $thumbnail_url ? ' style="background-image:url(' . $thumbnail_url . ');"' : '';
			$wrap_open    .= '<div class="servantly-single__hero-header"' . $bg_style . '>'
				. '<div class="servantly-single__hero-overlay"></div>'
				. '<div class="servantly-single__hero-header-inner">'
				. $nav
				. '<h1 class="servantly-single__hero-title">' . $title . '</h1>';
			if ( $series ) {
				$wrap_open .= '<p class="servantly-single__hero-series">'
					. ( $series_url ? '<a href="' . esc_url( $series_url ) . '">' . $series . '</a>' : $series )
					. '</p>';
			}
			$wrap_open .= '</div></div>';
		}

		// ── Header meta block (before content) ───────────────────────────
		$before = '<div class="servantly-single__meta">'
			. ( 'hero' === $layout ? '' : $nav )
			. '<h1 class="servantly-single__title">' . $title . '</h1>'
			. $byline
			. $series_line
			. $scripture_line
			. $player
			. $resources
			. '</div>';

		return $wrap_open
			. '<div class="servantly-single__content-inner">'
			. $before
			. $content
			. $tags_html
			. $description_html
			. $after_description
			. '</div></div>';
	}

	/**
	 * Build the inner markup of the Showcase layout (everything inside the bg-wrap).
	 *
	 * @param array<string, mixed> $p Pre-built, already-escaped page pieces from inject_sermon_meta().
	 * @return string HTML.
	 */
	private function build_showcase( array $p ): string {
		$post_id = (int) $p['post_id'];

		$facts = '';
		if ( '' !== $p['scripture'] ) {
			$facts .= $this->build_fact(
				__( 'Passage', 'servantly-sermon-importer' ),
				$p['bible_url'] ? $this->bible_link( $p['scripture'], $p['bible_url'], '' ) : esc_html( $p['scripture'] )
			);
		}
		if ( '' !== $p['speaker'] ) {
			$facts .= $this->build_fact(
				__( 'Speaker', 'servantly-sermon-importer' ),
				$p['speaker_url'] ? '<a href="' . esc_url( $p['speaker_url'] ) . '">' . $p['speaker'] . '</a>' : $p['speaker']
			);
		}
		if ( '' !== $p['series'] ) {
			$facts .= $this->build_fact(
				__( 'Series', 'servantly-sermon-importer' ),
				$p['series_url'] ? '<a href="' . esc_url( $p['series_url'] ) . '">' . $p['series'] . '</a>' : $p['series']
			);
		}
		if ( $p['post_date'] ) {
			$facts .= $this->build_fact( __( 'Date', 'servantly-sermon-importer' ), esc_html( $p['post_date'] ) );
		}
		if ( ! empty( $p['duration'] ) ) {
			$facts .= $this->build_fact( __( 'Duration', 'servantly-sermon-importer' ), esc_html( (string) $p['duration'] ) );
		}

		/**
		 * Filters the heading of the "At a Glance" card in the Showcase layout.
		 *
		 * @since 2.2.0
		 *
		 * @param string $title   Heading text (unescaped).
		 * @param int    $post_id Sermon post ID.
		 */
		$glance_title = (string) apply_filters( 'servantly_si_glance_title', __( 'At a Glance', 'servantly-sermon-importer' ), $post_id );

		/**
		 * Filters the heading of the "Topics" (tags) card in the Showcase layout.
		 *
		 * @since 2.2.0
		 *
		 * @param string $title   Heading text (unescaped).
		 * @param int    $post_id Sermon post ID.
		 */
		$topics_title = (string) apply_filters( 'servantly_si_topics_title', __( 'Topics', 'servantly-sermon-importer' ), $post_id );

		ob_start();
		/**
		 * Fires inside the Showcase layout's sidebar, after the scripture references card.
		 *
		 * Echo any HTML to output it. Wrap it in
		 * <div class="servantly-single__card"> to match the other sidebar cards.
		 *
		 * @since 2.2.0
		 *
		 * @param int $post_id Sermon post ID.
		 */
		do_action( 'servantly_si_single_sidebar', $post_id );
		$sidebar_extra = (string) ob_get_clean();

		$html = '<header class="servantly-single__showcase-hero">'
			. '<div class="servantly-single__showcase-hero-inner">'
			. $p['nav']
			. $p['eyebrow']
			. '<h1 class="servantly-single__title">' . $p['title'] . '</h1>'
			. $p['byline']
			. '</div>'
			. '</header>';

		if ( '' !== $p['player'] ) {
			$html .= '<div class="servantly-single__showcase-media">' . $p['player'] . '</div>';
		}

		$html .= '<div class="servantly-single__showcase-body">'
			. '<aside class="servantly-single__glance" aria-label="' . esc_attr__( 'Sermon details', 'servantly-sermon-importer' ) . '">'
			. '<h2 class="servantly-single__card-title">' . esc_html( $glance_title ) . '</h2>'
			. ( '' !== $facts ? '<dl class="servantly-single__facts">' . $facts . '</dl>' : '' )
			. $p['resources']
			. '</aside>'
			. '<div class="servantly-single__main">'
			. $p['content']
			. $p['description']
			. $p['after_description']
			. '</div>'
			. '<aside class="servantly-single__sidebar">';

		if ( '' !== $p['refs'] ) {
			$html .= '<div class="servantly-single__card servantly-single__refs-card">' . wp_kses_post( $p['refs'] ) . '</div>';
		}

		$html .= $sidebar_extra;

		if ( ! empty( $p['tags'] ) ) {
			$html .= '<div class="servantly-single__card servantly-single__tags-card">'
				. '<h2 class="servantly-single__card-title">' . esc_html( $topics_title ) . '</h2>'
				. '<div class="servantly-single__tags">' . implode( '', $p['tags'] ) . '</div>'
				. '</div>';
		}

		return $html . '</aside></div>';
	}

	/**
	 * One row of the Showcase "At a Glance" definition list.
	 *
	 * @param string $label      Row label (unescaped).
	 * @param string $value_html Row value (already-escaped HTML).
	 * @return string HTML.
	 */
	private function build_fact( string $label, string $value_html ): string {
		return '<div class="servantly-single__fact"><dt>' . esc_html( $label ) . '</dt><dd>' . $value_html . '</dd></div>';
	}

	/**
	 * Allowed values for the single_nav_style setting.
	 */
	public const NAV_STYLES = array( 'none', 'back', 'breadcrumb' );

	/**
	 * The "Page navigation" Design setting: none, back or breadcrumb.
	 *
	 * @param array $opts Plugin options.
	 * @return string
	 */
	private static function nav_style( array $opts ): string {
		$style = isset( $opts['single_nav_style'] ) ? sanitize_key( (string) $opts['single_nav_style'] ) : 'none';
		return in_array( $style, self::NAV_STYLES, true ) ? $style : 'none';
	}

	/**
	 * Where "Sermons" and the back button link to.
	 *
	 * The page chosen in Design settings, else the first published page using the
	 * Sermon Archive template, else the "sermons" category archive.
	 *
	 * @param array $opts Plugin options.
	 * @return array{url: string, title: string}
	 */
	public static function nav_archive_target( array $opts ): array {
		static $cache = array();

		$page_id = absint( $opts['single_nav_archive_page'] ?? 0 );
		if ( isset( $cache[ $page_id ] ) ) {
			return $cache[ $page_id ];
		}

		$target = 0;
		if ( $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ) {
			$target = $page_id;
		} else {
			$found  = get_posts(
				array(
					'post_type'        => 'page',
					'post_status'      => 'publish',
					'numberposts'      => 1,
					'fields'           => 'ids',
					'orderby'          => array(
						'menu_order' => 'ASC',
						'ID'         => 'ASC',
					),
					'meta_key'         => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One indexed lookup, cached per request.
					'meta_value'       => self::TEMPLATE_FILE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			$target = $found ? (int) $found[0] : 0;
		}

		if ( $target ) {
			$result = array(
				'url'   => (string) get_permalink( $target ),
				'title' => wp_strip_all_tags( get_the_title( $target ) ),
			);
		} else {
			$cat    = get_category_by_slug( 'sermons' );
			$link   = $cat ? get_category_link( $cat ) : '';
			$result = array(
				'url'   => $link && ! is_wp_error( $link ) ? (string) $link : home_url( '/' ),
				'title' => __( 'Sermons', 'servantly-sermon-importer' ),
			);
		}
		if ( '' === trim( $result['title'] ) ) {
			$result['title'] = __( 'Sermons', 'servantly-sermon-importer' );
		}

		$cache[ $page_id ] = $result;
		return $result;
	}

	/**
	 * The plugin's own breadcrumb trail for a sermon.
	 *
	 * @param int   $post_id Sermon post ID.
	 * @param array $opts    Plugin options.
	 * @return array<int, array{label: string, url: string, archive: bool}> Labels unescaped; '' url for the current page.
	 */
	private function nav_trail( int $post_id, array $opts ): array {
		$items = array();

		if ( '0' !== (string) ( $opts['single_nav_show_home'] ?? '1' ) ) {
			$home    = trim( (string) ( $opts['single_nav_home_label'] ?? '' ) );
			$items[] = array(
				'label'   => '' !== $home ? $home : __( 'Home', 'servantly-sermon-importer' ),
				'url'     => home_url( '/' ),
				'archive' => false,
			);
		}

		$archive = self::nav_archive_target( $opts );
		$items[] = array(
			'label'   => $archive['title'],
			'url'     => $archive['url'],
			'archive' => true,
		);

		foreach ( array( 'servantly_si_sermon_series', 'servantly_si_sermon_book' ) as $taxonomy ) {
			$terms = wp_get_post_terms( $post_id, $taxonomy );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}
			$url = $this->term_url( $terms[0], $taxonomy );
			if ( '' !== $url ) {
				$items[] = array(
					'label'   => $terms[0]->name,
					'url'     => $url,
					'archive' => false,
				);
				break;
			}
		}

		$items[] = array(
			'label'   => wp_strip_all_tags( get_the_title( $post_id ) ),
			'url'     => '',
			'archive' => false,
		);

		return $items;
	}

	/**
	 * Whether Yoast SEO or Rank Math is active (both output their own breadcrumb schema).
	 *
	 * @return bool
	 */
	private static function seo_plugin_active(): bool {
		return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' );
	}

	/**
	 * Breadcrumb HTML from Yoast SEO or Rank Math when one of them has breadcrumbs switched on.
	 *
	 * @return string HTML, or '' to use the plugin's own trail.
	 */
	private static function seo_breadcrumbs_html(): string {
		if ( function_exists( 'yoast_breadcrumb' ) ) {
			$enabled = current_theme_supports( 'yoast-seo-breadcrumbs' );
			if ( ! $enabled && class_exists( 'WPSEO_Options' ) && is_callable( array( 'WPSEO_Options', 'get' ) ) ) {
				$enabled = (bool) WPSEO_Options::get( 'breadcrumbs-enable', false );
			}
			if ( $enabled ) {
				$html = (string) yoast_breadcrumb( '', '', false );
				if ( '' !== trim( $html ) ) {
					return $html;
				}
			}
		}

		if ( function_exists( 'rank_math_get_breadcrumbs' ) ) {
			$enabled = false;
			if ( is_callable( array( '\RankMath\Helper', 'is_breadcrumbs_enabled' ) ) ) {
				$enabled = (bool) \RankMath\Helper::is_breadcrumbs_enabled();
			} else {
				$general = get_option( 'rank-math-options-general', array() );
				$enabled = is_array( $general ) && 'on' === ( $general['breadcrumbs'] ?? '' );
			}
			if ( $enabled ) {
				$html = (string) rank_math_get_breadcrumbs();
				if ( '' !== trim( $html ) ) {
					return $html;
				}
			}
		}

		return '';
	}

	/**
	 * Back button or breadcrumb shown above the title on single sermon pages.
	 *
	 * @param int   $post_id Sermon post ID.
	 * @param array $opts    Plugin options.
	 * @param bool  $on_dark Whether it sits on a dark header band (Hero, Showcase).
	 * @return string HTML, or '' when the setting is None.
	 */
	private function build_nav( int $post_id, array $opts, bool $on_dark ): string {
		$style = self::nav_style( $opts );
		if ( 'none' === $style ) {
			return '';
		}

		$tone = $on_dark ? 'servantly-single__nav--on-dark' : 'servantly-single__nav--on-light';
		$vars = ' style="' . esc_attr( self::resource_btn_vars( $opts ) ) . '"';

		if ( 'back' === $style ) {
			$archive = self::nav_archive_target( $opts );
			$label   = trim( (string) ( $opts['single_nav_back_label'] ?? '' ) );
			$label   = '' !== $label ? $label : __( 'All Sermons', 'servantly-sermon-importer' );

			return '<nav class="servantly-single__nav servantly-single__nav--back ' . $tone . '"' . $vars . ' aria-label="' . esc_attr__( 'Sermon navigation', 'servantly-sermon-importer' ) . '">'
				. '<a class="servantly-single__back" href="' . esc_url( $archive['url'] ) . '" data-servantly-back>'
				. '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>'
				. '<span>' . esc_html( $label ) . '</span>'
				. '</a></nav>';
		}

		$open = '<nav class="servantly-single__nav servantly-single__nav--crumbs ' . $tone . '"' . $vars . ' aria-label="' . esc_attr__( 'Breadcrumb', 'servantly-sermon-importer' ) . '">';

		$seo = self::seo_breadcrumbs_html();
		if ( '' !== $seo ) {
			return $open . wp_kses_post( $seo ) . '</nav>';
		}

		$list = '';
		foreach ( $this->nav_trail( $post_id, $opts ) as $item ) {
			if ( '' === $item['url'] ) {
				$list .= '<li aria-current="page"><span>' . esc_html( $item['label'] ) . '</span></li>';
			} elseif ( $item['archive'] ) {
				$list .= '<li class="servantly-single__crumbs-archive"><a href="' . esc_url( $item['url'] ) . '" data-servantly-back>' . esc_html( $item['label'] ) . '</a></li>';
			} else {
				$list .= '<li><a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a></li>';
			}
		}

		return $open . '<ol class="servantly-single__crumbs">' . $list . '</ol></nav>';
	}

	/**
	 * Print BreadcrumbList structured data for the breadcrumb trail.
	 *
	 * Skipped when Yoast SEO or Rank Math is active, since both output their own.
	 *
	 * @since 2.3.5
	 */
	public function print_breadcrumb_schema(): void {
		if ( ! $this->is_single_sermon() ) {
			return;
		}
		$opts = get_option( 'servantly_si_options', array() );
		$opts = is_array( $opts ) ? $opts : array();
		if ( 'breadcrumb' !== self::nav_style( $opts ) || self::seo_plugin_active() ) {
			return;
		}

		$elements = array();
		foreach ( $this->nav_trail( (int) get_queried_object_id(), $opts ) as $i => $item ) {
			$entry = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => html_entity_decode( $item['label'], ENT_QUOTES, 'UTF-8' ),
			);
			if ( '' !== $item['url'] ) {
				$entry['item'] = esc_url_raw( $item['url'] );
			}
			$elements[] = $entry;
		}

		$json = wp_json_encode(
			array(
				'@context'        => 'https://schema.org',
				'@type'           => 'BreadcrumbList',
				'itemListElement' => $elements,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		if ( $json ) {
			echo '<script type="application/ld+json">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & hex-escaped.
		}
	}

	/**
	 * Scripture / series line shown above the title in the Editorial and Showcase layouts.
	 *
	 * @param string $scripture  Sanitized scripture reference.
	 * @param string $bible_url  Bible.com URL, or '' when links are off or the book is unknown.
	 * @param string $series     Escaped series name.
	 * @param string $series_url Series archive URL, or ''.
	 * @return string HTML, or '' when there is neither scripture nor series.
	 */
	private function build_eyebrow( string $scripture, string $bible_url, string $series, string $series_url ): string {
		if ( '' === $scripture && '' === $series ) {
			return '';
		}

		$html = '<p class="servantly-single__eyebrow">';

		if ( '' !== $scripture ) {
			$html .= $bible_url
				? '<a class="servantly-single__eyebrow-scripture" href="' . esc_url( $bible_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $scripture ) . '</a>'
				: '<span class="servantly-single__eyebrow-scripture">' . esc_html( $scripture ) . '</span>';
		}

		if ( '' !== $series ) {
			if ( '' !== $scripture ) {
				$html .= '<span class="servantly-single__eyebrow-sep" aria-hidden="true">&middot;</span>';
			}
			$html .= $series_url
				? '<a class="servantly-single__eyebrow-series" href="' . esc_url( $series_url ) . '">' . $series . '</a>'
				: '<span class="servantly-single__eyebrow-series">' . $series . '</span>';
		}

		return $html . '</p>';
	}

	/**
	 * External Bible.com link for a scripture reference.
	 *
	 * @param string $scripture Sanitized scripture reference.
	 * @param string $bible_url Bible.com URL.
	 * @param string $css_class Optional class attribute value.
	 * @return string HTML.
	 */
	private function bible_link( string $scripture, string $bible_url, string $css_class ): string {
		return '<a href="' . esc_url( $bible_url ) . '" target="_blank" rel="noopener noreferrer"'
			. ( '' !== $css_class ? ' class="' . esc_attr( $css_class ) . '"' : '' )
			. '>' . esc_html( $scripture ) . '</a>';
	}

	/**
	 * Archive URL for a sermon taxonomy term.
	 *
	 * @param WP_Term|null $term     Term, or null when the sermon has none.
	 * @param string       $taxonomy Taxonomy slug.
	 * @return string URL, or '' when there is no term or no link.
	 */
	private function term_url( ?WP_Term $term, string $taxonomy ): string {
		if ( ! $term ) {
			return '';
		}
		$url = get_term_link( $term, $taxonomy );
		return is_wp_error( $url ) ? '' : $url;
	}

	/**
	 * Split a structured "scripture references" section out of a description.
	 *
	 * Looks for the first element whose class list contains servantly-desc__sec--refs
	 * or ccla-sec--refs. Returns null (meaning: leave the description untouched) when
	 * there is no such section, DOM support is missing, or the HTML cannot be parsed.
	 *
	 * @param string $html Description HTML.
	 * @return array{description: string, refs: string}|null
	 */
	private function extract_refs_section( string $html ): ?array {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		if ( false === strpos( $html, 'servantly-desc__sec--refs' ) && false === strpos( $html, 'ccla-sec--refs' ) ) {
			return null;
		}

		// The wrapper div gives the fragment a single root: with LIBXML_HTML_NOIMPLIED,
		// libxml nests sibling top-level elements inside the first one otherwise.
		$root_id  = 'servantly-si-desc-root';
		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $doc->loadHTML(
			'<?xml encoding="utf-8" ?><div id="' . $root_id . '">' . $html . '</div>',
			LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return null;
		}

		$xpath = new DOMXPath( $doc );
		$roots = $xpath->query( '//div[@id="' . $root_id . '"]' );
		$found = $xpath->query(
			'//*[contains(concat(" ", normalize-space(@class), " "), " servantly-desc__sec--refs ")'
			. ' or contains(concat(" ", normalize-space(@class), " "), " ccla-sec--refs ")]'
		);
		if ( ! $roots || 1 !== $roots->length || ! $found || 0 === $found->length ) {
			return null;
		}

		$root    = $roots->item( 0 );
		$section = $found->item( 0 );
		$refs    = (string) $doc->saveHTML( $section );
		$section->parentNode->removeChild( $section ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		$description = '';
		foreach ( $root->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$description .= (string) $doc->saveHTML( $child );
		}

		return array(
			'description' => $description,
			'refs'        => $refs,
		);
	}

	// -------------------------------------------------------------------------
	// Download resource buttons
	// -------------------------------------------------------------------------

	/**
	 * Build the download button row (and inline drawers) for a single sermon.
	 *
	 * Returns an empty string when no buttons are enabled.
	 *
	 * @param int $post_id Post ID of the sermon.
	 * @return string HTML.
	 */
	private function build_resource_buttons( int $post_id ): string {
		$opts          = get_option( 'servantly_si_options', array() );
		$opts          = is_array( $opts ) ? $opts : array();
		$mp3_enabled   = self::mp3_button_enabled( $post_id );
		$mp3_url       = $mp3_enabled ? self::get_sermon_audio_url( $post_id ) : '';
		$notes_enabled = '1' === get_post_meta( $post_id, 'sermon_notes_enabled', true );
		$notes_type    = ( (string) get_post_meta( $post_id, 'sermon_notes_type', true ) ) ? (string) get_post_meta( $post_id, 'sermon_notes_type', true ) : 'pdf';
		$notes_pdf_url = (string) get_post_meta( $post_id, 'sermon_notes_pdf_url', true );
		$notes_html    = (string) get_post_meta( $post_id, 'sermon_notes_html', true );
		$trans_enabled = '1' === get_post_meta( $post_id, 'sermon_transcript_enabled', true );
		$trans_type    = ( (string) get_post_meta( $post_id, 'sermon_transcript_type', true ) ) ? (string) get_post_meta( $post_id, 'sermon_transcript_type', true ) : 'pdf';
		$trans_pdf_url = (string) get_post_meta( $post_id, 'sermon_transcript_pdf_url', true );
		$trans_html    = (string) get_post_meta( $post_id, 'sermon_transcript_html', true );

		// Labels from global settings (fall back to built-in defaults).
		$mp3_label   = ! empty( $opts['resource_mp3_label'] ) ? esc_html( $opts['resource_mp3_label'] ) : esc_html__( 'Download Sermon MP3', 'servantly-sermon-importer' );
		$notes_label = ! empty( $opts['resource_notes_label'] ) ? esc_html( $opts['resource_notes_label'] ) : esc_html__( 'Sermon Notes', 'servantly-sermon-importer' );
		$trans_label = ! empty( $opts['resource_transcript_label'] ) ? esc_html( $opts['resource_transcript_label'] ) : esc_html__( 'Sermon Transcript', 'servantly-sermon-importer' );

		$buttons = '';
		$drawers = '';

		// ── MP3 ──────────────────────────────────────────────────────────
		if ( $mp3_enabled && $mp3_url ) {
			$buttons .= '<a'
				. ' href="' . esc_url( $mp3_url ) . '"'
				. ' class="servantly-single__res-btn"'
				. ' download'
				. ' aria-label="' . esc_attr( wp_strip_all_tags( $mp3_label ) ) . '"'
				. '>'
				. '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v13M7 11l5 5 5-5"/><path d="M5 20h14"/></svg>'
				. $mp3_label
				. '</a>';
		}

		// ── Notes ─────────────────────────────────────────────────────────
		if ( $notes_enabled ) {
			if ( 'html' === $notes_type && '' !== $notes_html ) {
				$drawer_id = 'servantly-drawer-notes-' . $post_id;
				$buttons  .= '<button'
					. ' type="button"'
					. ' class="servantly-single__res-btn"'
					. ' data-res-target="' . esc_attr( $drawer_id ) . '"'
					. ' aria-haspopup="dialog"'
					. ' aria-controls="' . esc_attr( $drawer_id ) . '"'
					. '>'
					. '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>'
					. $notes_label
					. '</button>';
				$drawers  .= $this->build_drawer( $post_id, $drawer_id, $notes_label, $notes_html, $this->print_url( $post_id, 'notes', $opts ), self::print_lines_enabled( 'notes', $opts ) );
			} elseif ( 'pdf' === $notes_type && '' !== $notes_pdf_url ) {
				$buttons .= '<a'
					. ' href="' . esc_url( $notes_pdf_url ) . '"'
					. ' class="servantly-single__res-btn"'
					. ' target="_blank"'
					. ' rel="noopener noreferrer"'
					. ' aria-label="' . esc_attr( wp_strip_all_tags( $notes_label ) ) . '"'
					. '>'
					. '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>'
					. $notes_label
					. '</a>';
			}
		}

		// ── Transcript ────────────────────────────────────────────────────
		if ( $trans_enabled ) {
			if ( 'html' === $trans_type && '' !== $trans_html ) {
				$drawer_id = 'servantly-drawer-transcript-' . $post_id;
				$buttons  .= '<button'
					. ' type="button"'
					. ' class="servantly-single__res-btn"'
					. ' data-res-target="' . esc_attr( $drawer_id ) . '"'
					. ' aria-haspopup="dialog"'
					. ' aria-controls="' . esc_attr( $drawer_id ) . '"'
					. '>'
					. '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 10h16M4 14h10"/></svg>'
					. $trans_label
					. '</button>';
				$drawers  .= $this->build_drawer( $post_id, $drawer_id, $trans_label, $trans_html, $this->print_url( $post_id, 'transcript', $opts ), self::print_lines_enabled( 'transcript', $opts ) );
			} elseif ( 'pdf' === $trans_type && '' !== $trans_pdf_url ) {
				$buttons .= '<a'
					. ' href="' . esc_url( $trans_pdf_url ) . '"'
					. ' class="servantly-single__res-btn"'
					. ' target="_blank"'
					. ' rel="noopener noreferrer"'
					. ' aria-label="' . esc_attr( wp_strip_all_tags( $trans_label ) ) . '"'
					. '>'
					. '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16M4 10h16M4 14h10"/></svg>'
					. $trans_label
					. '</a>';
			}
		}

		if ( '' === $buttons ) {
			return '';
		}

		$html  = '<div class="servantly-single__resources" style="' . esc_attr( self::resource_btn_vars( $opts ) ) . '">';
		$html .= $buttons;
		$html .= '</div>';
		$html .= $drawers;

		return $html;
	}

	/**
	 * CSS custom properties for the resource button colour chosen in Settings.
	 *
	 * @param array $opts Plugin options.
	 * @return string Declarations for a style attribute (unescaped).
	 */
	private static function resource_btn_vars( array $opts ): string {
		$style     = ! empty( $opts['resource_btn_style'] ) ? $opts['resource_btn_style'] : 'navy';
		$style_map = array(
			'navy'      => array(
				'bg'    => 'var(--servantly-navy)',
				'hover' => 'var(--servantly-navy-dark)',
				'text'  => '#ffffff',
			),
			'gold'      => array(
				'bg'    => 'var(--servantly-gold)',
				'hover' => 'var(--servantly-gold-dark)',
				'text'  => '#ffffff',
			),
			'secondary' => array(
				'bg'    => 'var(--servantly-secondary)',
				'hover' => 'var(--servantly-secondary-dark)',
				'text'  => '#ffffff',
			),
		);
		if ( 'custom' === $style ) {
			$bg_val   = ! empty( $opts['resource_btn_custom_bg'] ) ? sanitize_hex_color( $opts['resource_btn_custom_bg'] ) : '#1a2744';
			$text_val = ! empty( $opts['resource_btn_custom_text'] ) ? sanitize_hex_color( $opts['resource_btn_custom_text'] ) : '#ffffff';
			$css_vars = '--servantly-res-btn-bg:' . esc_attr( $bg_val ) . ';'
				. '--servantly-res-btn-text:' . esc_attr( $text_val ) . ';'
				. '--servantly-res-btn-hover:' . esc_attr( $bg_val ) . ';';
		} else {
			$colors   = $style_map[ $style ] ?? $style_map['navy'];
			$css_vars = '--servantly-res-btn-bg:' . $colors['bg'] . ';'
				. '--servantly-res-btn-text:' . $colors['text'] . ';'
				. '--servantly-res-btn-hover:' . $colors['hover'] . ';';
		}

		return $css_vars;
	}

	/**
	 * Whether the MP3 button is switched on for a sermon.
	 *
	 * A stored '1' or '0' on the sermon overrides the site-wide "Show the MP3
	 * button by default" setting; no stored value follows it.
	 *
	 * @since 2.3.0
	 * @param int $post_id Sermon post ID.
	 * @return bool
	 */
	public static function mp3_button_enabled( int $post_id ): bool {
		$choice = (string) get_post_meta( $post_id, 'sermon_mp3_enabled', true );
		if ( '1' === $choice || '0' === $choice ) {
			return '1' === $choice;
		}
		$opts = get_option( 'servantly_si_options', array() );
		return is_array( $opts ) && isset( $opts['resource_mp3_default'] ) && '1' === (string) $opts['resource_mp3_default'];
	}

	/**
	 * Audio file for the sermon's MP3 button.
	 *
	 * The file chosen in Manage Sermons wins; otherwise the sermon's podcast audio is used.
	 *
	 * @since 2.3.0
	 * @param int $post_id Sermon post ID.
	 * @return string URL, or '' when none is found.
	 */
	public static function get_sermon_audio_url( int $post_id ): string {
		$chosen = (string) get_post_meta( $post_id, 'sermon_mp3_url', true );
		return '' !== $chosen ? $chosen : self::detect_podcast_audio_url( $post_id );
	}

	/**
	 * Find podcast audio attached to a sermon by another plugin or the Media Library.
	 *
	 * Checks, in order: the `enclosure` meta used by WordPress core and PowerPress,
	 * Seriously Simple Podcasting's `audio_file` meta, then the first audio
	 * attachment. Filterable via `servantly_si_sermon_audio_url`.
	 *
	 * @since 2.3.0
	 * @param int $post_id Sermon post ID.
	 * @return string URL, or '' when none is found.
	 */
	public static function detect_podcast_audio_url( int $post_id ): string {
		$url = '';

		foreach ( (array) get_post_meta( $post_id, 'enclosure', false ) as $enclosure ) {
			$lines = preg_split( '/\r\n|\r|\n/', trim( (string) $enclosure ) );
			$first = trim( (string) ( $lines[0] ?? '' ) );
			$type  = strtolower( trim( (string) ( $lines[2] ?? '' ) ) );
			if ( self::is_audio_url( $first ) && ( '' === $type || 0 === strpos( $type, 'audio/' ) ) ) {
				$url = $first;
				break;
			}
		}

		if ( '' === $url ) {
			$ssp = trim( (string) get_post_meta( $post_id, 'audio_file', true ) );
			if ( self::is_audio_url( $ssp ) ) {
				$url = $ssp;
			}
		}

		if ( '' === $url ) {
			foreach ( get_attached_media( 'audio', $post_id ) as $attachment ) {
				$attachment_url = (string) wp_get_attachment_url( $attachment->ID );
				if ( '' !== $attachment_url ) {
					$url = $attachment_url;
					break;
				}
			}
		}

		/**
		 * Filters the podcast audio URL detected for a sermon's MP3 button.
		 *
		 * Only used when no MP3 was chosen for the sermon in Manage Sermons.
		 *
		 * @since 2.3.0
		 * @param string $url     Detected URL, or ''.
		 * @param int    $post_id Sermon post ID.
		 */
		$url = (string) apply_filters( 'servantly_si_sermon_audio_url', $url, $post_id );

		return self::is_audio_url( $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Whether a string is an http(s) URL.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	private static function is_audio_url( string $url ): bool {
		return '' !== $url && 1 === preg_match( '#^https?://\S+$#i', $url );
	}

	/**
	 * URL of the printable view for a drawer, or '' when its printer icon is off.
	 *
	 * @param int    $post_id Sermon post ID.
	 * @param string $kind    'notes' or 'transcript'.
	 * @param array  $opts    Plugin options.
	 * @return string
	 */
	private function print_url( int $post_id, string $kind, array $opts ): string {
		$key = 'notes' === $kind ? 'resource_notes_print' : 'resource_transcript_print';
		if ( ! isset( $opts[ $key ] ) || '1' !== (string) $opts[ $key ] ) {
			return '';
		}
		return add_query_arg( self::PRINT_QUERY_VAR, $kind, get_permalink( $post_id ) );
	}

	/**
	 * Serve the printable notes/transcript page for `?servantly_print=notes|transcript`.
	 *
	 * Falls through to the normal sermon page when the printer icon is switched
	 * off, the resource is not an enabled HTML drawer, or the post is password protected.
	 *
	 * @since 2.3.0
	 */
	public function maybe_render_print_view(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public view of published content.
		if ( ! isset( $_GET[ self::PRINT_QUERY_VAR ] ) || ! $this->is_single_sermon() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public view of published content.
		$resource = sanitize_key( wp_unslash( $_GET[ self::PRINT_QUERY_VAR ] ) );
		if ( 'notes' !== $resource && 'transcript' !== $resource ) {
			return;
		}

		$post_id = (int) get_queried_object_id();
		$opts    = get_option( 'servantly_si_options', array() );
		$opts    = is_array( $opts ) ? $opts : array();
		if ( ! $post_id || post_password_required( $post_id ) || '' === $this->print_url( $post_id, $resource, $opts ) ) {
			return;
		}

		$prefix  = 'notes' === $resource ? 'sermon_notes' : 'sermon_transcript';
		$content = (string) get_post_meta( $post_id, $prefix . '_html', true );
		if ( '1' !== get_post_meta( $post_id, $prefix . '_enabled', true )
			|| 'html' !== (string) get_post_meta( $post_id, $prefix . '_type', true )
			|| '' === $content ) {
			return;
		}

		$label_key = 'notes' === $resource ? 'resource_notes_label' : 'resource_transcript_label';
		$label     = ! empty( $opts[ $label_key ] )
			? (string) $opts[ $label_key ]
			: ( 'notes' === $resource ? __( 'Sermon Notes', 'servantly-sermon-importer' ) : __( 'Sermon Transcript', 'servantly-sermon-importer' ) );

		$heading = self::sermon_heading( $post_id );

		wp_register_style( 'servantlySermons', SERVANTLY_SI_URL . 'assets/css/sermons.css', array(), SERVANTLY_SI_VERSION );
		wp_add_inline_style( 'servantlySermons', SERVANTLY_SI_Palettes::build_root_css( SERVANTLY_SI_Palettes::get_resolved_tokens() ) );
		wp_register_style( 'servantlySermonPrint', SERVANTLY_SI_URL . 'assets/css/sermon-print.css', array( 'servantlySermons' ), SERVANTLY_SI_VERSION );
		wp_register_script( 'servantlySermonPrint', SERVANTLY_SI_URL . 'assets/js/sermon-print.js', array(), SERVANTLY_SI_VERSION, true );

		status_header( 200 );
		header( 'X-Robots-Tag: noindex, nofollow' );

		require_once SERVANTLY_SI_DIR . 'templates/print-resource.php';
		servantly_si_render_print_resource(
			array(
				'lines'     => self::print_lines_enabled( $resource, $opts ),
				'site'      => get_bloginfo( 'name' ),
				'label'     => wp_strip_all_tags( $label ),
				'title'     => $heading['title'],
				'meta'      => $heading['meta'],
				'permalink' => (string) get_permalink( $post_id ),
				'content'   => $content,
			)
		);
		exit;
	}

	/**
	 * Sermon title and "speaker · date · scripture" line used in drawer and print headers.
	 *
	 * @param int $post_id Sermon post ID.
	 * @return array{title: string, meta: string} Plain text.
	 */
	private static function sermon_heading( int $post_id ): array {
		$speaker_terms = wp_get_post_terms( $post_id, 'servantly_si_sermon_speaker' );
		$meta          = array_filter(
			array(
				! is_wp_error( $speaker_terms ) && ! empty( $speaker_terms ) ? $speaker_terms[0]->name : '',
				get_the_date( 'F j, Y', $post_id ),
				sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_scripture', true ) ),
			)
		);

		return array(
			'title' => wp_strip_all_tags( get_the_title( $post_id ) ),
			'meta'  => implode( ' · ', $meta ),
		);
	}

	/**
	 * Build a single full-height drawer panel.
	 *
	 * The header shows the sermon title and details; the drawer's label (e.g.
	 * "Study Guide") names the dialog for screen readers.
	 *
	 * @param int    $post_id   Sermon post ID.
	 * @param string $id        HTML id attribute.
	 * @param string $title     Drawer label.
	 * @param string $content   Raw HTML/text content.
	 * @param string $print_url   Printable view URL; adds a printer icon when set.
	 * @param bool   $print_lines Add a ruled "My Notes" column when the drawer is printed.
	 * @return string
	 */
	private function build_drawer( int $post_id, string $id, string $title, string $content, string $print_url = '', bool $print_lines = false ): string {
		$heading     = self::sermon_heading( $post_id );
		$print_label = '';
		$print_extra = '';

		// Allow basic formatting tags; plain text passes through safely.
		$safe_content = wp_kses_post( $content );

		$close_button = '<button type="button" class="servantly-res-drawer__close" aria-label="' . esc_attr__( 'Close panel', 'servantly-sermon-importer' ) . '">'
			. '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
			. '</button>';

		if ( '' !== $print_url ) {
			$close_button = '<div class="servantly-res-drawer__actions">'
				. '<a class="servantly-res-drawer__print" href="' . esc_url( $print_url ) . '"'
				. ' aria-label="' . esc_attr__( 'Print or save as PDF', 'servantly-sermon-importer' ) . '"'
				. ' title="' . esc_attr__( 'Print or save as PDF', 'servantly-sermon-importer' ) . '">'
				. '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>'
				. '</a>'
				. $close_button
				. '</div>';

			// Shown only when the drawer itself is printed.
			if ( $print_lines ) {
				$print_label  = '<span class="servantly-res-drawer__lines-label" aria-hidden="true">' . esc_html__( 'My Notes', 'servantly-sermon-importer' ) . '</span>';
				$print_extra .= '<div class="servantly-res-drawer__more-lines" aria-hidden="true"></div>';
			}
			$print_extra .= '<div class="servantly-res-drawer__print-footer" aria-hidden="true">'
				. esc_html( implode( ' · ', array_filter( array( wp_strip_all_tags( $title ), get_bloginfo( 'name' ) ) ) ) )
				. '<br />' . esc_html( (string) get_permalink( $post_id ) )
				. '</div>';
		}

		return '<div'
			. ' id="' . esc_attr( $id ) . '"'
			. ' class="servantly-res-drawer' . ( $print_lines && '' !== $print_url ? ' servantly-res-drawer--lines' : '' ) . '"'
			. ' role="dialog"'
			. ' aria-modal="true"'
			. ' aria-label="' . esc_attr( wp_strip_all_tags( $title ) ) . '"'
			. ' aria-hidden="true"'
			. '>'
			. '<div class="servantly-res-drawer__panel">'
			. '<div class="servantly-res-drawer__header">'
			. '<div class="servantly-res-drawer__heading">'
			. '<h2 class="servantly-res-drawer__title">' . esc_html( $heading['title'] ) . '</h2>'
			. ( '' !== $heading['meta'] ? '<p class="servantly-res-drawer__meta">' . esc_html( $heading['meta'] ) . '</p>' : '' )
			. '</div>'
			. $close_button
			. '</div>'
			. '<div class="servantly-res-drawer__body">'
			. $safe_content
			. $print_label
			. '</div>'
			. $print_extra
			. '</div>'
			. '</div>';
	}

	/**
	 * Whether the "Add lined note-taking space when printed" option is on for a drawer.
	 *
	 * @param string $kind 'notes' or 'transcript'.
	 * @param array  $opts Plugin options.
	 * @return bool
	 */
	private static function print_lines_enabled( string $kind, array $opts ): bool {
		$key = 'resource_' . $kind . '_print_lines';
		return isset( $opts[ $key ] ) && '1' === (string) $opts[ $key ];
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Whether the current page is the sermon archive (uses our page template).
	 *
	 * @return bool
	 */
	private function is_sermon_archive_page(): bool {
		if ( ! is_page() ) {
			return false;
		}

		return self::TEMPLATE_FILE === get_post_meta( get_the_ID(), '_wp_page_template', true );
	}

	/**
	 * Whether the current view is a single post in the Sermons category.
	 *
	 * @return bool
	 */
	private function is_single_sermon(): bool {
		return is_singular( 'post' ) && in_category( 'sermons' );
	}

	/**
	 * Convert a YouTube watch URL to an embed URL.
	 *
	 * Handles both youtube.com/watch?v=ID and youtu.be/ID formats.
	 *
	 * @param string $youtube_url YouTube watch URL.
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
			$video_id = ltrim( $parsed['path'], '/' );
		}

		return $video_id ? 'https://www.youtube.com/embed/' . rawurlencode( $video_id ) : '';
	}

	/**
	 * Build a Bible.com URL for a scripture reference.
	 *
	 * Parses a reference like "John 3:16", "Romans 8:28-30", or "Genesis 1"
	 * and returns the corresponding Bible.com URL with the given version ID.
	 * Returns an empty string if the book cannot be identified.
	 *
	 * @param string $reference  Raw scripture reference.
	 * @param string $version_id Bible.com version ID (e.g. "100" for NASB).
	 * @return string URL or empty string.
	 */
	private function build_bible_url( string $reference, string $version_id ): string {
		// Map of lowercase book name variants → Bible.com USFM abbreviation.
		$books = array(
			'genesis'         => 'GEN',
			'gen'             => 'GEN',
			'exodus'          => 'EXO',
			'exo'             => 'EXO',
			'ex'              => 'EXO',
			'leviticus'       => 'LEV',
			'lev'             => 'LEV',
			'numbers'         => 'NUM',
			'num'             => 'NUM',
			'deuteronomy'     => 'DEU',
			'deut'            => 'DEU',
			'deu'             => 'DEU',
			'joshua'          => 'JOS',
			'josh'            => 'JOS',
			'jos'             => 'JOS',
			'judges'          => 'JDG',
			'judg'            => 'JDG',
			'jdg'             => 'JDG',
			'ruth'            => 'RUT',
			'1 samuel'        => '1SA',
			'1samuel'         => '1SA',
			'1 sam'           => '1SA',
			'1sam'            => '1SA',
			'2 samuel'        => '2SA',
			'2samuel'         => '2SA',
			'2 sam'           => '2SA',
			'2sam'            => '2SA',
			'1 kings'         => '1KI',
			'1kings'          => '1KI',
			'1 ki'            => '1KI',
			'1ki'             => '1KI',
			'2 kings'         => '2KI',
			'2kings'          => '2KI',
			'2 ki'            => '2KI',
			'2ki'             => '2KI',
			'1 chronicles'    => '1CH',
			'1chronicles'     => '1CH',
			'1 chron'         => '1CH',
			'1chron'          => '1CH',
			'1 chr'           => '1CH',
			'1chr'            => '1CH',
			'2 chronicles'    => '2CH',
			'2chronicles'     => '2CH',
			'2 chron'         => '2CH',
			'2chron'          => '2CH',
			'2 chr'           => '2CH',
			'2chr'            => '2CH',
			'ezra'            => 'EZR',
			'nehemiah'        => 'NEH',
			'neh'             => 'NEH',
			'esther'          => 'EST',
			'esth'            => 'EST',
			'job'             => 'JOB',
			'psalms'          => 'PSA',
			'psalm'           => 'PSA',
			'ps'              => 'PSA',
			'psa'             => 'PSA',
			'proverbs'        => 'PRO',
			'prov'            => 'PRO',
			'pro'             => 'PRO',
			'ecclesiastes'    => 'ECC',
			'eccl'            => 'ECC',
			'ecc'             => 'ECC',
			'song of solomon' => 'SNG',
			'song of songs'   => 'SNG',
			'song'            => 'SNG',
			'sos'             => 'SNG',
			'isaiah'          => 'ISA',
			'isa'             => 'ISA',
			'jeremiah'        => 'JER',
			'jer'             => 'JER',
			'lamentations'    => 'LAM',
			'lam'             => 'LAM',
			'ezekiel'         => 'EZK',
			'ezek'            => 'EZK',
			'eze'             => 'EZK',
			'daniel'          => 'DAN',
			'dan'             => 'DAN',
			'hosea'           => 'HOS',
			'hos'             => 'HOS',
			'joel'            => 'JOL',
			'amos'            => 'AMO',
			'obadiah'         => 'OBA',
			'obad'            => 'OBA',
			'jonah'           => 'JON',
			'jon'             => 'JON',
			'micah'           => 'MIC',
			'mic'             => 'MIC',
			'nahum'           => 'NAM',
			'nah'             => 'NAM',
			'habakkuk'        => 'HAB',
			'hab'             => 'HAB',
			'zephaniah'       => 'ZEP',
			'zeph'            => 'ZEP',
			'haggai'          => 'HAG',
			'hag'             => 'HAG',
			'zechariah'       => 'ZEC',
			'zech'            => 'ZEC',
			'malachi'         => 'MAL',
			'mal'             => 'MAL',
			'matthew'         => 'MAT',
			'matt'            => 'MAT',
			'mat'             => 'MAT',
			'mark'            => 'MRK',
			'mrk'             => 'MRK',
			'luke'            => 'LUK',
			'luk'             => 'LUK',
			'john'            => 'JHN',
			'jhn'             => 'JHN',
			'acts'            => 'ACT',
			'act'             => 'ACT',
			'romans'          => 'ROM',
			'rom'             => 'ROM',
			'1 corinthians'   => '1CO',
			'1corinthians'    => '1CO',
			'1 cor'           => '1CO',
			'1cor'            => '1CO',
			'2 corinthians'   => '2CO',
			'2corinthians'    => '2CO',
			'2 cor'           => '2CO',
			'2cor'            => '2CO',
			'galatians'       => 'GAL',
			'gal'             => 'GAL',
			'ephesians'       => 'EPH',
			'eph'             => 'EPH',
			'philippians'     => 'PHP',
			'phil'            => 'PHP',
			'php'             => 'PHP',
			'colossians'      => 'COL',
			'col'             => 'COL',
			'1 thessalonians' => '1TH',
			'1thessalonians'  => '1TH',
			'1 thess'         => '1TH',
			'1thess'          => '1TH',
			'1 th'            => '1TH',
			'2 thessalonians' => '2TH',
			'2thessalonians'  => '2TH',
			'2 thess'         => '2TH',
			'2thess'          => '2TH',
			'2 th'            => '2TH',
			'1 timothy'       => '1TI',
			'1timothy'        => '1TI',
			'1 tim'           => '1TI',
			'1tim'            => '1TI',
			'2 timothy'       => '2TI',
			'2timothy'        => '2TI',
			'2 tim'           => '2TI',
			'2tim'            => '2TI',
			'titus'           => 'TIT',
			'tit'             => 'TIT',
			'philemon'        => 'PHM',
			'phlm'            => 'PHM',
			'phm'             => 'PHM',
			'hebrews'         => 'HEB',
			'heb'             => 'HEB',
			'james'           => 'JAS',
			'jas'             => 'JAS',
			'1 peter'         => '1PE',
			'1peter'          => '1PE',
			'1 pet'           => '1PE',
			'1pet'            => '1PE',
			'2 peter'         => '2PE',
			'2peter'          => '2PE',
			'2 pet'           => '2PE',
			'2pet'            => '2PE',
			'1 john'          => '1JN',
			'1john'           => '1JN',
			'1 jn'            => '1JN',
			'1jn'             => '1JN',
			'2 john'          => '2JN',
			'2john'           => '2JN',
			'2 jn'            => '2JN',
			'2jn'             => '2JN',
			'3 john'          => '3JN',
			'3john'           => '3JN',
			'3 jn'            => '3JN',
			'3jn'             => '3JN',
			'jude'            => 'JUD',
			'revelation'      => 'REV',
			'rev'             => 'REV',
		);

		// Normalise: collapse multiple spaces, trim.
		$ref   = trim( preg_replace( '/\s+/', ' ', $reference ) );
		$lower = strtolower( $ref );

		// Try to match a book from the longest possible prefix down.
		$abbr    = '';
		$rest    = '';
		$matched = '';
		foreach ( $books as $name => $code ) {
			if (
				0 === strpos( $lower, $name ) &&
				strlen( $name ) > strlen( $matched )
			) {
				$matched = $name;
				$abbr    = $code;
				$rest    = ltrim( substr( $ref, strlen( $name ) ) );
			}
		}

		if ( ! $abbr ) {
			return '';
		}

		// Parse optional chapter and verse from the remainder.
		// Accepts: "3:16", "3:16-18", "3", " 3:16", etc.
		$chapter = '';
		$verse   = '';
		if ( preg_match( '/^\s*(\d+)(?::(\d+)(?:-\d+)?)?/', $rest, $m ) ) {
			$chapter = $m[1];
			$verse   = $m[2] ?? '';
		}

		if ( ! $chapter ) {
			// Book-only reference — link to chapter 1.
			// The version ID alone is sufficient; appending the slug suffix causes rendering issues.
			return 'https://www.bible.com/bible/' . rawurlencode( $version_id ) . '/' . $abbr . '.1';
		}

		return 'https://www.bible.com/bible/' . rawurlencode( $version_id ) . '/' . $abbr . '.' . $chapter;
	}

	/**
	 * Remove all YouTube auto-embed output from the post content so our
	 * injected iframe is the only player on the page.
	 *
	 * WordPress renders the Gutenberg embed block as a <figure class="wp-block-embed">
	 * wrapping an iframe before our filter runs. Stripping just the iframe leaves the
	 * figure wrapper behind as a visible black box, so we strip the whole figure.
	 *
	 * @param string $content Post content.
	 * @return string Cleaned content.
	 */
	private function strip_youtube_auto_embeds( string $content ): string {
		// Full Gutenberg embed block (figure + wrapper div + iframe).
		$content = preg_replace(
			'#<figure[^>]+class="[^"]*wp-block-embed[^"]*"[^>]*>.*?</figure>#is',
			'',
			$content
		);

		// Bare YouTube URLs on their own line (Classic Editor / oEmbed pattern).
		$content = preg_replace(
			'#\s*https?://(www\.)?(youtube\.com/watch|youtu\.be)/[^\s<"\']+\s*#i',
			'',
			$content
		);

		// Any remaining standalone YouTube iframe (pasted directly into Classic Editor).
		$content = preg_replace(
			'#<iframe[^>]+src=["\']https?://(www\.)?youtube(?:-nocookie)?\.com/embed/[^"\']*["\'][^>]*>.*?</iframe>#is',
			'',
			$content
		);

		return $content;
	}

	/**
	 * Whether the current view is a taxonomy or category archive that
	 * displays sermon posts.
	 *
	 * Covers:
	 *  - sermon_book, sermon_speaker, sermon_series term archives
	 *  - The Sermons category archive
	 *  - Standard WordPress post_tag archives (tags applied to sermons)
	 *
	 * @return bool
	 */
	private function is_sermon_taxonomy(): bool {
		return is_tax( array( 'servantly_si_sermon_book', 'servantly_si_sermon_speaker', 'servantly_si_sermon_series' ) )
			|| is_category( 'sermons' )
			|| is_tag();
	}
}
