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
	 * Register hooks. Called once from the main plugin file.
	 */
	public function register(): void {
		add_filter( 'theme_page_templates', array( $this, 'add_template' ) );
		add_filter( 'template_include', array( $this, 'load_template' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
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
		$scripture = sanitize_text_field( (string) get_post_meta( $post_id, 'sermon_scripture', true ) );
		$youtube   = esc_url( (string) get_post_meta( $post_id, 'sermon_youtube_url', true ) );
		$post_date = get_the_date( 'F j, Y', $post_id );

		$speaker_terms = wp_get_post_terms( $post_id, 'servantly_si_sermon_speaker' );
		$book_terms    = wp_get_post_terms( $post_id, 'servantly_si_sermon_book' );
		$series_terms  = wp_get_post_terms( $post_id, 'servantly_si_sermon_series' );

		$speaker_term = ! is_wp_error( $speaker_terms ) && ! empty( $speaker_terms ) ? $speaker_terms[0] : null;
		$book_term    = ! is_wp_error( $book_terms ) && ! empty( $book_terms ) ? $book_terms[0] : null;
		$series_term  = ! is_wp_error( $series_terms ) && ! empty( $series_terms ) ? $series_terms[0] : null;

		$speaker = $speaker_term ? esc_html( $speaker_term->name ) : '';
		$book    = $book_term ? esc_html( $book_term->name ) : '';
		$series  = $series_term ? esc_html( $series_term->name ) : '';

		// ── Header meta block (before content) ───────────────────────────
		$before = '<div class="servantly-single__meta">'
			. '<h1 class="servantly-single__title">' . esc_html( get_the_title( $post_id ) ) . '</h1>';

		// Speaker — Date (CCCH pattern: "Jack Hibbs – 04/12/2026").
		$before .= '<p class="servantly-single__byline">';
		if ( $speaker && $speaker_term ) {
			$speaker_url = get_term_link( $speaker_term, 'servantly_si_sermon_speaker' );
			if ( ! is_wp_error( $speaker_url ) ) {
				$before .= '<a href="' . esc_url( $speaker_url ) . '" class="servantly-single__speaker-link">' . $speaker . '</a>';
			} else {
				$before .= '<span class="servantly-single__speaker">' . $speaker . '</span>';
			}
		}
		if ( $speaker && $post_date ) {
			$before .= '<span class="servantly-single__byline-sep"> &bull; </span>';
		}
		if ( $post_date ) {
			$before .= '<span class="servantly-single__date">' . esc_html( $post_date ) . '</span>';
		}
		$before .= '</p>';

		// Series badge (shown as a pill just below the byline if present).
		if ( $series && $series_term ) {
			$series_url = get_term_link( $series_term, 'servantly_si_sermon_series' );
			$before    .= '<p class="servantly-single__series-line">';
			if ( ! is_wp_error( $series_url ) ) {
				$before .= '<a href="' . esc_url( $series_url ) . '" class="servantly-single__series-badge">' . $series . '</a>';
			} else {
				$before .= '<span class="servantly-single__series-badge">' . $series . '</span>';
			}
			$before .= '</p>';
		}

		// Scripture reference.
		if ( $scripture ) {
			$sc_enabled = ! empty( $opts['scripture_link_enabled'] ) && '1' === $opts['scripture_link_enabled'];
			$sc_version = sanitize_text_field( $opts['scripture_link_translation'] ?? '100' );
			$bible_url  = $sc_enabled ? $this->build_bible_url( $scripture, $sc_version ) : '';

			$before .= '<p class="servantly-single__scripture">'
				. '<span class="servantly-single__scripture-label">' . esc_html__( 'Reference:', 'servantly-sermon-importer' ) . '</span> ';

			if ( $bible_url ) {
				$before .= '<a href="' . esc_url( $bible_url ) . '" target="_blank" rel="noopener noreferrer" class="servantly-single__scripture-link">'
					. esc_html( $scripture )
					. '</a>';
			} else {
				$before .= esc_html( $scripture );
			}

			$before .= '</p>';
		}

		// Embedded video player.
		if ( $youtube ) {
			$embed_url = $this->youtube_embed_url( $youtube );
			if ( $embed_url ) {
				$before .= '<div class="servantly-single__player-wrap">'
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
		$before .= $this->build_resource_buttons( $post_id );
		$before .= '</div>';

		// ── Tag badges (after content) ────────────────────────────────────
		// All tags share the same .servantly-single__tag class (one dark style,
		// matching CCCH's uniform badge presentation).
		$after = '';
		$tags  = array();

		if ( $book_term ) {
			$book_url = get_term_link( $book_term, 'servantly_si_sermon_book' );
			$url      = ! is_wp_error( $book_url ) ? esc_url( $book_url ) : '';
			$tags[]   = $url
				? '<a href="' . $url . '" class="servantly-single__tag">' . $book . '</a>'
				: '<span class="servantly-single__tag">' . $book . '</span>';
		}

		if ( $series_term ) {
			$series_url_link = get_term_link( $series_term, 'servantly_si_sermon_series' );
			$url             = ! is_wp_error( $series_url_link ) ? esc_url( $series_url_link ) : '';
			$tags[]          = $url
				? '<a href="' . $url . '" class="servantly-single__tag">' . $series . '</a>'
				: '<span class="servantly-single__tag">' . $series . '</span>';
		}

		if ( $speaker_term ) {
			$speaker_tag_url = get_term_link( $speaker_term, 'servantly_si_sermon_speaker' );
			$url             = ! is_wp_error( $speaker_tag_url ) ? esc_url( $speaker_tag_url ) : '';
			$tags[]          = $url
				? '<a href="' . $url . '" class="servantly-single__tag">' . $speaker . '</a>'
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

		if ( ! empty( $tags ) ) {
			$after .= '<div class="servantly-single__tags">'
				. '<span class="servantly-single__tags-label">' . esc_html__( 'Tags:', 'servantly-sermon-importer' ) . '</span>'
				. implode( '', $tags )
				. '</div>';
		}

		// Sermon description (editable note / summary below the video).
		// Stored via wp_kses_post so HTML is allowed; plain-text entries get
		// newlines converted to <br> tags for readable output.
		$description = (string) get_post_meta( $post_id, 'sermon_description', true );
		if ( '' !== $description ) {
			$desc_style_raw = isset( $opts['description_style'] ) ? sanitize_key( $opts['description_style'] ) : 'article';
			$desc_style     = in_array( $desc_style_raw, array( 'classic', 'article', 'summary', 'minimal', 'cards' ), true ) ? $desc_style_raw : 'article';
			$desc_class     = 'servantly-single__description servantly-single__description--' . $desc_style;
			$after         .= '<div class="' . esc_attr( $desc_class ) . '">'
				. wp_kses_post( nl2br( $description ) )
				. '</div>';
		}

		// Wrap everything in a full-width div with the background colour set as a
		// PHP-rendered inline style. This div sits INSIDE .container-wrap and
		// visually fills it completely — exactly what WPBakery full-width rows do.
		// Because it is rendered server-side before Salient's JS runs, the theme
		// can never override it, and no JavaScript counter-attack is needed.
		$raw_bg       = isset( $opts['single_bg_color'] ) ? sanitize_hex_color( $opts['single_bg_color'] ) : '';
		$bg           = $raw_bg ? $raw_bg : self::SERMON_BG;
		$layout       = isset( $opts['single_sermon_layout'] ) ? sanitize_key( $opts['single_sermon_layout'] ) : 'classic';
		$layout_class = in_array( $layout, array( 'classic', 'hero', 'minimal', 'sidebar' ), true ) ? ' servantly-single__bg-wrap--' . $layout : ' servantly-single__bg-wrap--classic';
		$wrap_open    = '<div class="servantly-single__bg-wrap' . $layout_class . '" style="background-color:' . esc_attr( $bg ) . ';">';

		// Hero layout: prepend a full-bleed thumbnail header with gradient overlay.
		if ( 'hero' === $layout ) {
			$thumbnail_url = esc_url( (string) get_post_meta( $post_id, 'sermon_thumbnail', true ) );
			$bg_style      = $thumbnail_url ? ' style="background-image:url(' . $thumbnail_url . ');"' : '';
			$wrap_open    .= '<div class="servantly-single__hero-header"' . $bg_style . '>'
				. '<div class="servantly-single__hero-overlay"></div>'
				. '<div class="servantly-single__hero-header-inner">'
				. '<h1 class="servantly-single__hero-title">' . esc_html( get_the_title( $post_id ) ) . '</h1>';
			if ( $series && $series_term ) {
				$series_url_h = get_term_link( $series_term, 'servantly_si_sermon_series' );
				$wrap_open   .= '<p class="servantly-single__hero-series">';
				if ( ! is_wp_error( $series_url_h ) ) {
					$wrap_open .= '<a href="' . esc_url( $series_url_h ) . '">' . $series . '</a>';
				} else {
					$wrap_open .= $series;
				}
				$wrap_open .= '</p>';
			}
			$wrap_open .= '</div></div>';
		}

		$wrap_open .= '<div class="servantly-single__content-inner">';
		$wrap_close = '</div></div>';

		return $wrap_open . $before . $content . $after . $wrap_close;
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
		$mp3_enabled   = '1' === get_post_meta( $post_id, 'sermon_mp3_enabled', true );
		$mp3_url       = (string) get_post_meta( $post_id, 'sermon_mp3_url', true );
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
				$drawers  .= $this->build_drawer( $drawer_id, $notes_label, $notes_html );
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
				$drawers  .= $this->build_drawer( $drawer_id, $trans_label, $trans_html );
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

		// Resolve button colors from settings.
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

		$html  = '<div class="servantly-single__resources" style="' . esc_attr( $css_vars ) . '">';
		$html .= $buttons;
		$html .= '</div>';
		$html .= $drawers;

		return $html;
	}

	/**
	 * Build a single full-height drawer panel.
	 *
	 * @param string $id      HTML id attribute.
	 * @param string $title   Drawer heading.
	 * @param string $content Raw HTML/text content.
	 * @return string
	 */
	private function build_drawer( string $id, string $title, string $content ): string {
		// Allow basic formatting tags; plain text passes through safely.
		$safe_content = wp_kses_post( $content );

		return '<div'
			. ' id="' . esc_attr( $id ) . '"'
			. ' class="servantly-res-drawer"'
			. ' role="dialog"'
			. ' aria-modal="true"'
			. ' aria-label="' . esc_attr( wp_strip_all_tags( $title ) ) . '"'
			. ' aria-hidden="true"'
			. '>'
			. '<div class="servantly-res-drawer__panel">'
			. '<div class="servantly-res-drawer__header">'
			. '<h2 class="servantly-res-drawer__title">' . esc_html( wp_strip_all_tags( $title ) ) . '</h2>'
			. '<button type="button" class="servantly-res-drawer__close" aria-label="' . esc_attr__( 'Close panel', 'servantly-sermon-importer' ) . '">'
			. '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
			. '</button>'
			. '</div>'
			. '<div class="servantly-res-drawer__body">'
			. $safe_content
			. '</div>'
			. '</div>'
			. '</div>';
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
