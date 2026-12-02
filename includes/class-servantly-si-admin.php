<?php
/**
 * Admin UI, Settings API registration, and import action handler.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers settings, adds the admin menu page, and handles the import action.
 */
class SERVANTLY_SI_Admin {

	private const OPTION_GROUP   = 'servantly_si_settings';
	private const OPTION_NAME    = 'servantly_si_options';
	private const CAPABILITY     = 'manage_options';
	private const IMPORT_ACTION  = 'servantly_si_run_import';
	private const SAVE_ACTION    = 'servantly_si_save_sermon';
	private const SERMONS_PER_PG = 20;

	/** Admin-post action slug for bulk taxonomy merge (speakers / books / series). */
	private const BULK_MERGE_ACTION = 'servantly_si_bulk_tax_merge';

	/** Admin-post action slug for auto-merging exact-duplicate taxonomy terms. */
	private const FIX_DUPES_ACTION = 'servantly_si_fix_duplicate_terms';

	/**
	 * WhoKnew Shield Pro plugin basename (must match Pro main file path).
	 *
	 * @var string
	 */
	private const SHIELD_PRO_PLUGIN = 'whoknew-shield-pro/whoknew-shield-pro.php';

	/**
	 * WhoKnew Signal Pro plugin basename (must match Pro main file path).
	 *
	 * @var string
	 */
	private const SIGNAL_PRO_PLUGIN = 'whoknew-signal-push-notifications-pro/whoknew-signal-push-notifications-pro.php';

	/**
	 * Whether to show the in-admin WhoKnew Shield™ upsell tab.
	 *
	 * Hidden when Shield Pro is active and the license is usable (`active` or
	 * `expired_grace`), using options written by Shield Pro — no remote calls here.
	 */
	public static function should_show_shield_upsell_tab(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( self::SHIELD_PRO_PLUGIN ) ) {
			return true;
		}

		$status = (string) get_option( 'whoknewshieldpro_license_status', '' );
		if ( in_array( $status, array( 'active', 'expired_grace' ), true ) ) {
			return false;
		}

		$cached = get_option( 'whoknewshieldpro_license_valid', false );

		return ! filter_var( $cached, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Whether to show the in-admin WhoKnew Signal™ upsell tab.
	 *
	 * Hidden when Signal Pro is active and the license is usable (`active` or
	 * `expired_grace`), using options written by Signal Pro — no remote calls here.
	 */
	public static function should_show_signal_upsell_tab(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active( self::SIGNAL_PRO_PLUGIN ) ) {
			return true;
		}

		$status = (string) get_option( 'wkspnpro_license_status', '' );
		if ( in_array( $status, array( 'active', 'expired_grace' ), true ) ) {
			return false;
		}

		$cached = get_option( 'wkspnpro_license_valid', false );

		return ! filter_var( $cached, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Register Settings API fields and AJAX handlers. Called on `admin_init`.
	 */
	public function register(): void {
		add_action( 'load-toplevel_page_servantly-sermon-importer', array( $this, 'maybe_redirect_hidden_shield_tab' ) );
		add_action( 'load-toplevel_page_servantly-sermon-importer', array( $this, 'maybe_redirect_hidden_signal_tab' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_shield_tab_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_signal_tab_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_' . self::SAVE_ACTION, array( $this, 'ajax_save_sermon' ) );
		add_action( 'wp_ajax_servantly_si_clear_live_cache', array( $this, 'ajax_clear_live_cache' ) );
		add_action( 'wp_ajax_servantly_si_toggle_lock', array( $this, 'ajax_toggle_lock' ) );
		add_action( 'wp_ajax_servantly_si_preview_title_map', array( $this, 'ajax_preview_title_map' ) );
		add_action( 'updated_option', array( $this, 'handle_option_updated' ), 10, 3 );
		add_action( 'admin_post_' . self::BULK_MERGE_ACTION, array( $this, 'handle_bulk_tax_merge' ) );
		add_action( 'admin_post_' . self::FIX_DUPES_ACTION, array( $this, 'handle_fix_duplicate_terms' ) );
		add_action( 'admin_notices', array( $this, 'render_missing_sermon_data_notice' ) );
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
			)
		);

		add_settings_section(
			'servantly_si_main',
			__( 'YouTube API Connection', 'servantly-sermon-importer' ),
			'__return_null',
			self::OPTION_NAME
		);

		add_settings_field(
			'api_key',
			__( 'YouTube API Key', 'servantly-sermon-importer' ),
			array( $this, 'render_api_key_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'channel_id',
			__( 'Channel ID', 'servantly-sermon-importer' ),
			array( $this, 'render_channel_id_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_section(
			'servantly_si_discussion',
			__( 'Comments & discussions', 'servantly-sermon-importer' ),
			'__return_null',
			self::OPTION_NAME
		);

		add_settings_field(
			'comments_policy',
			__( 'WordPress comments', 'servantly-sermon-importer' ),
			array( $this, 'render_comments_policy_field' ),
			self::OPTION_NAME,
			'servantly_si_discussion'
		);

		add_settings_field(
			'single_bg_color',
			__( 'Sermon Page Background', 'servantly-sermon-importer' ),
			array( $this, 'render_bg_color_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'scripture_link_enabled',
			__( 'Scripture Links', 'servantly-sermon-importer' ),
			array( $this, 'render_scripture_link_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'hero_label',
			__( 'Homepage Hero Label', 'servantly-sermon-importer' ),
			array( $this, 'render_hero_label_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'watch_page_url',
			__( 'Watch online page URL', 'servantly-sermon-importer' ),
			array( $this, 'render_watch_page_url_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'watch_live_chat_enabled',
			__( 'Watch page live chat', 'servantly-sermon-importer' ),
			array( $this, 'render_watch_live_chat_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'strip_pastor_prefix_on_import',
			__( 'Speaker names', 'servantly-sermon-importer' ),
			array( $this, 'render_strip_pastor_prefix_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'import_excerpt_source',
			__( 'Meta description source', 'servantly-sermon-importer' ),
			array( $this, 'render_import_excerpt_source_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'hide_vertical_videos',
			__( 'Vertical videos', 'servantly-sermon-importer' ),
			array( $this, 'render_hide_vertical_videos_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_field(
			'speaker_filter_priority',
			__( 'Teaching library speaker order', 'servantly-sermon-importer' ),
			array( $this, 'render_speaker_filter_priority_field' ),
			self::OPTION_NAME,
			'servantly_si_main'
		);

		add_settings_section(
			'servantly_si_palette',
			__( 'Front-end color palette', 'servantly-sermon-importer' ),
			array( $this, 'render_palette_section_intro' ),
			self::OPTION_NAME
		);

		add_settings_field(
			'frontend_palette',
			__( 'Palette', 'servantly-sermon-importer' ),
			array( $this, 'render_frontend_palette_field' ),
			self::OPTION_NAME,
			'servantly_si_palette'
		);

		add_settings_field(
			'palette_custom',
			__( 'Custom colors', 'servantly-sermon-importer' ),
			array( $this, 'render_palette_custom_field' ),
			self::OPTION_NAME,
			'servantly_si_palette'
		);

		// ── Archive Page Labels section ───────────────────────────────────────
		add_settings_section(
			'servantly_si_archive_labels',
			__( 'Archive Page Labels', 'servantly-sermon-importer' ),
			array( $this, 'render_archive_labels_section_intro' ),
			self::OPTION_NAME
		);

		add_settings_field(
			'sermon_details_label',
			__( 'Item Details Button Label', 'servantly-sermon-importer' ),
			array( $this, 'render_sermon_details_label_field' ),
			self::OPTION_NAME,
			'servantly_si_archive_labels'
		);

		add_settings_field(
			'most_recent_heading',
			__( 'Recent Items Heading', 'servantly-sermon-importer' ),
			array( $this, 'render_most_recent_heading_field' ),
			self::OPTION_NAME,
			'servantly_si_archive_labels'
		);

		add_settings_field(
			'library_heading',
			__( 'Library Section Heading', 'servantly-sermon-importer' ),
			array( $this, 'render_library_heading_field' ),
			self::OPTION_NAME,
			'servantly_si_archive_labels'
		);

		add_settings_field(
			'sort_name_label',
			__( 'Sort by Name Option', 'servantly-sermon-importer' ),
			array( $this, 'render_sort_name_label_field' ),
			self::OPTION_NAME,
			'servantly_si_archive_labels'
		);

		add_settings_field(
			'no_results_label',
			__( 'No Results Message', 'servantly-sermon-importer' ),
			array( $this, 'render_no_results_label_field' ),
			self::OPTION_NAME,
			'servantly_si_archive_labels'
		);

		add_settings_field(
			'load_error_label',
			__( 'Load Error Message', 'servantly-sermon-importer' ),
			array( $this, 'render_load_error_label_field' ),
			self::OPTION_NAME,
			'servantly_si_archive_labels'
		);

		// ── Download Buttons section ─────────────────────────────────────────
		add_settings_section(
			'servantly_si_resources',
			__( 'Download Buttons', 'servantly-sermon-importer' ),
			array( $this, 'render_resources_section_intro' ),
			self::OPTION_NAME
		);

		add_settings_field(
			'resource_mp3_label',
			__( 'MP3 Button Label', 'servantly-sermon-importer' ),
			array( $this, 'render_resource_mp3_label_field' ),
			self::OPTION_NAME,
			'servantly_si_resources'
		);

		add_settings_field(
			'resource_notes_label',
			__( 'Sermon Notes Button Label', 'servantly-sermon-importer' ),
			array( $this, 'render_resource_notes_label_field' ),
			self::OPTION_NAME,
			'servantly_si_resources'
		);

		add_settings_field(
			'resource_transcript_label',
			__( 'Transcript Button Label', 'servantly-sermon-importer' ),
			array( $this, 'render_resource_transcript_label_field' ),
			self::OPTION_NAME,
			'servantly_si_resources'
		);

		add_settings_field(
			'load_more_label',
			__( 'Load More Button Label', 'servantly-sermon-importer' ),
			array( $this, 'render_load_more_label_field' ),
			self::OPTION_NAME,
			'servantly_si_resources'
		);

		add_settings_field(
			'all_sermons_label',
			__( 'All Sermons Button Label', 'servantly-sermon-importer' ),
			array( $this, 'render_all_sermons_label_field' ),
			self::OPTION_NAME,
			'servantly_si_resources'
		);

		add_settings_field(
			'resource_btn_style',
			__( 'Button Style', 'servantly-sermon-importer' ),
			array( $this, 'render_resource_btn_style_field' ),
			self::OPTION_NAME,
			'servantly_si_resources'
		);
	}

	/**
	 * Add top-level admin menu page. Called on `admin_menu`.
	 */
	public function add_menu_page(): void {
		add_menu_page(
			__( 'Servantly™ Sermon Importer', 'servantly-sermon-importer' ),
			__( 'Sermon Importer', 'servantly-sermon-importer' ),
			self::CAPABILITY,
			'servantly-sermon-importer',
			array( $this, 'render_page' ),
			'dashicons-video-alt3',
			30
		);
	}

	/**
	 * Sanitize and validate saved options.
	 *
	 * @param mixed $input Raw input from the settings form.
	 * @return array<string, mixed>
	 */
	public function sanitize_options( $input ): array {
		$existing = get_option( self::OPTION_NAME, array() );

		$safe = array(
			'api_key'                           => $existing['api_key'] ?? '',
			'channel_id'                        => $existing['channel_id'] ?? '',
			'single_bg_color'                   => $existing['single_bg_color'] ?? '#e9e8e7',
			'scripture_link_enabled'            => $existing['scripture_link_enabled'] ?? '0',
			'scripture_link_translation'        => $existing['scripture_link_translation'] ?? '100',
			'hero_label'                        => $existing['hero_label'] ?? '',
			'auto_import_enabled'               => $existing['auto_import_enabled'] ?? '0',
			'auto_import_days'                  => $existing['auto_import_days'] ?? array(),
			'auto_import_times'                 => $existing['auto_import_times'] ?? array(),
			'auto_import_day_hours'             => isset( $existing['auto_import_day_hours'] ) && is_array( $existing['auto_import_day_hours'] )
				? $existing['auto_import_day_hours']
				: array(),
			'service_times'                     => $existing['service_times'] ?? array(),
			'live_check_before_minutes'         => (int) ( $existing['live_check_before_minutes'] ?? 15 ),
			'live_check_service_length_minutes' => (int) ( $existing['live_check_service_length_minutes'] ?? 90 ),
			'live_check_after_minutes'          => (int) ( $existing['live_check_after_minutes'] ?? 30 ),
			'strip_pastor_prefix_on_import'     => $existing['strip_pastor_prefix_on_import'] ?? '0',
			'hide_vertical_videos'              => $existing['hide_vertical_videos'] ?? '0',
			'hide_vertical_scope'               => $existing['hide_vertical_scope'] ?? 'short',
			'hide_vertical_no_push'             => $existing['hide_vertical_no_push'] ?? '0',
			'import_excerpt_source'             => $existing['import_excerpt_source'] ?? 'structured',
			'speaker_priority_senior'           => $existing['speaker_priority_senior'] ?? '',
			'speaker_priority_associates'       => isset( $existing['speaker_priority_associates'] ) && is_array( $existing['speaker_priority_associates'] )
				? $existing['speaker_priority_associates']
				: array(),
			'frontend_palette'                  => $existing['frontend_palette'] ?? SERVANTLY_SI_Palettes::DEFAULT_PRESET,
			'palette_custom'                    => isset( $existing['palette_custom'] ) && is_array( $existing['palette_custom'] )
				? $existing['palette_custom']
				: array(),
			'comments_policy'                   => $existing['comments_policy'] ?? SERVANTLY_SI_Comments_Policy::POLICY_NONE,
			'title_map_enabled'                 => $existing['title_map_enabled'] ?? '0',
			'title_map_delimiter'               => $existing['title_map_delimiter'] ?? 'pipe',
			'title_map_custom_delimiter'        => $existing['title_map_custom_delimiter'] ?? '',
			'title_map_segment_count'           => isset( $existing['title_map_segment_count'] ) ? absint( $existing['title_map_segment_count'] ) : 4,
			'title_map_slots'                   => isset( $existing['title_map_slots'] ) && is_array( $existing['title_map_slots'] )
				? $existing['title_map_slots']
				: array( 'sermon_title', 'scripture', 'speaker', 'ignore' ),
			'watch_page_url'                    => $existing['watch_page_url'] ?? '',
			'watch_live_chat_enabled'           => $existing['watch_live_chat_enabled'] ?? '1',
			'resource_mp3_label'                => $existing['resource_mp3_label'] ?? '',
			'resource_notes_label'              => $existing['resource_notes_label'] ?? '',
			'resource_transcript_label'         => $existing['resource_transcript_label'] ?? '',
			'resource_mp3_default'              => $existing['resource_mp3_default'] ?? '0',
			'resource_notes_print'              => $existing['resource_notes_print'] ?? '0',
			'resource_transcript_print'         => $existing['resource_transcript_print'] ?? '0',
			'resource_notes_print_lines'        => $existing['resource_notes_print_lines'] ?? '0',
			'resource_transcript_print_lines'   => $existing['resource_transcript_print_lines'] ?? '0',
			'resource_btn_style'                => $existing['resource_btn_style'] ?? 'navy',
			'resource_btn_custom_bg'            => $existing['resource_btn_custom_bg'] ?? '#1a2744',
			'resource_btn_custom_text'          => $existing['resource_btn_custom_text'] ?? '#ffffff',
			'single_sermon_layout'              => $existing['single_sermon_layout'] ?? 'classic',
			'single_custom_fonts'               => $existing['single_custom_fonts'] ?? '0',
			'single_font_heading'               => $existing['single_font_heading'] ?? '',
			'single_font_body'                  => $existing['single_font_body'] ?? '',
			'single_nav_style'                  => $existing['single_nav_style'] ?? 'none',
			'single_nav_back_label'             => $existing['single_nav_back_label'] ?? '',
			'single_nav_home_label'             => $existing['single_nav_home_label'] ?? '',
			'single_nav_show_home'              => $existing['single_nav_show_home'] ?? '1',
			'single_nav_archive_page'           => absint( $existing['single_nav_archive_page'] ?? 0 ),
			'hero_shortcode_layout'             => $existing['hero_shortcode_layout'] ?? 'classic',
			'archive_layout'                    => $existing['archive_layout'] ?? 'grid',
			'description_style'                 => $existing['description_style'] ?? 'article',
		);

		if ( ! is_array( $input ) ) {
			return $safe;
		}

		if ( isset( $input['comments_policy'] ) ) {
			$p = sanitize_key( (string) $input['comments_policy'] );
			if ( in_array( $p, array( SERVANTLY_SI_Comments_Policy::POLICY_NONE, SERVANTLY_SI_Comments_Policy::POLICY_SERMONS_ONLY, SERVANTLY_SI_Comments_Policy::POLICY_SITEWIDE ), true ) ) {
				$safe['comments_policy'] = $p;
			}
		}

		if ( isset( $input['api_key'] ) ) {
			$safe['api_key'] = sanitize_text_field( $input['api_key'] );
		}

		if ( isset( $input['channel_id'] ) ) {
			$safe['channel_id'] = sanitize_text_field( $input['channel_id'] );
		}

		if ( isset( $input['single_bg_color'] ) ) {
			$color = sanitize_hex_color( $input['single_bg_color'] );
			if ( $color ) {
				$safe['single_bg_color'] = $color;
			}
		}

		if ( isset( $input['hero_label'] ) ) {
			$safe['hero_label'] = sanitize_text_field( $input['hero_label'] );
		}

		if ( array_key_exists( 'watch_page_url', $input ) ) {
			$raw = trim( (string) $input['watch_page_url'] );
			if ( '' === $raw ) {
				$safe['watch_page_url'] = '';
			} else {
				$u                      = esc_url_raw( $raw );
				$safe['watch_page_url'] = ( $u && preg_match( '#^https?://#i', $u ) ) ? $u : '';
			}
		}

		if ( isset( $input['watch_live_chat_enabled'] ) ) {
			$safe['watch_live_chat_enabled'] = '1' === sanitize_text_field( (string) $input['watch_live_chat_enabled'] ) ? '1' : '0';
		}

		if ( array_key_exists( 'scripture_link_enabled', $input ) ) {
			$safe['scripture_link_enabled'] = '1' === sanitize_text_field( $input['scripture_link_enabled'] ) ? '1' : '0';
		}

		if ( isset( $input['strip_pastor_prefix_on_import'] ) ) {
			$safe['strip_pastor_prefix_on_import'] = '1' === sanitize_text_field( $input['strip_pastor_prefix_on_import'] ) ? '1' : '0';
		}

		if ( isset( $input['hide_vertical_videos'] ) ) {
			$safe['hide_vertical_videos'] = '1' === sanitize_text_field( (string) $input['hide_vertical_videos'] ) ? '1' : '0';
		}

		if ( isset( $input['hide_vertical_scope'] ) ) {
			$scope = sanitize_key( (string) $input['hide_vertical_scope'] );
			if ( in_array( $scope, array( 'short', 'all' ), true ) ) {
				$safe['hide_vertical_scope'] = $scope;
			}
		}

		if ( isset( $input['hide_vertical_no_push'] ) ) {
			$safe['hide_vertical_no_push'] = '1' === sanitize_text_field( (string) $input['hide_vertical_no_push'] ) ? '1' : '0';
		}

		if ( isset( $input['import_excerpt_source'] ) ) {
			$v = sanitize_key( (string) $input['import_excerpt_source'] );
			if ( in_array( $v, array( 'structured', 'youtube_description' ), true ) ) {
				$safe['import_excerpt_source'] = $v;
			}
		}

		if ( isset( $input['speaker_priority_senior'] ) ) {
			$safe['speaker_priority_senior'] = sanitize_text_field( $input['speaker_priority_senior'] );
		}

		if ( isset( $input['speaker_priority_associates'] ) ) {
			$raw   = is_string( $input['speaker_priority_associates'] ) ? $input['speaker_priority_associates'] : '';
			$lines = preg_split( '/\r\n|\r|\n/', $raw );
			$assoc = array();
			if ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					$line = sanitize_text_field( trim( $line ) );
					if ( '' !== $line && ! in_array( $line, $assoc, true ) ) {
						$assoc[] = $line;
					}
				}
			}
			$safe['speaker_priority_associates'] = $assoc;
		}

		if ( isset( $input['frontend_palette'] ) ) {
			$slug = sanitize_key( (string) $input['frontend_palette'] );
			if ( in_array( $slug, SERVANTLY_SI_Palettes::get_allowed_preset_slugs(), true ) ) {
				$safe['frontend_palette'] = $slug;
			}
		}

		// Design tab: save palette_custom and layout options when the design tab form is submitted.
		// palette_custom overrides are now applied on top of any named preset (not just 'custom'),
		// so we save them whenever the Design tab form is submitted.
		if ( ! empty( $input['_design_tab_save'] ) ) {
			$custom_in = isset( $input['palette_custom'] ) && is_array( $input['palette_custom'] ) ? $input['palette_custom'] : array();
			$merged    = isset( $safe['palette_custom'] ) && is_array( $safe['palette_custom'] ) ? $safe['palette_custom'] : array();
			foreach ( SERVANTLY_SI_Palettes::get_token_keys() as $key ) {
				if ( isset( $custom_in[ $key ] ) && is_string( $custom_in[ $key ] ) ) {
					// Empty string means "no override — use the preset value".
					if ( '' === trim( $custom_in[ $key ] ) ) {
						unset( $merged[ $key ] );
					} else {
						$c = sanitize_hex_color( $custom_in[ $key ] );
						if ( $c ) {
							$merged[ $key ] = $c;
						}
					}
				}
			}
			$safe['palette_custom'] = $merged;

			// Layout settings.
			if ( isset( $input['single_sermon_layout'] ) ) {
				$l = sanitize_key( (string) $input['single_sermon_layout'] );
				if ( in_array( $l, SERVANTLY_SI_Template::SINGLE_LAYOUTS, true ) ) {
					$safe['single_sermon_layout'] = $l;
				}
			}
			// An unchecked checkbox is not submitted, so absence on a Design tab save means "off".
			$safe['single_custom_fonts'] = isset( $input['single_custom_fonts'] ) && '1' === (string) $input['single_custom_fonts'] ? '1' : '0';
			foreach ( array( 'single_font_heading', 'single_font_body' ) as $font_key ) {
				if ( isset( $input[ $font_key ] ) ) {
					$safe[ $font_key ] = SERVANTLY_SI_Template::sanitize_font_stack( $input[ $font_key ] );
				}
			}
			if ( isset( $input['single_nav_style'] ) ) {
				$nav                      = sanitize_key( (string) $input['single_nav_style'] );
				$safe['single_nav_style'] = in_array( $nav, SERVANTLY_SI_Template::NAV_STYLES, true ) ? $nav : 'none';
			}
			foreach ( array( 'single_nav_back_label', 'single_nav_home_label' ) as $label_key ) {
				if ( isset( $input[ $label_key ] ) ) {
					$safe[ $label_key ] = trim( sanitize_text_field( (string) $input[ $label_key ] ) );
				}
			}
			$safe['single_nav_show_home'] = isset( $input['single_nav_show_home'] ) && '1' === (string) $input['single_nav_show_home'] ? '1' : '0';
			if ( isset( $input['single_nav_archive_page'] ) ) {
				$page_id                         = absint( $input['single_nav_archive_page'] );
				$safe['single_nav_archive_page'] = $page_id && 'page' === get_post_type( $page_id ) ? $page_id : 0;
			}
			if ( isset( $input['hero_shortcode_layout'] ) ) {
				$l = sanitize_key( (string) $input['hero_shortcode_layout'] );
				if ( in_array( $l, array( 'classic', 'split', 'cinematic', 'minimal' ), true ) ) {
					$safe['hero_shortcode_layout'] = $l;
				}
			}
			if ( isset( $input['archive_layout'] ) ) {
				$l = sanitize_key( (string) $input['archive_layout'] );
				if ( in_array( $l, array( 'grid', 'magazine', 'list' ), true ) ) {
					$safe['archive_layout'] = $l;
				}
			}

			if ( isset( $input['description_style'] ) ) {
				$l = sanitize_key( (string) $input['description_style'] );
				if ( in_array( $l, array( 'classic', 'article', 'summary', 'minimal', 'cards' ), true ) ) {
					$safe['description_style'] = $l;
				}
			}
		}

		// Legacy: also save palette_custom when preset is explicitly set to 'custom' (backward compat).
		if ( isset( $input['frontend_palette'] ) && 'custom' === sanitize_key( (string) $input['frontend_palette'] )
			&& empty( $input['_design_tab_save'] ) ) {
			$defaults  = SERVANTLY_SI_Palettes::resolve_tokens(
				array( SERVANTLY_SI_Palettes::OPTION_PRESET => SERVANTLY_SI_Palettes::DEFAULT_PRESET )
			);
			$custom_in = isset( $input['palette_custom'] ) && is_array( $input['palette_custom'] ) ? $input['palette_custom'] : array();
			$merged    = array();
			foreach ( SERVANTLY_SI_Palettes::get_token_keys() as $key ) {
				if ( isset( $custom_in[ $key ] ) && is_string( $custom_in[ $key ] ) ) {
					$c              = sanitize_hex_color( $custom_in[ $key ] );
					$merged[ $key ] = $c ? $c : ( $defaults[ $key ] ?? '' );
				} else {
					$prev           = $existing['palette_custom'][ $key ] ?? '';
					$c              = is_string( $prev ) ? sanitize_hex_color( $prev ) : '';
					$merged[ $key ] = $c ? $c : ( $defaults[ $key ] ?? '' );
				}
			}
			$safe['palette_custom'] = $merged;
		}

		$allowed_translations = array( '100', '3345', '114', '111', '59', '116', '1713', '1' );
		if ( isset( $input['scripture_link_translation'] ) && in_array( sanitize_text_field( $input['scripture_link_translation'] ), $allowed_translations, true ) ) {
			$safe['scripture_link_translation'] = sanitize_text_field( $input['scripture_link_translation'] );
		}

		// Schedule settings — only present when the Schedule tab form is submitted.
		if ( array_key_exists( 'auto_import_enabled', $input ) ) {
			$safe['auto_import_enabled'] = '1' === sanitize_text_field( $input['auto_import_enabled'] ) ? '1' : '0';
		}

		// Per-day schedule (Schedule tab only). Avoid overwriting when other tabs save settings.
		if ( ! empty( $input['_schedule_tab_save'] ) ) {
			$dh    = array();
			$sched = isset( $input['auto_import_schedule'] ) && is_array( $input['auto_import_schedule'] )
				? $input['auto_import_schedule']
				: array();

			for ( $d = 0; $d <= 6; $d++ ) {
				$row = isset( $sched[ $d ] ) && is_array( $sched[ $d ] ) ? $sched[ $d ] : array();
				if ( empty( $row['enabled'] ) ) {
					continue;
				}
				$hours_row = array();
				if ( isset( $row['h1'] ) && '' !== $row['h1'] && null !== $row['h1'] ) {
					$h1 = absint( $row['h1'] );
					if ( $h1 >= 0 && $h1 <= 23 ) {
						$hours_row[] = $h1;
					}
				}
				if ( isset( $row['h2'] ) && '' !== $row['h2'] && null !== $row['h2'] ) {
					$h2 = absint( $row['h2'] );
					if ( $h2 >= 0 && $h2 <= 23 && ! in_array( $h2, $hours_row, true ) ) {
						$hours_row[] = $h2;
					}
				}
				if ( ! empty( $hours_row ) ) {
					$dh[ $d ] = $hours_row;
				}
			}

			$safe['auto_import_day_hours'] = class_exists( 'SERVANTLY_SI_Scheduler' )
				? SERVANTLY_SI_Scheduler::normalize_auto_import_day_hours( $dh )
				: $dh;
			// Legacy cartesian keys are unused when day_hours is set; clear to avoid confusion.
			$safe['auto_import_days']  = array();
			$safe['auto_import_times'] = array();
		}

		// Title delimiter map — Bulk & titles tab only.
		if ( ! empty( $input['_bulk_title_map_save'] ) ) {
			$safe['title_map_enabled'] = ! empty( $input['title_map_enabled'] ) && '1' === sanitize_text_field( (string) $input['title_map_enabled'] ) ? '1' : '0';

			$d = isset( $input['title_map_delimiter'] ) ? sanitize_key( (string) $input['title_map_delimiter'] ) : 'pipe';
			if ( in_array( $d, array( 'pipe', 'comma', 'semicolon', 'tab', 'custom' ), true ) ) {
				$safe['title_map_delimiter'] = $d;
			}

			$cust = isset( $input['title_map_custom_delimiter'] ) ? sanitize_text_field( (string) $input['title_map_custom_delimiter'] ) : '';
			if ( strlen( $cust ) > 20 ) {
				$cust = substr( $cust, 0, 20 );
			}
			$safe['title_map_custom_delimiter'] = $cust;

			$n                               = isset( $input['title_map_segment_count'] ) ? absint( $input['title_map_segment_count'] ) : 4;
			$safe['title_map_segment_count'] = min( 8, max( 2, $n ) );

			$allowed_slots = array( 'ignore', 'sermon_title', 'scripture', 'speaker', 'series', 'book' );
			$slots_in      = isset( $input['title_map_slots'] ) && is_array( $input['title_map_slots'] ) ? $input['title_map_slots'] : array();
			$slots         = array();
			for ( $i = 0; $i < $safe['title_map_segment_count']; $i++ ) {
				$s       = isset( $slots_in[ $i ] ) ? sanitize_key( (string) $slots_in[ $i ] ) : 'ignore';
				$slots[] = in_array( $s, $allowed_slots, true ) ? $s : 'ignore';
			}
			$safe['title_map_slots'] = $slots;
		}

		// Service times — submitted when the Service Times tab form is saved.
		if ( isset( $input['_service_times_submit'] ) && isset( $input['service_times'] ) && is_array( $input['service_times'] ) ) {
			$clean_times = array();
			foreach ( $input['service_times'] as $st ) {
				if ( ! is_array( $st ) ) {
					continue;
				}
				$day   = isset( $st['day'] ) ? absint( $st['day'] ) : 0;
				$time  = isset( $st['time'] ) ? sanitize_text_field( $st['time'] ) : '09:00';
				$label = isset( $st['label'] ) ? sanitize_text_field( $st['label'] ) : '';
				if ( $day > 6 ) {
					$day = 0;
				}
				if ( ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
					$time = '09:00';
				}
				$clean_times[] = array(
					'day'   => $day,
					'time'  => $time,
					'label' => $label,
				);
			}
			$safe['service_times'] = $clean_times;

			// Live detection window (same form as service times).
			if ( isset( $input['live_check_before_minutes'] ) ) {
				$safe['live_check_before_minutes'] = min( 720, max( 0, absint( $input['live_check_before_minutes'] ) ) );
			}
			if ( isset( $input['live_check_service_length_minutes'] ) ) {
				$safe['live_check_service_length_minutes'] = min( 720, max( 1, absint( $input['live_check_service_length_minutes'] ) ) );
			}
			if ( isset( $input['live_check_after_minutes'] ) ) {
				$safe['live_check_after_minutes'] = min( 720, max( 0, absint( $input['live_check_after_minutes'] ) ) );
			}
		}

		// All configurable label strings.
		foreach ( array( 'resource_mp3_label', 'resource_notes_label', 'resource_transcript_label', 'load_more_label', 'all_sermons_label', 'sermon_details_label', 'most_recent_heading', 'library_heading', 'sort_name_label', 'no_results_label', 'load_error_label' ) as $label_key ) {
			if ( isset( $input[ $label_key ] ) ) {
				$safe[ $label_key ] = sanitize_text_field( $input[ $label_key ] );
			}
		}

		foreach ( array( 'resource_mp3_default', 'resource_notes_print', 'resource_transcript_print', 'resource_notes_print_lines', 'resource_transcript_print_lines' ) as $toggle_key ) {
			if ( isset( $input[ $toggle_key ] ) ) {
				$safe[ $toggle_key ] = '1' === sanitize_text_field( (string) $input[ $toggle_key ] ) ? '1' : '0';
			}
		}

		if ( isset( $input['resource_btn_style'] ) ) {
			$style = sanitize_key( (string) $input['resource_btn_style'] );
			if ( in_array( $style, array( 'navy', 'gold', 'secondary', 'custom' ), true ) ) {
				$safe['resource_btn_style'] = $style;
			}
		}

		if ( isset( $input['resource_btn_custom_bg'] ) ) {
			$c = sanitize_hex_color( $input['resource_btn_custom_bg'] );
			if ( $c ) {
				$safe['resource_btn_custom_bg'] = $c;
			}
		}

		if ( isset( $input['resource_btn_custom_text'] ) ) {
			$c = sanitize_hex_color( $input['resource_btn_custom_text'] );
			if ( $c ) {
				$safe['resource_btn_custom_text'] = $c;
			}
		}

		// Re-sync the cron schedule after options are saved.
		if ( class_exists( 'SERVANTLY_SI_Scheduler' ) ) {
			( new SERVANTLY_SI_Scheduler(
				new SERVANTLY_SI_YouTube_API( $safe['api_key'], $safe['channel_id'] ),
				new SERVANTLY_SI_Title_Parser()
			) )->sync_schedule();
		}

		return $safe;
	}

	/**
	 * Public wrapper so the bulk-merge tab view can scan for duplicate terms without direct DB access.
	 *
	 * @param string $taxonomy Taxonomy slug to scan.
	 * @return list<array{name: string, canonical_id: int, duplicate_ids: int[], counts: array<int,int>}>
	 */
	public function get_duplicate_terms( string $taxonomy ): array {
		return $this->find_duplicate_terms( $taxonomy );
	}

	/**
	 * Retrieve current plugin options with defaults applied.
	 *
	 * @return array<string, mixed>
	 */
	public function get_options(): array {
		return wp_parse_args(
			get_option( 'servantly_si_options', array() ),
			array(
				'api_key'                           => '',
				'channel_id'                        => '',
				'auto_import_enabled'               => '0',
				'auto_import_days'                  => array(),
				'auto_import_times'                 => array(),
				'auto_import_day_hours'             => array(),
				'service_times'                     => array(),
				'live_check_before_minutes'         => 15,
				'live_check_service_length_minutes' => 90,
				'live_check_after_minutes'          => 30,
				'strip_pastor_prefix_on_import'     => '0',
				'hide_vertical_videos'              => '0',
				'hide_vertical_scope'               => 'short',
				'hide_vertical_no_push'             => '0',
				'import_excerpt_source'             => 'structured',
				'speaker_priority_senior'           => '',
				'speaker_priority_associates'       => array(),
				'comments_policy'                   => SERVANTLY_SI_Comments_Policy::POLICY_NONE,
				'title_map_enabled'                 => '0',
				'title_map_delimiter'               => 'pipe',
				'title_map_custom_delimiter'        => '',
				'title_map_segment_count'           => 4,
				'title_map_slots'                   => array( 'sermon_title', 'scripture', 'speaker', 'ignore' ),
				'watch_page_url'                    => '',
				'resource_mp3_label'                => '',
				'resource_notes_label'              => '',
				'resource_transcript_label'         => '',
				'resource_mp3_default'              => '0',
				'resource_notes_print'              => '0',
				'resource_transcript_print'         => '0',
				'resource_notes_print_lines'        => '0',
				'resource_transcript_print_lines'   => '0',
				'resource_btn_style'                => 'navy',
				'resource_btn_custom_bg'            => '#1a2744',
				'resource_btn_custom_text'          => '#ffffff',
				'single_sermon_layout'              => 'classic',
				'single_custom_fonts'               => '0',
				'single_font_heading'               => '',
				'single_font_body'                  => '',
				'single_nav_style'                  => 'none',
				'single_nav_back_label'             => '',
				'single_nav_home_label'             => '',
				'single_nav_show_home'              => '1',
				'single_nav_archive_page'           => 0,
				'hero_shortcode_layout'             => 'classic',
				'archive_layout'                    => 'grid',
				'description_style'                 => 'article',
			)
		);
	}

	/**
	 * Load Shield upsell fonts and stylesheet only on the Shield settings tab.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_shield_tab_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_servantly-sermon-importer' !== $hook_suffix ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'shield' !== $tab || ! self::should_show_shield_upsell_tab() ) {
			return;
		}

		wp_enqueue_style(
			'servantly-si-shield-tab-fonts',
			'https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800;900&family=DM+Sans:ital,wght@0,300;0,400;0,600;0,700;0,800;1,300&display=swap',
			array(),
			SERVANTLY_SI_VERSION
		);
		wp_enqueue_style(
			'servantly-si-shield-tab',
			SERVANTLY_SI_URL . 'assets/css/admin-shield-tab.css',
			array( 'servantly-si-shield-tab-fonts' ),
			SERVANTLY_SI_VERSION
		);
	}

	/**
	 * Enqueue fonts and CSS for the Signal upsell tab, only when that tab is active.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_signal_tab_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_servantly-sermon-importer' !== $hook_suffix ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'signal' !== $tab || ! self::should_show_signal_upsell_tab() ) {
			return;
		}

		wp_enqueue_style(
			'servantly-si-signal-tab-fonts',
			'https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800;900&family=DM+Sans:ital,wght@0,300;0,400;0,600;0,700;0,800;1,300&display=swap',
			array(),
			SERVANTLY_SI_VERSION
		);
		wp_enqueue_style(
			'servantly-si-signal-tab',
			SERVANTLY_SI_URL . 'assets/css/admin-signal-tab.css',
			array( 'servantly-si-signal-tab-fonts' ),
			SERVANTLY_SI_VERSION
		);
	}

	/**
	 * Enqueue admin CSS and JS for all plugin admin page tabs.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_servantly-sermon-importer' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'servantly-si-admin-manage',
			SERVANTLY_SI_URL . 'assets/css/admin-manage.css',
			array(),
			SERVANTLY_SI_VERSION
		);

		$all_speakers = get_terms(
			array(
				'taxonomy'   => 'servantly_si_sermon_speaker',
				'hide_empty' => false,
			)
		);
		$all_series   = get_terms(
			array(
				'taxonomy'   => 'servantly_si_sermon_series',
				'hide_empty' => false,
			)
		);

		wp_enqueue_script(
			'servantly-si-admin-manage',
			SERVANTLY_SI_URL . 'assets/js/admin-manage.js',
			array(),
			SERVANTLY_SI_VERSION,
			true
		);
		wp_localize_script(
			'servantly-si-admin-manage',
			'servantlyManage',
			array(
				'nonce'    => $this->save_sermon_nonce(),
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'speakers' => ! is_wp_error( $all_speakers ) ? wp_list_pluck( $all_speakers, 'name' ) : array(),
				'series'   => ! is_wp_error( $all_series ) ? wp_list_pluck( $all_series, 'name' ) : array(),
				'strings'  => array(
					'saving'           => __( 'Saving…', 'servantly-sermon-importer' ),
					'saved'            => __( 'Saved ✓', 'servantly-sermon-importer' ),
					'save'             => __( 'Save', 'servantly-sermon-importer' ),
					'error'            => __( 'Error', 'servantly-sermon-importer' ),
					'locked'           => __( 'Locked', 'servantly-sermon-importer' ),
					'unlocked'         => __( 'Unlocked', 'servantly-sermon-importer' ),
					'lockedTitle'      => __( 'Locked — click to unlock', 'servantly-sermon-importer' ),
					'unlockedTitle'    => __( 'Unlocked — click to lock', 'servantly-sermon-importer' ),
					'unlockConfirm'    => __( 'Unlock this sermon? Future imports will be able to overwrite its title, speaker, and description.', 'servantly-sermon-importer' ),
					'chooseThumbnail'  => __( 'Choose Thumbnail', 'servantly-sermon-importer' ),
					'useThisImage'     => __( 'Use this image', 'servantly-sermon-importer' ),
					'thumbnailUpdated' => __( 'Thumbnail updated.', 'servantly-sermon-importer' ),
					'saveFailed'       => __( 'Save failed.', 'servantly-sermon-importer' ),
					'savingDesc'       => __( 'Saving…', 'servantly-sermon-importer' ),
					'saveDescription'  => __( 'Save Description', 'servantly-sermon-importer' ),
					'savedDesc'        => __( '✓ Saved', 'servantly-sermon-importer' ),
					'errorDesc'        => __( '✗ Error', 'servantly-sermon-importer' ),
					'saveResources'    => __( 'Save Resources', 'servantly-sermon-importer' ),
					'savingRes'        => __( 'Saving…', 'servantly-sermon-importer' ),
					'savedRes'         => __( '✓ Saved', 'servantly-sermon-importer' ),
					'errorRes'         => __( '✗ Error', 'servantly-sermon-importer' ),
					'chooseAudio'      => __( 'Choose Audio File', 'servantly-sermon-importer' ),
					'useThisAudio'     => __( 'Use this file', 'servantly-sermon-importer' ),
					'noFileSelected'   => __( '(no file selected)', 'servantly-sermon-importer' ),
				),
			)
		);

		// Media library needed for both thumbnail picker (existing) and MP3 picker (new).
		wp_enqueue_media();

		wp_enqueue_script(
			'servantly-si-admin-settings',
			SERVANTLY_SI_URL . 'assets/js/admin-settings.js',
			array(),
			SERVANTLY_SI_VERSION,
			true
		);
		wp_localize_script(
			'servantly-si-admin-settings',
			'servantlySettings',
			array(
				'clearCacheNonce' => wp_create_nonce( 'servantly_si_clear_live_cache' ),
				'days'            => array(
					'0' => __( 'Sunday', 'servantly-sermon-importer' ),
					'1' => __( 'Monday', 'servantly-sermon-importer' ),
					'2' => __( 'Tuesday', 'servantly-sermon-importer' ),
					'3' => __( 'Wednesday', 'servantly-sermon-importer' ),
					'4' => __( 'Thursday', 'servantly-sermon-importer' ),
					'5' => __( 'Friday', 'servantly-sermon-importer' ),
					'6' => __( 'Saturday', 'servantly-sermon-importer' ),
				),
				'strings'         => array(
					'clearing'      => __( 'Clearing\u2026', 'servantly-sermon-importer' ),
					'done'          => __( 'Done.', 'servantly-sermon-importer' ),
					'requestFailed' => __( 'Request failed.', 'servantly-sermon-importer' ),
				),
			)
		);

		wp_enqueue_script(
			'servantly-si-admin-bulk',
			SERVANTLY_SI_URL . 'assets/js/admin-bulk.js',
			array(),
			SERVANTLY_SI_VERSION,
			true
		);
		wp_localize_script(
			'servantly-si-admin-bulk',
			'servantlyBulk',
			array(
				'nonce'   => wp_create_nonce( 'servantly_si_preview_title_map' ),
				'strings' => array(
					'enterSampleTitle' => __( 'Enter a sample title first.', 'servantly-sermon-importer' ),
					'loading'          => __( 'Loading\u2026', 'servantly-sermon-importer' ),
					'previewFailed'    => __( 'Preview failed.', 'servantly-sermon-importer' ),
					'sourceCustom'     => __( 'Source: Custom delimiter map', 'servantly-sermon-importer' ),
					'sourceBuiltin'    => __( 'Source: Built-in parser (map not used or did not match)', 'servantly-sermon-importer' ),
					'requestFailed'    => __( 'Request failed.', 'servantly-sermon-importer' ),
				),
			)
		);
	}

	/**
	 * If the Shield upsell tab is hidden, redirect ?tab=shield away from a blank state.
	 */
	public function maybe_redirect_hidden_shield_tab(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'shield' === $tab && ! self::should_show_shield_upsell_tab() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=servantly-sermon-importer&tab=manage' ) );
			exit;
		}
	}

	/**
	 * If the Signal upsell tab is hidden, redirect ?tab=signal away from a blank state.
	 */
	public function maybe_redirect_hidden_signal_tab(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'signal' === $tab && ! self::should_show_signal_upsell_tab() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=servantly-sermon-importer&tab=manage' ) );
			exit;
		}
	}

	/**
	 * Render the main admin page (settings / import / manage tabs).
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'servantly-sermon-importer' ) );
		}

		if ( isset( $_POST['servantly_si_clear_api_log'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			check_admin_referer( 'servantly_si_clear_api_log' );
			SERVANTLY_SI_API_Error_Log::clear();
			wp_safe_redirect( admin_url( 'admin.php?page=servantly-sermon-importer&tab=api_log&cleared=1' ) );
			exit;
		}

		if ( isset( $_GET['servantly_si_bulk_done'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['servantly_si_bulk_done'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$note = get_transient( 'servantly_si_bulk_merge_result' );
			if ( is_array( $note ) ) {
				delete_transient( 'servantly_si_bulk_merge_result' );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one-off admin notice payload for tab view.
				$GLOBALS['servantly_si_bulk_merge_notice'] = $note;
			}
		}

		if ( isset( $_GET['servantly_si_dupes_done'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['servantly_si_dupes_done'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$dupes_result = get_transient( 'servantly_si_fix_dupes_result' );
			if ( is_array( $dupes_result ) ) {
				delete_transient( 'servantly_si_fix_dupes_result' );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- one-off admin notice payload for tab view.
				$GLOBALS['servantly_si_fix_dupes_notice'] = $dupes_result;
			}
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'manage'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		require_once SERVANTLY_SI_DIR . 'views/settings-page.php';
		servantly_si_render_settings_page( $active_tab, $this );
	}

	/**
	 * AJAX handler — save editable fields for a single sermon.
	 *
	 * Expects POST: nonce, post_id, title, speaker, book, series, scripture, youtube_url, thumbnail.
	 * On success, sets the `_sermon_locked` flag so re-imports skip overwriting these fields.
	 */

	/**
	 * AJAX handler — delete the live-stream status transient so the next
	 * request to the REST endpoint triggers a fresh YouTube API check.
	 *
	 * @return void
	 */
	public function ajax_clear_live_cache(): void {
		check_ajax_referer( 'servantly_si_clear_live_cache', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'servantly-sermon-importer' ) );
		}

		delete_transient( 'servantly_si_live_status' );
		wp_send_json_success( __( 'Cache cleared. The next page load will check YouTube live status fresh.', 'servantly-sermon-importer' ) );
	}

	/**
	 * Toggle the _sermon_locked flag on a sermon post.
	 */
	public function ajax_toggle_lock(): void {
		check_ajax_referer( 'servantly_si_toggle_lock', 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'servantly-sermon-importer' ) ), 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || 'post' !== get_post_type( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post.', 'servantly-sermon-importer' ) ) );
		}

		$currently_locked = (bool) get_post_meta( $post_id, '_sermon_locked', true );

		if ( $currently_locked ) {
			delete_post_meta( $post_id, '_sermon_locked' );
			wp_send_json_success( array( 'locked' => false ) );
		} else {
			update_post_meta( $post_id, '_sermon_locked', '1' );
			wp_send_json_success( array( 'locked' => true ) );
		}
	}

	/**
	 * Preview how a sample YouTube title would be parsed (custom map vs built-in).
	 */
	public function ajax_preview_title_map(): void {
		check_ajax_referer( 'servantly_si_preview_title_map', 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'servantly-sermon-importer' ) ), 403 );
		}

		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		if ( '' === $title ) {
			wp_send_json_error( array( 'message' => __( 'Enter a sample title.', 'servantly-sermon-importer' ) ) );
		}

		$opts    = $this->get_options();
		$mapped  = class_exists( 'SERVANTLY_SI_Title_Map' ) ? SERVANTLY_SI_Title_Map::try_parse( $title, $opts ) : null;
		$parser  = new SERVANTLY_SI_Title_Parser();
		$builtin = $parser->parse( $title );

		wp_send_json_success(
			array(
				'used_custom' => null !== $mapped,
				'custom'      => $mapped,
				'builtin'     => $builtin,
				'effective'   => null !== $mapped ? $mapped : $builtin,
			)
		);
	}

	/**
	 * AJAX handler: save individual sermon fields and meta from the Manage tab.
	 */
	public function ajax_save_sermon(): void {
		check_ajax_referer( self::SAVE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'servantly-sermon-importer' ) ), 403 );
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		if ( ! $post_id || 'post' !== get_post_type( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid post.', 'servantly-sermon-importer' ) ), 400 );
		}

		// Build the wp_update_post args — collect title and date together to
		// avoid calling wp_update_post twice (each call triggers hooks/cache flushes).
		$update_args = array( 'ID' => $post_id );

		if ( isset( $_POST['title'] ) ) {
			$update_args['post_title'] = sanitize_text_field( wp_unslash( $_POST['title'] ) );
		}

		if ( isset( $_POST['post_date'] ) ) {
			$raw_date = sanitize_text_field( wp_unslash( $_POST['post_date'] ) );
			// Expect YYYY-MM-DD from the date input; convert to MySQL datetime.
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_date ) ) {
				$update_args['post_date']     = $raw_date . ' 00:00:00';
				$update_args['post_date_gmt'] = get_gmt_from_date( $raw_date . ' 00:00:00' );
			}
		}

		if ( count( $update_args ) > 1 ) {
			wp_update_post( $update_args );
		}

		// Save excerpt directly to the posts table — bypasses hook chains that
		// can regenerate or discard the value when only wp_update_post is used.
		if ( isset( $_POST['excerpt'] ) ) {
			global $wpdb;
			$excerpt_value = sanitize_textarea_field( wp_unslash( $_POST['excerpt'] ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional direct write; clean_post_cache clears the cache immediately after.
			$wpdb->update(
				$wpdb->posts,
				array( 'post_excerpt' => $excerpt_value ),
				array( 'ID' => $post_id ),
				array( '%s' ),
				array( '%d' )
			);
			clean_post_cache( $post_id );
		}

		// Update taxonomy terms.
		$tax_map = array(
			'speaker' => 'servantly_si_sermon_speaker',
			'book'    => 'servantly_si_sermon_book',
			'series'  => 'servantly_si_sermon_series',
		);

		foreach ( $tax_map as $field => $taxonomy ) {
			if ( isset( $_POST[ $field ] ) ) {
				$term = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
				if ( '' === $term ) {
					wp_set_object_terms( $post_id, array(), $taxonomy );
				} else {
					wp_set_object_terms( $post_id, $term, $taxonomy );
				}
			}
		}

		// Update post meta.
		$meta_fields = array(
			'scripture'   => 'sermon_scripture',
			'youtube_url' => 'sermon_youtube_url',
			'thumbnail'   => 'sermon_thumbnail',
		);

		// Description is a textarea — sanitize as text area, not single-line.
		if ( isset( $_POST['description'] ) ) {
			$desc = wp_kses_post( wp_unslash( $_POST['description'] ) );
			if ( '' === $desc ) {
				delete_post_meta( $post_id, 'sermon_description' );
			} else {
				update_post_meta( $post_id, 'sermon_description', $desc );
			}
		}

		foreach ( $meta_fields as $field => $meta_key ) {
			if ( isset( $_POST[ $field ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
				if ( '' === $value ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, $value );
				}
			}
		}

		// Update WordPress post tags (post_tag taxonomy).
		if ( isset( $_POST['post_tags'] ) ) {
			$raw_tags   = sanitize_text_field( wp_unslash( $_POST['post_tags'] ) );
			$tags_array = array_filter( array_map( 'trim', explode( ',', $raw_tags ) ) );
			$clean_tags = array_map( 'sanitize_text_field', $tags_array );
			wp_set_post_tags( $post_id, $clean_tags, false );
		}

		// Exclude from library flag (checkbox sends '1'; absent/unchecked sends '0').
		if ( isset( $_POST['hidden'] ) ) {
			$hidden = '1' === sanitize_text_field( wp_unslash( $_POST['hidden'] ) ) ? '1' : '';
			if ( '' === $hidden ) {
				delete_post_meta( $post_id, '_sermon_hidden' );
			} else {
				update_post_meta( $post_id, '_sermon_hidden', '1' );
			}
		}

		// ── Download resource fields ─────────────────────────────────────────
		// MP3: '1' or '0' overrides the site default; 'default' (or no stored value) follows it.
		if ( array_key_exists( 'mp3_enabled', $_POST ) ) {
			$mp3_choice = sanitize_key( wp_unslash( $_POST['mp3_enabled'] ) );
			if ( '1' === $mp3_choice || '0' === $mp3_choice ) {
				update_post_meta( $post_id, 'sermon_mp3_enabled', $mp3_choice );
			} elseif ( 'default' === $mp3_choice ) {
				delete_post_meta( $post_id, 'sermon_mp3_enabled' );
			}
		}

		$resource_checkboxes = array(
			'notes_enabled'      => 'sermon_notes_enabled',
			'transcript_enabled' => 'sermon_transcript_enabled',
		);
		foreach ( $resource_checkboxes as $field => $meta_key ) {
			if ( array_key_exists( $field, $_POST ) ) {
				$val = '1' === sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) ? '1' : '';
				if ( '' === $val ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, '1' );
				}
			}
		}

		$resource_url_fields = array(
			'mp3_url'            => 'sermon_mp3_url',
			'notes_pdf_url'      => 'sermon_notes_pdf_url',
			'transcript_pdf_url' => 'sermon_transcript_pdf_url',
		);
		foreach ( $resource_url_fields as $field => $meta_key ) {
			if ( array_key_exists( $field, $_POST ) ) {
				$url = esc_url_raw( wp_unslash( $_POST[ $field ] ) );
				if ( '' === $url ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, $url );
				}
			}
		}

		$resource_type_fields = array(
			'notes_type'      => 'sermon_notes_type',
			'transcript_type' => 'sermon_transcript_type',
		);
		foreach ( $resource_type_fields as $field => $meta_key ) {
			if ( array_key_exists( $field, $_POST ) ) {
				$type = in_array( wp_unslash( $_POST[ $field ] ), array( 'pdf', 'html' ), true )
					? sanitize_key( wp_unslash( $_POST[ $field ] ) )
					: 'pdf';
				update_post_meta( $post_id, $meta_key, $type );
			}
		}

		$resource_html_fields = array(
			'notes_html'      => 'sermon_notes_html',
			'transcript_html' => 'sermon_transcript_html',
		);
		foreach ( $resource_html_fields as $field => $meta_key ) {
			if ( array_key_exists( $field, $_POST ) ) {
				$html = wp_kses_post( wp_unslash( $_POST[ $field ] ) );
				if ( '' === $html ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, $html );
				}
			}
		}

		// Lock this post so future imports do not overwrite manual edits.
		update_post_meta( $post_id, '_sermon_locked', '1' );

		// Purge page-level caches so changes are visible immediately.
		$this->purge_post_cache( $post_id );

		wp_send_json_success( array( 'message' => __( 'Sermon saved.', 'servantly-sermon-importer' ) ) );
	}

	/**
	 * Retrieve paginated sermon posts for the Manage tab.
	 *
	 * @param int $paged Page number (1-based).
	 * @return array{posts: WP_Post[], total: int, pages: int}
	 */
	public function get_manage_sermons( int $paged = 1 ): array {
		$sermons_cat = get_category_by_slug( 'sermons' );
		$cat_id      = $sermons_cat instanceof WP_Term ? (int) $sermons_cat->term_id : 0;

		$query = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'cat'            => $cat_id > 0 ? $cat_id : null,
				'posts_per_page' => self::SERMONS_PER_PG,
				'paged'          => $paged,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => false,
			)
		);

		return array(
			'posts' => $query->posts,
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Merge misspelled taxonomy terms on sermon posts (admin-post handler).
	 */
	public function handle_bulk_tax_merge(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to run this action.', 'servantly-sermon-importer' ) );
		}
		check_admin_referer( self::BULK_MERGE_ACTION );

		$taxonomy = isset( $_POST['servantly_si_bulk_taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['servantly_si_bulk_taxonomy'] ) ) : 'servantly_si_sermon_speaker';
		$allowed  = array( 'servantly_si_sermon_speaker', 'servantly_si_sermon_book', 'servantly_si_sermon_series' );
		if ( ! in_array( $taxonomy, $allowed, true ) ) {
			$taxonomy = 'servantly_si_sermon_speaker';
		}

		$raw_map = isset( $_POST['servantly_si_bulk_merge_map'] ) ? sanitize_textarea_field( wp_unslash( $_POST['servantly_si_bulk_merge_map'] ) ) : '';
		$raw_map = is_string( $raw_map ) ? $raw_map : '';
		$lock    = ! empty( $_POST['servantly_si_bulk_lock_after'] );

		$pairs  = $this->parse_bulk_merge_lines( $raw_map );
		$result = $this->run_bulk_taxonomy_merges( $taxonomy, $pairs, $lock );

		set_transient( 'servantly_si_bulk_merge_result', $result, 120 );
		wp_safe_redirect(
			admin_url( 'admin.php?page=servantly-sermon-importer&tab=bulk_merge&servantly_si_bulk_done=1' )
		);
		exit;
	}

	/**
	 * Parse "from => to" lines for bulk merge.
	 *
	 * @param string $raw Raw textarea.
	 * @return list<array{from: string, to: string, line: int}>
	 */
	private function parse_bulk_merge_lines( string $raw ): array {
		$raw   = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$lines = explode( "\n", $raw );
		$pairs = array();
		foreach ( $lines as $idx => $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( isset( $line[0] ) && '#' === $line[0] ) {
				continue;
			}
			if ( ! preg_match( '/^\s*(.+?)\s*(?:=>|\||\t)\s*(.+?)\s*$/u', $line, $m ) ) {
				continue;
			}
			$from = sanitize_text_field( $m[1] );
			$to   = sanitize_text_field( $m[2] );
			if ( '' === $from || '' === $to || $from === $to ) {
				continue;
			}
			$pairs[] = array(
				'from' => $from,
				'to'   => $to,
				'line' => $idx + 1,
			);
		}
		return $pairs;
	}

	/**
	 * Category term ID for the "sermons" slug, or 0 if missing.
	 */
	private function get_sermons_category_id(): int {
		$sermons_cat = get_category_by_slug( 'sermons' );
		return $sermons_cat instanceof WP_Term ? (int) $sermons_cat->term_id : 0;
	}

	// -------------------------------------------------------------------------
	// Duplicate-term detection & auto-merge (Tool 3 on Bulk & titles tab).
	// -------------------------------------------------------------------------

	/**
	 * Admin-post handler: find every taxonomy term that shares a name with another term in the
	 * same taxonomy and merge all duplicates into the canonical term (the one with the most posts).
	 */
	public function handle_fix_duplicate_terms(): void {
		check_admin_referer( self::FIX_DUPES_ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you do not have permission to do this.', 'servantly-sermon-importer' ) );
		}

		$taxonomies = array(
			'servantly_si_sermon_speaker',
			'servantly_si_sermon_book',
			'servantly_si_sermon_series',
		);

		$total_merged = 0;
		$details      = array();

		foreach ( $taxonomies as $taxonomy ) {
			$dupes = $this->find_duplicate_terms( $taxonomy );
			foreach ( $dupes as $group ) {
				foreach ( $group['duplicate_ids'] as $dup_id ) {
					$moved         = $this->merge_term_into( $dup_id, $group['canonical_id'], $taxonomy );
					$total_merged += $moved;
					$details[]     = sprintf(
						/* translators: 1: term name, 2: duplicate term_id, 3: canonical term_id, 4: posts moved */
						__( '"%1$s" (id %2$d → %3$d): %4$d post(s) reassigned', 'servantly-sermon-importer' ),
						$group['name'],
						$dup_id,
						$group['canonical_id'],
						$moved
					);
				}
			}
		}

		$result = array(
			'total_merged' => $total_merged,
			'details'      => $details,
		);
		set_transient( 'servantly_si_fix_dupes_result', $result, 120 );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'                    => 'servantly-sermon-importer',
					'tab'                     => 'bulk_merge',
					'servantly_si_dupes_done' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Find all terms in a taxonomy that share a name with at least one other term.
	 *
	 * Returns an array of groups, each with:
	 *   - name         string  The shared display name.
	 *   - canonical_id int     term_id with the highest post count (keep this one).
	 *   - duplicate_ids int[]  All other term_ids that should be merged into canonical.
	 *   - counts       array   Map of term_id => count for display.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return list<array{name: string, canonical_id: int, duplicate_ids: int[], counts: array<int,int>}>
	 */
	private function find_duplicate_terms( string $taxonomy ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.name,
				        GROUP_CONCAT( t.term_id    ORDER BY tt.count DESC SEPARATOR ',' ) AS term_ids,
				        GROUP_CONCAT( tt.count     ORDER BY tt.count DESC SEPARATOR ',' ) AS counts
				 FROM   {$wpdb->terms}        t
				 JOIN   {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
				 WHERE  tt.taxonomy = %s
				 GROUP  BY t.name
				 HAVING COUNT(*) > 1",
				$taxonomy
			)
		);

		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array();
		}

		$dupes = array();
		foreach ( $rows as $row ) {
			$ids     = array_map( 'intval', explode( ',', $row->term_ids ) );
			$cnts    = array_map( 'intval', explode( ',', $row->counts ) );
			$dupes[] = array(
				'name'          => $row->name,
				'canonical_id'  => $ids[0],
				'duplicate_ids' => array_slice( $ids, 1 ),
				'counts'        => array_combine( $ids, $cnts ),
			);
		}

		return $dupes;
	}

	/**
	 * Move all posts from a duplicate term into the canonical term, then delete the duplicate.
	 *
	 * @param int    $from_id  term_id of the duplicate to remove.
	 * @param int    $into_id  term_id of the canonical term to keep.
	 * @param string $taxonomy Taxonomy slug.
	 * @return int             Number of posts whose term assignment was updated.
	 */
	private function merge_term_into( int $from_id, int $into_id, string $taxonomy ): int {
		$post_ids = get_objects_in_term( $from_id, $taxonomy );
		if ( is_wp_error( $post_ids ) || empty( $post_ids ) ) {
			wp_delete_term( $from_id, $taxonomy );
			return 0;
		}

		$moved = 0;
		foreach ( $post_ids as $post_id ) {
			wp_remove_object_terms( (int) $post_id, $from_id, $taxonomy );
			wp_set_object_terms( (int) $post_id, $into_id, $taxonomy, true );
			++$moved;
		}

		wp_delete_term( $from_id, $taxonomy );

		return $moved;
	}

	/**
	 * Find or create a taxonomy term by display name.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @param string $name     Term name.
	 * @return int|WP_Error
	 */
	private function get_or_create_term_id_by_name( string $taxonomy, string $name ) {
		$name = sanitize_text_field( $name );
		if ( '' === $name ) {
			return new WP_Error( 'servantly_si_empty_term', __( 'Empty term name.', 'servantly-sermon-importer' ) );
		}
		$found = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'name'       => $name,
				'hide_empty' => false,
				'number'     => 1,
			)
		);
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( ! empty( $found ) ) {
			return (int) $found[0]->term_id;
		}
		$slug = sanitize_title( $name );
		$ins  = wp_insert_term(
			$name,
			$taxonomy,
			array( 'slug' => $slug )
		);
		if ( is_wp_error( $ins ) ) {
			$existing_slug = get_term_by( 'slug', $slug, $taxonomy );
			if ( $existing_slug && ! is_wp_error( $existing_slug ) ) {
				return (int) $existing_slug->term_id;
			}
			return $ins;
		}
		return (int) $ins['term_id'];
	}

	/**
	 * Run merge rows for one taxonomy.
	 *
	 * @param string $taxonomy   sermon_speaker, sermon_book, or sermon_series.
	 * @param array  $pairs      Rows with keys from, to, line.
	 * @param bool   $lock_after Set _sermon_locked on touched posts.
	 * @return array<string, mixed> Summary for the admin notice.
	 */
	private function run_bulk_taxonomy_merges( string $taxonomy, array $pairs, bool $lock_after ): array {
		$out = array(
			'taxonomy'      => $taxonomy,
			'pairs_applied' => 0,
			'posts_updated' => 0,
			'warnings'      => array(),
			'removed_terms' => array(),
		);
		if ( empty( $pairs ) ) {
			$out['warnings'][] = __( 'No valid merge lines were found. Use: Wrong name => Correct name (one per line).', 'servantly-sermon-importer' );
			return $out;
		}

		$cat_id = $this->get_sermons_category_id();

		foreach ( $pairs as $pair ) {
			$from = $pair['from'];
			$to   = $pair['to'];
			$line = (int) $pair['line'];

			$from_terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'name'       => $from,
					'hide_empty' => false,
					'number'     => 2,
				)
			);
			if ( is_wp_error( $from_terms ) ) {
				$out['warnings'][] = sprintf(
					/* translators: 1: line number, 2: error message */
					__( 'Line %1$d: could not look up “%2$s”.', 'servantly-sermon-importer' ),
					$line,
					$from_terms->get_error_message()
				);
				continue;
			}
			if ( empty( $from_terms ) ) {
				$out['warnings'][] = sprintf(
					/* translators: 1: line number, 2: term name */
					__( 'Line %1$d: no term named “%2$s” — skipped.', 'servantly-sermon-importer' ),
					$line,
					$from
				);
				continue;
			}
			if ( count( $from_terms ) > 1 ) {
				$out['warnings'][] = sprintf(
					/* translators: 1: line number, 2: term name */
					__( 'Line %1$d: multiple terms named “%2$s” — using the first match only.', 'servantly-sermon-importer' ),
					$line,
					$from
				);
			}
			$old_term = $from_terms[0];
			$old_id   = (int) $old_term->term_id;

			$new_id = $this->get_or_create_term_id_by_name( $taxonomy, $to );
			if ( is_wp_error( $new_id ) ) {
				$out['warnings'][] = sprintf(
					/* translators: 1: line number, 2: intended target name, 3: error message */
					__( 'Line %1$d: could not create or find target “%2$s”: %3$s', 'servantly-sermon-importer' ),
					$line,
					$to,
					$new_id->get_error_message()
				);
				continue;
			}
			if ( $old_id === $new_id ) {
				$out['warnings'][] = sprintf(
					/* translators: 1: line number, 2: term name */
					__( 'Line %1$d: “%2$s” already matches the target — skipped.', 'servantly-sermon-importer' ),
					$line,
					$from
				);
				continue;
			}

			$query_args = array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- intentional admin bulk merge.
				'tax_query'              => array(
					array(
						'taxonomy'         => $taxonomy,
						'field'            => 'term_id',
						'terms'            => array( $old_id ),
						'include_children' => true,
					),
				),
			);
			if ( $cat_id > 0 ) {
				$query_args['cat'] = $cat_id;
			}

			$q = new WP_Query( $query_args );
			if ( empty( $q->posts ) ) {
				$out['warnings'][] = sprintf(
					/* translators: 1: line number, 2: term name */
					__( 'Line %1$d: no sermon posts in the Sermons category use “%2$s” — nothing to change.', 'servantly-sermon-importer' ),
					$line,
					$from
				);
				continue;
			}

			foreach ( $q->posts as $post_id ) {
				$post_id = (int) $post_id;
				wp_set_object_terms( $post_id, array( $new_id ), $taxonomy, false );
				if ( $lock_after ) {
					update_post_meta( $post_id, '_sermon_locked', '1' );
				}
				++$out['posts_updated'];
			}

			++$out['pairs_applied'];

			$tt_batch = array();
			$ot       = get_term( $old_id, $taxonomy );
			$nt       = get_term( $new_id, $taxonomy );
			if ( $ot && ! is_wp_error( $ot ) ) {
				$tt_batch[] = (int) $ot->term_taxonomy_id;
			}
			if ( $nt && ! is_wp_error( $nt ) ) {
				$tt_batch[] = (int) $nt->term_taxonomy_id;
			}
			if ( ! empty( $tt_batch ) ) {
				wp_update_term_count_now( array_values( array_unique( $tt_batch ) ), $taxonomy );
			}

			$refreshed = get_term( $old_id, $taxonomy );
			if ( $refreshed && ! is_wp_error( $refreshed ) && 0 === (int) $refreshed->count && function_exists( 'wp_delete_term' ) ) {
				$del = wp_delete_term( $old_id, $taxonomy );
				if ( ! is_wp_error( $del ) ) {
					$out['removed_terms'][] = $from;
				}
			}
		}

		return $out;
	}

	/**
	 * Return the save-sermon nonce for the Manage tab.
	 *
	 * @return string
	 */
	public function save_sermon_nonce(): string {
		return wp_create_nonce( self::SAVE_ACTION );
	}

	/**
	 * Purge page-level caches for a specific sermon post after edits are saved.
	 *
	 * WordPress's object cache (clean_post_cache) clears the in-memory lookup tables,
	 * but page-caching plugins store rendered HTML on disk or in Varnish and need to be
	 * told explicitly that a post has changed.  This method covers the most common
	 * caching plugins used on WordPress church sites.
	 *
	 * IMPORTANT: Every purge call here must target the individual post URL only.
	 * Passing no URL to SG Optimizer or firing breeze_clear_all_cache would flush
	 * the entire site, including the homepage, on every single sermon save.
	 *
	 * @param int $post_id Post ID whose cached page(s) should be invalidated.
	 * @return void
	 */
	private function purge_post_cache( int $post_id ): void {
		// WordPress internal object cache.
		clean_post_cache( $post_id );

		// WP Rocket.
		if ( function_exists( 'rocket_clean_post' ) ) {
			rocket_clean_post( $post_id );
		}

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $post_id );
		}

		// WP Super Cache.
		if ( function_exists( 'wp_cache_post_change' ) ) {
			wp_cache_post_change( $post_id );
		}

		// LiteSpeed Cache (action-based purge API).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'litespeed_purge_post', $post_id );

		// Cache Enabler.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'cache_enabler_clear_post_cache', $post_id );

		$url = get_permalink( $post_id );

		// Breeze (Cloudways) -- purge the individual post URL only.
		if ( $url && class_exists( 'Breeze_Admin' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
			do_action( 'breeze_clear_url_cache', $url );
		}

		// SG Optimizer (SiteGround) — pass the URL so only that page is purged, not the whole site.
		if ( $url && function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache( $url );
		}

		// WP Engine — purge the post URL from the Varnish / CDN layer.
		if ( class_exists( 'WpeCommon' ) ) {
			if ( $url ) {
				if ( method_exists( 'WpeCommon', 'purge_varnish_cache_for_url' ) ) {
					WpeCommon::purge_varnish_cache_for_url( $url );
				}
				if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
					WpeCommon::purge_memcached();
				}
			}
		}
	}

	/**
	 * Flush the entire site page cache.
	 *
	 * Called when plugin settings that affect every single sermon page change
	 * (e.g. description style, button labels, palette).
	 *
	 * @return void
	 */
	private function purge_all_caches(): void {
		// WP Rocket.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		// W3 Total Cache.
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}

		// WP Super Cache.
		if ( function_exists( 'wp_cache_clean_cache' ) ) {
			global $file_prefix;
			wp_cache_clean_cache( $file_prefix );
		}

		// LiteSpeed Cache.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'litespeed_purge_all' );

		// Cache Enabler.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
		do_action( 'cache_enabler_clear_site_cache' );

		// Breeze (Cloudways).
		if ( class_exists( 'Breeze_Admin' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party hook.
			do_action( 'breeze_clear_all_cache' );
		}

		// SG Optimizer (SiteGround).
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}

		// WP Engine.
		if ( class_exists( 'WpeCommon' ) ) {
			if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
				WpeCommon::purge_varnish_cache();
			}
			if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
				WpeCommon::purge_memcached();
			}
		}
	}

	/**
	 * Purge the site cache whenever plugin settings that affect sermon page output change.
	 *
	 * Fields like description_style, single_sermon_layout, resource button labels, and the
	 * colour palette all render server-side into every single sermon page.  A site-wide flush
	 * ensures visitors see the updated output without a manual cache clear.
	 *
	 * Hooked to `updated_option` (fires after the option is saved).
	 *
	 * @param string $option    Option name that was updated.
	 * @param mixed  $old_value Previous value.
	 * @param mixed  $new_value New value.
	 * @return void
	 */
	public function handle_option_updated( string $option, $old_value, $new_value ): void {
		if ( self::OPTION_NAME !== $option ) {
			return;
		}

		// Settings whose values are rendered into single sermon page HTML.
		$front_end_keys = array(
			'description_style',
			'single_sermon_layout',
			'single_custom_fonts',
			'single_font_heading',
			'single_font_body',
			'single_nav_style',
			'single_nav_back_label',
			'single_nav_home_label',
			'single_nav_show_home',
			'single_nav_archive_page',
			'hero_shortcode_layout',
			'archive_layout',
			'scripture_link_enabled',
			'scripture_link_translation',
			'resource_mp3_label',
			'resource_notes_label',
			'resource_transcript_label',
			'resource_mp3_default',
			'resource_notes_print',
			'resource_transcript_print',
			'resource_notes_print_lines',
			'resource_transcript_print_lines',
			'load_more_label',
			'all_sermons_label',
			'sermon_details_label',
			'most_recent_heading',
			'library_heading',
			'sort_name_label',
			'no_results_label',
			'load_error_label',
			'resource_btn_style',
			'resource_btn_custom_bg',
			'resource_btn_custom_text',
			'frontend_palette',
			'palette_custom',
			'single_bg_color',
			'hero_label',
			'hide_vertical_videos',
			'hide_vertical_scope',
		);

		$old = is_array( $old_value ) ? $old_value : array();
		$new = is_array( $new_value ) ? $new_value : array();

		foreach ( $front_end_keys as $key ) {
			if ( ( $old[ $key ] ?? null ) !== ( $new[ $key ] ?? null ) ) {
				$this->purge_all_caches();
				break;
			}
		}

		$hide_now = isset( $new['hide_vertical_videos'] ) && '1' === (string) $new['hide_vertical_videos'];
		if ( $hide_now && function_exists( 'servantly_si_schedule_vertical_classify' ) ) {
			servantly_si_schedule_vertical_classify();
		}
	}

	/**
	 * Handle the import POST action. Called from the import view.
	 *
	 * Must be invoked before output is sent (called from the view before HTML).
	 *
	 * @return array{created: int, skipped: int, errors: string[], scope: 'recent'|'full'}|WP_Error|null Result or null if not triggered.
	 */
	public function maybe_run_import() {
		if ( ! isset( $_POST['servantly_si_import_nonce'] ) ) {
			return null;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['servantly_si_import_nonce'] ) ), self::IMPORT_ACTION ) ) {
			return new WP_Error( 'servantly_si_nonce', __( 'Security check failed. Please try again.', 'servantly-sermon-importer' ) );
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return new WP_Error( 'servantly_si_caps', __( 'You do not have permission to run the import.', 'servantly-sermon-importer' ) );
		}

		$opts = $this->get_options();

		if ( '' === $opts['api_key'] || '' === $opts['channel_id'] ) {
			return new WP_Error(
				'servantly_si_config',
				__( 'Please configure your YouTube API Key and Channel ID in the Settings tab first.', 'servantly-sermon-importer' )
			);
		}

		$max_videos = null;
		if ( isset( $_POST['servantly_si_import_latest'] ) ) {
			$max_videos = SERVANTLY_SI_Importer::RECENT_IMPORT_MAX_VIDEOS;
		} elseif ( isset( $_POST['servantly_si_import_full'] ) || isset( $_POST['servantly_si_start_import'] ) ) {
			$max_videos = null;
		} else {
			return new WP_Error( 'servantly_si_import_mode', __( 'No import action was submitted.', 'servantly-sermon-importer' ) );
		}

		$youtube  = new SERVANTLY_SI_YouTube_API( $opts['api_key'], $opts['channel_id'] );
		$parser   = new SERVANTLY_SI_Title_Parser();
		$importer = new SERVANTLY_SI_Importer( $youtube, $parser );

		return $importer->run( $max_videos );
	}

	/**
	 * Fetch durations for one batch of sermons. Called from the Import tab.
	 *
	 * @return array{updated: int, remaining: int, failed: bool, error: string}|null Null when this request is not a backfill.
	 */
	public function maybe_backfill_durations() {
		if ( ! isset( $_POST['servantly_si_duration_nonce'] ) ) {
			return null;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['servantly_si_duration_nonce'] ) ), 'servantly_si_backfill_duration' ) ) {
			return array(
				'updated'   => 0,
				'remaining' => 0,
				'failed'    => true,
				'error'     => __( 'Security check failed. Please try again.', 'servantly-sermon-importer' ),
			);
		}

		if ( ! current_user_can( self::CAPABILITY ) ) {
			return array(
				'updated'   => 0,
				'remaining' => 0,
				'failed'    => true,
				'error'     => __( 'You do not have permission to run this action.', 'servantly-sermon-importer' ),
			);
		}

		$opts = $this->get_options();
		if ( '' === $opts['api_key'] || '' === $opts['channel_id'] ) {
			return array(
				'updated'   => 0,
				'remaining' => 0,
				'failed'    => true,
				'error'     => __( 'Please configure your YouTube API Key and Channel ID in the Settings tab first.', 'servantly-sermon-importer' ),
			);
		}

		$importer = new SERVANTLY_SI_Importer(
			new SERVANTLY_SI_YouTube_API( $opts['api_key'], $opts['channel_id'] ),
			new SERVANTLY_SI_Title_Parser()
		);

		return $importer->backfill_duration_batch();
	}

	/**
	 * List published sermons that have no speaker, no scripture reference, or neither.
	 */
	public function render_missing_sermon_data_notice(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_servantly-sermon-importer' !== $screen->id ) {
			return;
		}

		$issues = $this->sermons_missing_speaker_or_scripture();
		if ( array() === $issues['rows'] ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>';
		echo esc_html(
			sprintf(
				/* translators: %d: number of sermons listed. */
				_n(
					'%d sermon is missing a speaker or scripture reference.',
					'%d sermons are missing a speaker or scripture reference.',
					count( $issues['rows'] ),
					'servantly-sermon-importer'
				),
				count( $issues['rows'] )
			)
		);
		echo '</strong></p>';

		if ( $issues['capped'] ) {
			echo '<p>';
			esc_html_e( 'Showing the newest matches. Older sermons may be missing the same details.', 'servantly-sermon-importer' );
			echo '</p>';
		}

		echo '<ul style="list-style:disc;margin:0 0 1em 1.4em;max-height:16em;overflow:auto;">';
		foreach ( $issues['rows'] as $row ) {
			$link = get_edit_post_link( $row['id'], 'raw' );
			if ( ! is_string( $link ) || '' === $link ) {
				$link = (string) get_permalink( $row['id'] );
			}
			$title = '<a href="' . esc_url( $link ) . '">"' . esc_html( $row['title'] ) . '"</a>';
			echo '<li>';
			echo wp_kses(
				sprintf(
					/* translators: 1: quoted sermon title, linked to the editor. 2: publish date. 3: what is missing. */
					__( '%1$s (%2$s) %3$s.', 'servantly-sermon-importer' ),
					$title,
					esc_html( $row['date'] ),
					esc_html( $row['problem'] )
				),
				array(
					'a' => array(
						'href' => array(),
					),
				)
			);
			echo '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Published sermons in the Sermons category with no speaker term or an empty scripture reference.
	 *
	 * @return array{rows: array<int, array{id: int, title: string, date: string, problem: string}>, capped: bool}
	 */
	private function sermons_missing_speaker_or_scripture(): array {
		$cap  = 100;
		$base = array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'category_name'          => 'sermons',
			'posts_per_page'         => $cap,
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => false,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		$speaker_query = new WP_Query(
			array_merge(
				$base,
				array(
					'tax_query' => array(
						array(
							'taxonomy' => 'servantly_si_sermon_speaker',
							'operator' => 'NOT EXISTS',
						),
					),
				)
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_tax_query

		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$scripture_query = new WP_Query(
			array_merge(
				$base,
				array(
					'meta_query' => array(
						'relation' => 'OR',
						array(
							'key'     => 'sermon_scripture',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'sermon_scripture',
							'value'   => '',
							'compare' => '=',
						),
					),
				)
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		$missing = array();
		foreach ( $speaker_query->posts as $post_id ) {
			$post_id                        = (int) $post_id;
			$missing[ $post_id ]['speaker'] = true;
		}
		foreach ( $scripture_query->posts as $post_id ) {
			$post_id = (int) $post_id;
			if ( '' === trim( (string) get_post_meta( $post_id, 'sermon_scripture', true ) ) ) {
				$missing[ $post_id ]['scripture'] = true;
			}
		}

		if ( array() === $missing ) {
			return array(
				'rows'   => array(),
				'capped' => false,
			);
		}

		$posts = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'post__in'               => array_keys( $missing ),
				'posts_per_page'         => count( $missing ),
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$flags   = $missing[ $post->ID ] ?? array();
			$speaker = ! empty( $flags['speaker'] );
			$passage = ! empty( $flags['scripture'] );
			if ( $speaker && $passage ) {
				$problem = __( 'has no speaker or scripture reference', 'servantly-sermon-importer' );
			} elseif ( $speaker ) {
				$problem = __( 'has no speaker set', 'servantly-sermon-importer' );
			} else {
				$problem = __( 'has no scripture reference', 'servantly-sermon-importer' );
			}

			$rows[] = array(
				'id'      => $post->ID,
				'title'   => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'date'    => get_the_date( 'F j, Y', $post ),
				'problem' => $problem,
			);
		}

		$capped = (int) $speaker_query->found_posts > count( $speaker_query->posts )
			|| (int) $scripture_query->found_posts > count( $scripture_query->posts );

		return array(
			'rows'   => $rows,
			'capped' => $capped,
		);
	}

	// -------------------------------------------------------------------------
	// Settings field renderers
	// -------------------------------------------------------------------------

	/** Render API key input. */
	public function render_api_key_field(): void {
		$opts = $this->get_options();
		?>
		<input
			type="password"
			id="servantly_si_api_key"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[api_key]"
			value="<?php echo esc_attr( $opts['api_key'] ); ?>"
			class="regular-text"
			autocomplete="off"
		/>
		<p class="description">
			<?php esc_html_e( 'Create a plain API key in Google Cloud (this plugin calls YouTube from your WordPress server). Enable YouTube Data API v3, then paste the key here. Quick links:', 'servantly-sermon-importer' ); ?>
		</p>
		<ul class="description" style="list-style:disc;margin:0 0 12px 18px;max-width:46rem;">
			<li>
				<a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google Cloud Console', 'servantly-sermon-importer' ); ?></a>
				— <?php esc_html_e( 'pick or create a project', 'servantly-sermon-importer' ); ?>
			</li>
			<li>
				<a href="https://console.cloud.google.com/apis/library/youtube.googleapis.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Enable YouTube Data API v3', 'servantly-sermon-importer' ); ?></a>
			</li>
			<li>
				<a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Credentials — create credentials → API key', 'servantly-sermon-importer' ); ?></a>
			</li>
			<li>
				<a href="https://developers.google.com/youtube/v3/getting-started" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google’s YouTube Data API overview', 'servantly-sermon-importer' ); ?></a>
			</li>
		</ul>
		<p class="description" style="max-width:46rem;">
			<strong><?php esc_html_e( 'Use the right credential type', 'servantly-sermon-importer' ); ?></strong>
			<?php esc_html_e( 'In Credentials, choose Create credentials → API key. Do not create an OAuth client ID or pick the “Web application” type — that is a different Google sign-in flow and is not the string this field expects.', 'servantly-sermon-importer' ); ?>
		</p>
		<p class="description" style="max-width:46rem;">
			<strong><?php esc_html_e( 'Restrict the key (API vs application)', 'servantly-sermon-importer' ); ?></strong>
			<?php esc_html_e( 'After the key exists, click Edit. Under API restrictions, choose “Restrict key” and select only YouTube Data API v3 so the key cannot call unrelated Google APIs. Under Application restrictions, leave None until imports and live checks work; then you may use IP addresses (your server’s outbound IP) if your host provides one. Avoid “HTTP referrers (web sites)” here — this plugin calls YouTube from your WordPress server, not from visitors’ browsers, so referrer locks usually break all requests.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** Render channel ID input. */
	public function render_channel_id_field(): void {
		$opts = $this->get_options();
		?>
		<input
			type="text"
			id="servantly_si_channel_id"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[channel_id]"
			value="<?php echo esc_attr( $opts['channel_id'] ); ?>"
			class="regular-text"
		/>
		<p class="description">
			<?php esc_html_e( 'Your channel ID is the value YouTube shows for this channel — almost always a single line starting with the letters UC followed by 22 more characters (24 characters total). Paste that entire string here, with no spaces.', 'servantly-sermon-importer' ); ?>
		</p>
		<p class="description"><strong><?php esc_html_e( 'How to find it in YouTube Studio', 'servantly-sermon-importer' ); ?></strong></p>
		<ol class="description" style="list-style:decimal;margin:0 0 12px 18px;max-width:46rem;line-height:1.55;">
			<li>
				<a href="https://studio.youtube.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open YouTube Studio', 'servantly-sermon-importer' ); ?></a>
				<?php esc_html_e( 'while signed into the Google account that owns the church channel.', 'servantly-sermon-importer' ); ?>
			</li>
			<li><?php esc_html_e( 'In the left sidebar, open Settings (gear icon).', 'servantly-sermon-importer' ); ?></li>
			<li><?php esc_html_e( 'Go to Channel, then open the Advanced settings tab.', 'servantly-sermon-importer' ); ?></li>
			<li>
				<?php esc_html_e( 'Find “Channel ID” — it starts with UC. Click Copy or select the full ID and copy it.', 'servantly-sermon-importer' ); ?>
			</li>
		</ol>
		<p class="description" style="max-width:46rem;">
			<a href="https://support.google.com/youtube/answer/3250431" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'YouTube Help: find your channel ID', 'servantly-sermon-importer' ); ?></a>
			<?php esc_html_e( '— Google’s official steps (includes youtube.com/account_advanced).', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** Render comments / pings policy (default: leave WordPress as-is). */
	public function render_comments_policy_field(): void {
		$opts   = $this->get_options();
		$policy = isset( $opts['comments_policy'] ) ? sanitize_key( (string) $opts['comments_policy'] ) : SERVANTLY_SI_Comments_Policy::POLICY_NONE;
		if ( ! in_array( $policy, array( SERVANTLY_SI_Comments_Policy::POLICY_NONE, SERVANTLY_SI_Comments_Policy::POLICY_SERMONS_ONLY, SERVANTLY_SI_Comments_Policy::POLICY_SITEWIDE ), true ) ) {
			$policy = SERVANTLY_SI_Comments_Policy::POLICY_NONE;
		}
		$name = self::OPTION_NAME . '[comments_policy]';
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'WordPress comments', 'servantly-sermon-importer' ); ?></legend>
			<label style="display:block;margin-bottom:8px;">
				<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( SERVANTLY_SI_Comments_Policy::POLICY_NONE ); ?>" <?php checked( $policy, SERVANTLY_SI_Comments_Policy::POLICY_NONE ); ?> />
				<?php esc_html_e( 'Do not change comments (default) — WordPress handles comments and pings normally.', 'servantly-sermon-importer' ); ?>
			</label>
			<label style="display:block;margin-bottom:8px;">
				<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( SERVANTLY_SI_Comments_Policy::POLICY_SERMONS_ONLY ); ?>" <?php checked( $policy, SERVANTLY_SI_Comments_Policy::POLICY_SERMONS_ONLY ); ?> />
				<?php esc_html_e( 'Disable comments and pings only on sermon posts (regular posts in the “Sermons” category or with a stored YouTube video ID).', 'servantly-sermon-importer' ); ?>
			</label>
			<label style="display:block;margin-bottom:8px;">
				<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( SERVANTLY_SI_Comments_Policy::POLICY_SITEWIDE ); ?>" <?php checked( $policy, SERVANTLY_SI_Comments_Policy::POLICY_SITEWIDE ); ?> />
				<?php esc_html_e( 'Disable comments and pings sitewide — closes discussion everywhere and hides the Comments admin menu (original church-site behavior).', 'servantly-sermon-importer' ); ?>
			</label>
		</fieldset>
		<p class="description" style="max-width:46rem;margin-top:10px;">
			<?php esc_html_e( 'Choose “Sitewide” only if this WordPress install is dedicated to sermons and you do not need blog or page comments.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** Render background color picker for single sermon pages. */
	public function render_bg_color_field(): void {
		$opts  = $this->get_options();
		$value = $opts['single_bg_color'] ?? '#e9e8e7';
		$name  = self::OPTION_NAME . '[single_bg_color]';
		?>
		<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
			<input
				type="color"
				id="servantly_si_bg_color_swatch"
				name="<?php echo esc_attr( $name ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				style="width:44px;height:36px;padding:2px;border:1px solid #8c8f94;border-radius:4px;cursor:pointer;"
			/>
			<input
				type="text"
				id="servantly_si_bg_color_text"
				value="<?php echo esc_attr( $value ); ?>"
				maxlength="7"
				placeholder="#e9e8e7"
				style="width:100px;padding:6px 10px;border:1px solid #8c8f94;border-radius:4px;font-size:14px;font-family:monospace;"
			/>
		</div>
		<p class="description"><?php esc_html_e( 'Background color applied to individual sermon pages. Overrides any color injected by the theme.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** Render scripture link enable checkbox and translation dropdown. */
	public function render_scripture_link_field(): void {
		$opts        = $this->get_options();
		$enabled     = ! empty( $opts['scripture_link_enabled'] ) && '1' === $opts['scripture_link_enabled'];
		$translation = $opts['scripture_link_translation'] ?? '100';
		$opt_name    = self::OPTION_NAME;

		$translations = array(
			'100'  => __( 'New American Standard (NASB)', 'servantly-sermon-importer' ),
			'3345' => __( 'Legacy Standard (LSB)', 'servantly-sermon-importer' ),
			'114'  => __( 'New King James (NKJV)', 'servantly-sermon-importer' ),
			'111'  => __( 'New International (NIV)', 'servantly-sermon-importer' ),
			'59'   => __( 'English Standard (ESV)', 'servantly-sermon-importer' ),
			'116'  => __( 'New Living (NLT)', 'servantly-sermon-importer' ),
			'1713' => __( 'Christian Standard (CSB)', 'servantly-sermon-importer' ),
			'1'    => __( 'King James (KJV)', 'servantly-sermon-importer' ),
		);
		?>
		<fieldset>
			<label>
				<input
					type="checkbox"
					id="servantly_si_scripture_link_enabled"
					name="<?php echo esc_attr( $opt_name ); ?>[scripture_link_enabled]"
					value="1"
					<?php checked( $enabled ); ?>
				/>
				<?php esc_html_e( 'Make scripture references clickable links to Bible.com (opens in a new tab)', 'servantly-sermon-importer' ); ?>
			</label>

			<div id="servantly_si_scripture_translation_wrap" style="margin-top:10px;<?php echo $enabled ? '' : 'display:none;'; ?>">
				<label for="servantly_si_scripture_translation" style="display:block;margin-bottom:4px;font-weight:600;">
					<?php esc_html_e( 'Translation', 'servantly-sermon-importer' ); ?>
				</label>
				<select
					id="servantly_si_scripture_translation"
					name="<?php echo esc_attr( $opt_name ); ?>[scripture_link_translation]"
				>
					<?php foreach ( $translations as $val => $label ) : ?>
						<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $translation, $val ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		</fieldset>
		<?php
	}

	/** Render the homepage hero label text input. */
	public function render_hero_label_field(): void {
		$opts  = $this->get_options();
		$value = $opts['hero_label'] ?? '';
		$name  = self::OPTION_NAME . '[hero_label]';
		?>
		<input
			type="text"
			id="servantly_si_hero_label"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'The Message', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Eyebrow label shown above the sermon title in the [servantly_latest_sermon] homepage hero. Defaults to "The Message" when left blank.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** Optional full URL for the page where you placed [servantly_watch]. */
	public function render_watch_page_url_field(): void {
		$opts  = $this->get_options();
		$value = isset( $opts['watch_page_url'] ) ? (string) $opts['watch_page_url'] : '';
		$name  = self::OPTION_NAME . '[watch_page_url]';
		?>
		<input
			type="url"
			inputmode="url"
			id="servantly_si_watch_page_url"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			class="regular-text"
			placeholder="<?php echo esc_attr( home_url( '/watch/' ) ); ?>"
		/>
		<p class="description">
			<?php
			esc_html_e( 'Hero “Play Now” and live links go here. Leave blank to auto-use the most recently updated published page or post that contains [servantly_watch], or yoursite.com/watch/ if none is found. Override per hero with the shortcode attribute watch_url.', 'servantly-sermon-importer' );
			?>
		</p>
		<?php
	}

	/** Render checkbox: optional YouTube live chat on [servantly_watch] when streaming. */
	public function render_watch_live_chat_field(): void {
		$opts    = $this->get_options();
		$enabled = ! isset( $opts['watch_live_chat_enabled'] ) || '1' === (string) $opts['watch_live_chat_enabled'];
		$name    = self::OPTION_NAME;
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[watch_live_chat_enabled]" value="0" />
		<label>
			<input
				type="checkbox"
				id="servantly_si_watch_live_chat_enabled"
				name="<?php echo esc_attr( $name ); ?>[watch_live_chat_enabled]"
				value="1"
				<?php checked( $enabled ); ?>
			/>
			<?php esc_html_e( 'When the channel is live, show a slide-out YouTube live chat on the Watch page ([servantly_watch])', 'servantly-sermon-importer' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Turn off if you prefer the Watch page to show only the video (no chat toggle). Chat still depends on YouTube Studio settings for each broadcast.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** Render checkbox: strip leading “Pastor ” from speaker taxonomy on import. */
	public function render_strip_pastor_prefix_field(): void {
		$opts    = $this->get_options();
		$enabled = ! empty( $opts['strip_pastor_prefix_on_import'] ) && '1' === $opts['strip_pastor_prefix_on_import'];
		$name    = self::OPTION_NAME;
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[strip_pastor_prefix_on_import]" value="0" />
		<label>
			<input
				type="checkbox"
				id="servantly_si_strip_pastor_prefix"
				name="<?php echo esc_attr( $name ); ?>[strip_pastor_prefix_on_import]"
				value="1"
				<?php checked( $enabled ); ?>
			/>
			<?php esc_html_e( 'On import, remove a leading “Pastor ” from the speaker name (case-insensitive)', 'servantly-sermon-importer' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Applies every time a sermon is imported or refreshed from YouTube (including auto-import), so speaker terms stay consistent. Locked sermons are never updated.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** Render meta description source radio buttons. */
	public function render_import_excerpt_source_field(): void {
		$opts   = $this->get_options();
		$source = isset( $opts['import_excerpt_source'] ) ? (string) $opts['import_excerpt_source'] : 'structured';
		$name   = self::OPTION_NAME . '[import_excerpt_source]';
		?>
		<fieldset>
			<label style="display:block;margin-bottom:6px;">
				<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="structured" <?php checked( $source, 'structured' ); ?> />
				<?php esc_html_e( 'Build from sermon fields — title, scripture, and speaker (recommended)', 'servantly-sermon-importer' ); ?>
			</label>
			<label style="display:block;">
				<input type="radio" name="<?php echo esc_attr( $name ); ?>" value="youtube_description" <?php checked( $source, 'youtube_description' ); ?> />
				<?php esc_html_e( 'Use YouTube description', 'servantly-sermon-importer' ); ?>
			</label>
		</fieldset>
		<p class="description">
			<?php esc_html_e( 'Controls what is stored as the post excerpt, which Yoast SEO and other plugins use as the meta description in Google search results and social sharing. You can always override individual sermons in Manage Sermons → Desc.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** Render the hide-vertical-videos checkbox and the scope radios it reveals. */
	public function render_hide_vertical_videos_field(): void {
		$opts    = $this->get_options();
		$enabled = ! empty( $opts['hide_vertical_videos'] ) && '1' === (string) $opts['hide_vertical_videos'];
		$scope   = isset( $opts['hide_vertical_scope'] ) ? (string) $opts['hide_vertical_scope'] : 'short';
		if ( ! in_array( $scope, array( 'short', 'all' ), true ) ) {
			$scope = 'short';
		}
		$no_push = ! empty( $opts['hide_vertical_no_push'] ) && '1' === (string) $opts['hide_vertical_no_push'];
		$name    = self::OPTION_NAME;
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[hide_vertical_videos]" value="0" />
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>[hide_vertical_no_push]" value="0" />
		<fieldset>
			<label>
				<input
					type="checkbox"
					id="servantly_si_hide_vertical_videos"
					name="<?php echo esc_attr( $name ); ?>[hide_vertical_videos]"
					value="1"
					<?php checked( $enabled ); ?>
				/>
				<?php esc_html_e( 'Hide vertical videos', 'servantly-sermon-importer' ); ?>
			</label>

			<div id="servantly_si_hide_vertical_scope_wrap" style="margin-top:10px;<?php echo $enabled ? '' : 'display:none;'; ?>">
				<label style="display:block;margin-bottom:6px;">
					<input type="radio" name="<?php echo esc_attr( $name ); ?>[hide_vertical_scope]" value="short" <?php checked( $scope, 'short' ); ?> />
					<?php esc_html_e( '3 minutes or shorter', 'servantly-sermon-importer' ); ?>
				</label>
				<label style="display:block;">
					<input type="radio" name="<?php echo esc_attr( $name ); ?>[hide_vertical_scope]" value="all" <?php checked( $scope, 'all' ); ?> />
					<?php esc_html_e( 'Every vertical video', 'servantly-sermon-importer' ); ?>
				</label>
				<p class="description" style="margin-top:8px;">
					<?php esc_html_e( 'A landscape video stays visible at any length, including a two-minute announcement. “3 minutes or shorter” hides phone-style Shorts and keeps a longer vertical sermon. “Every vertical video” hides those too. Existing sermons are checked in the background after you save. You do not need to run a new import.', 'servantly-sermon-importer' ); ?>
				</p>

				<label style="display:block;margin-top:12px;">
					<input
						type="checkbox"
						id="servantly_si_hide_vertical_no_push"
						name="<?php echo esc_attr( $name ); ?>[hide_vertical_no_push]"
						value="1"
						<?php checked( $no_push ); ?>
					/>
					<?php esc_html_e( 'Also skip subscriber notifications for hidden vertical videos', 'servantly-sermon-importer' ); ?>
				</label>
				<p class="description" style="margin-top:6px;">
					<?php esc_html_e( 'When a hidden vertical video is imported, WhoKnew Signal does not send a push notification for it. The video stays on YouTube only. Landscape sermons still notify subscribers as usual.', 'servantly-sermon-importer' ); ?>
				</p>
			</div>
		</fieldset>
		<?php
	}

	/** Render senior + associate lines for Teaching library speaker optgroup order. */
	public function render_speaker_filter_priority_field(): void {
		$opts    = $this->get_options();
		$senior  = isset( $opts['speaker_priority_senior'] ) ? (string) $opts['speaker_priority_senior'] : '';
		$assoc   = isset( $opts['speaker_priority_associates'] ) && is_array( $opts['speaker_priority_associates'] )
			? $opts['speaker_priority_associates']
			: array();
		$assoc_t = implode( "\n", array_map( 'strval', $assoc ) );
		$name    = self::OPTION_NAME;
		?>
		<p class="description" style="margin-top:0;">
			<?php esc_html_e( 'Names must match speaker terms on the site (same spelling as in Posts → Speakers). Leave both fields empty for a simple A–Z list. When set, the archive filter uses groups: Senior Pastor, Associate Pastor, then All Speakers (everyone else A–Z).', 'servantly-sermon-importer' ); ?>
		</p>
		<p>
			<label for="servantly_si_speaker_priority_senior" style="display:block;font-weight:600;margin-bottom:4px;">
				<?php esc_html_e( 'Senior pastor', 'servantly-sermon-importer' ); ?>
			</label>
			<input
				type="text"
				id="servantly_si_speaker_priority_senior"
				class="regular-text"
				name="<?php echo esc_attr( $name ); ?>[speaker_priority_senior]"
				value="<?php echo esc_attr( $senior ); ?>"
				placeholder="<?php esc_attr_e( 'e.g. John Smith', 'servantly-sermon-importer' ); ?>"
			/>
		</p>
		<p>
			<label for="servantly_si_speaker_priority_associates" style="display:block;font-weight:600;margin-bottom:4px;">
				<?php esc_html_e( 'Associate pastor (one per line, top to bottom)', 'servantly-sermon-importer' ); ?>
			</label>
			<textarea
				id="servantly_si_speaker_priority_associates"
				class="large-text"
				rows="6"
				name="<?php echo esc_attr( $name ); ?>[speaker_priority_associates]"
				placeholder="<?php esc_attr_e( "Jane Doe\nAlex Lee", 'servantly-sermon-importer' ); ?>"
			><?php echo esc_textarea( $assoc_t ); ?></textarea>
		</p>
		<?php
	}

	/** Settings section: intro text for color palettes. */
	public function render_palette_section_intro(): void {
		echo '<p>';
		esc_html_e( 'Controls sermon archive, homepage hero, Watch page, and related shortcodes. The built-in default is Mountain Mesa (the original terracotta and navy look). Choose another preset or Custom to set each color.', 'servantly-sermon-importer' );
		echo '</p><p>';
		esc_html_e( 'When a preset is selected, the custom color pickers below are turned off so they are not submitted with the form—your saved custom colors stay in the database until you choose Custom again. Switch to Custom to edit them.', 'servantly-sermon-importer' );
		echo '</p>';
	}

	/** Preset / custom palette selector. */
	public function render_frontend_palette_field(): void {
		$opts = $this->get_options();
		$cur  = isset( $opts['frontend_palette'] ) ? sanitize_key( (string) $opts['frontend_palette'] ) : SERVANTLY_SI_Palettes::DEFAULT_PRESET;
		if ( ! in_array( $cur, SERVANTLY_SI_Palettes::get_allowed_preset_slugs(), true ) ) {
			$cur = SERVANTLY_SI_Palettes::DEFAULT_PRESET;
		}
		$name = self::OPTION_NAME . '[frontend_palette]';
		?>
		<select id="servantly-si-frontend-palette" name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( SERVANTLY_SI_Palettes::get_presets() as $slug => $row ) : ?>
				<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $cur, $slug ); ?>>
					<?php echo esc_html( $row['label'] ); ?>
				</option>
			<?php endforeach; ?>
			<option value="custom" <?php selected( $cur, 'custom' ); ?>><?php esc_html_e( 'Custom', 'servantly-sermon-importer' ); ?></option>
		</select>
		<?php
	}

	/** Per-token color pickers when Custom is selected. */
	public function render_palette_custom_field(): void {
		$opts     = $this->get_options();
		$cur      = isset( $opts['frontend_palette'] ) ? sanitize_key( (string) $opts['frontend_palette'] ) : SERVANTLY_SI_Palettes::DEFAULT_PRESET;
		$resolved = SERVANTLY_SI_Palettes::resolve_tokens( $opts );
		$base     = self::OPTION_NAME;
		?>
		<div id="servantly-si-palette-custom-wrap" style="<?php echo 'custom' === $cur ? '' : 'display:none;'; ?>margin-top:12px;">
			<p class="description" style="margin-bottom:12px;max-width:46rem;">
				<?php esc_html_e( 'These fields are disabled unless “Custom” is selected above (so preset saves never wipe your custom palette). When you return to Custom, your last saved colors load again.', 'servantly-sermon-importer' ); ?>
			</p>
			<table class="form-table" role="presentation" style="margin:0;">
				<tbody>
				<?php foreach ( SERVANTLY_SI_Palettes::get_token_definitions() as $key => $def ) : ?>
					<?php
					$val = isset( $opts['palette_custom'][ $key ] ) && is_string( $opts['palette_custom'][ $key ] )
						? sanitize_hex_color( $opts['palette_custom'][ $key ] )
						: '';
					if ( ! $val && isset( $resolved[ $key ] ) ) {
						$val = $resolved[ $key ];
					}
					?>
					<tr>
						<th scope="row" style="width:200px;">
							<label for="servantly-pc-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $def['label'] ); ?></label>
						</th>
						<td>
							<input
								type="color"
								id="servantly-pc-<?php echo esc_attr( $key ); ?>"
								name="<?php echo esc_attr( $base . '[palette_custom][' . $key . ']' ); ?>"
								value="<?php echo esc_attr( $val ); ?>"
								style="width:48px;height:36px;padding:2px;vertical-align:middle;"
							/>
							<code style="margin-left:8px;"><?php echo esc_html( $def['var'] ); ?></code>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Archive Page Labels settings render callbacks
	// -------------------------------------------------------------------------

	/** Intro description for the Archive Page Labels section. */
	public function render_archive_labels_section_intro(): void {
		?>
		<p class="description" style="max-width:46rem;">
			<?php esc_html_e( 'Customize every user-facing label on the sermon archive page. Leave any field blank to keep the built-in default.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** "Sermon Details" button on the archive page hero. */
	public function render_sermon_details_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['sermon_details_label'] ) ? (string) $opts['sermon_details_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_sermon_details_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[sermon_details_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Sermon Details', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Sermon Details" — the outline button on the archive hero.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** "Most Recent Sermons" section heading. */
	public function render_most_recent_heading_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['most_recent_heading'] ) ? (string) $opts['most_recent_heading'] : '';
		?>
		<input
			type="text"
			id="servantly_si_most_recent_heading"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[most_recent_heading]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Most Recent Sermons', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Most Recent Sermons" — heading above the recent strip.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** "Teaching Library" section heading. */
	public function render_library_heading_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['library_heading'] ) ? (string) $opts['library_heading'] : '';
		?>
		<input
			type="text"
			id="servantly_si_library_heading"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[library_heading]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Teaching Library', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Teaching Library" — heading above the filter and grid area.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** "Sermon Name (A–Z)" sort dropdown option. */
	public function render_sort_name_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['sort_name_label'] ) ? (string) $opts['sort_name_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_sort_name_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[sort_name_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Sermon Name (A–Z)', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Sermon Name (A–Z)" — the alphabetical sort option in the filter bar.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** "No sermons found" empty-state message. */
	public function render_no_results_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['no_results_label'] ) ? (string) $opts['no_results_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_no_results_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[no_results_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="large-text"
			placeholder="<?php esc_attr_e( 'No sermons found. Try adjusting your filters.', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "No sermons found. Try adjusting your filters." — shown when filters return no results.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** "Could not load sermons" JS error message. */
	public function render_load_error_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['load_error_label'] ) ? (string) $opts['load_error_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_load_error_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[load_error_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="large-text"
			placeholder="<?php esc_attr_e( 'Could not load sermons. Please try again.', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Could not load sermons. Please try again." — shown when the archive page fails to load results.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	// -------------------------------------------------------------------------
	// Download Buttons settings render callbacks
	// -------------------------------------------------------------------------

	/** Intro description for the Download Buttons section. */
	public function render_resources_section_intro(): void {
		?>
		<p class="description" style="max-width:46rem;">
			<?php esc_html_e( 'These labels appear on the download buttons shown on every single sermon page. Leave a label blank to use the built-in default. Enable individual buttons per sermon from the Manage Sermons tab; the MP3 button can also be switched on for every sermon below.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	/** MP3 button label field. */
	public function render_resource_mp3_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['resource_mp3_label'] ) ? (string) $opts['resource_mp3_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_resource_mp3_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[resource_mp3_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Download Sermon MP3', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Download Sermon MP3"', 'servantly-sermon-importer' ); ?></p>
		<?php
		$this->render_resource_toggle(
			'resource_mp3_default',
			__( 'Show the MP3 button on every sermon by default', 'servantly-sermon-importer' ),
			__( 'Each sermon can still turn it on or off under Manage Sermons → Files. The button uses the MP3 chosen there, or the sermon\'s podcast audio (PowerPress, Seriously Simple Podcasting or an attached audio file) when none is chosen.', 'servantly-sermon-importer' )
		);
	}

	/**
	 * Render a yes/no checkbox under a Download Buttons label field.
	 *
	 * @param string $key         Option key.
	 * @param string $label       Checkbox label.
	 * @param string $description Help text shown below.
	 * @param bool   $nested      Indent under the previous checkbox it depends on.
	 */
	private function render_resource_toggle( string $key, string $label, string $description, bool $nested = false ): void {
		$opts    = $this->get_options();
		$enabled = isset( $opts[ $key ] ) && '1' === (string) $opts[ $key ];
		$name    = self::OPTION_NAME . '[' . $key . ']';
		?>
		<div style="<?php echo $nested ? 'margin-left:24px;' : ''; ?>">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
			<label style="display:block;margin-top:10px;">
				<input type="checkbox" id="<?php echo esc_attr( 'servantly_si_' . $key ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $enabled ); ?> />
				<?php echo esc_html( $label ); ?>
			</label>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		</div>
		<?php
	}

	/** Notes button label field. */
	public function render_resource_notes_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['resource_notes_label'] ) ? (string) $opts['resource_notes_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_resource_notes_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[resource_notes_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Sermon Notes', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Sermon Notes"', 'servantly-sermon-importer' ); ?></p>
		<?php
		$this->render_resource_toggle(
			'resource_notes_print',
			__( 'Show a printer icon in this drawer', 'servantly-sermon-importer' ),
			__( 'Visitors can open a clean, printable copy and print it or save it as a PDF. Works when the notes use the "HTML / Plain text" content type.', 'servantly-sermon-importer' )
		);
		$this->render_resource_toggle(
			'resource_notes_print_lines',
			__( 'Add lined note-taking space when printed', 'servantly-sermon-importer' ),
			__( 'The printed notes take the left side of the page and a ruled "My Notes" column fills the right side. Needs the printer icon above.', 'servantly-sermon-importer' ),
			true
		);
	}

	/** Transcript button label field. */
	public function render_resource_transcript_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['resource_transcript_label'] ) ? (string) $opts['resource_transcript_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_resource_transcript_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[resource_transcript_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Sermon Transcript', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Sermon Transcript"', 'servantly-sermon-importer' ); ?></p>
		<?php
		$this->render_resource_toggle(
			'resource_transcript_print',
			__( 'Show a printer icon in this drawer', 'servantly-sermon-importer' ),
			__( 'Visitors can open a clean, printable copy and print it or save it as a PDF. Works when the transcript uses the "HTML / Plain text" content type.', 'servantly-sermon-importer' )
		);
		$this->render_resource_toggle(
			'resource_transcript_print_lines',
			__( 'Add lined note-taking space when printed', 'servantly-sermon-importer' ),
			__( 'The printed transcript takes the left side of the page and a ruled "My Notes" column fills the right side. Needs the printer icon above.', 'servantly-sermon-importer' ),
			true
		);
	}

	/** Load More button label field. */
	public function render_load_more_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['load_more_label'] ) ? (string) $opts['load_more_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_load_more_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[load_more_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'Load More Sermons', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "Load More Sermons" — shown on the sermon archive page.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** All Sermons button label field. */
	public function render_all_sermons_label_field(): void {
		$opts = $this->get_options();
		$val  = isset( $opts['all_sermons_label'] ) ? (string) $opts['all_sermons_label'] : '';
		?>
		<input
			type="text"
			id="servantly_si_all_sermons_label"
			name="<?php echo esc_attr( self::OPTION_NAME ); ?>[all_sermons_label]"
			value="<?php echo esc_attr( $val ); ?>"
			class="regular-text"
			placeholder="<?php esc_attr_e( 'All Sermons', 'servantly-sermon-importer' ); ?>"
		/>
		<p class="description"><?php esc_html_e( 'Default: "All Sermons" — shown in the Latest Sermon hero shortcode.', 'servantly-sermon-importer' ); ?></p>
		<?php
	}

	/** Button style select + custom color pickers. */
	public function render_resource_btn_style_field(): void {
		$opts    = $this->get_options();
		$style   = isset( $opts['resource_btn_style'] ) ? (string) $opts['resource_btn_style'] : 'navy';
		$cust_bg = isset( $opts['resource_btn_custom_bg'] ) ? (string) $opts['resource_btn_custom_bg'] : '#1a2744';
		$cust_fg = isset( $opts['resource_btn_custom_text'] ) ? (string) $opts['resource_btn_custom_text'] : '#ffffff';
		$base    = self::OPTION_NAME;
		$styles  = array(
			'navy'      => __( 'Navy (dark blue — matches hero)', 'servantly-sermon-importer' ),
			'gold'      => __( 'Gold (primary accent)', 'servantly-sermon-importer' ),
			'secondary' => __( 'Green (secondary accent)', 'servantly-sermon-importer' ),
			'custom'    => __( 'Custom color', 'servantly-sermon-importer' ),
		);
		?>
		<select
			id="servantly_si_resource_btn_style"
			name="<?php echo esc_attr( $base ); ?>[resource_btn_style]"
			onchange="document.getElementById('servantly-si-res-custom-colors').style.display=this.value==='custom'?'flex':'none';"
		>
			<?php foreach ( $styles as $val => $label ) : ?>
				<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $style, $val ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>

		<div
			id="servantly-si-res-custom-colors"
			style="margin-top:12px;display:<?php echo 'custom' === $style ? 'flex' : 'none'; ?>;align-items:center;gap:20px;flex-wrap:wrap;"
		>
			<label style="display:flex;align-items:center;gap:8px;">
				<?php esc_html_e( 'Background:', 'servantly-sermon-importer' ); ?>
				<input
					type="color"
					name="<?php echo esc_attr( $base ); ?>[resource_btn_custom_bg]"
					value="<?php echo esc_attr( $cust_bg ); ?>"
					style="width:44px;height:36px;padding:2px;border:1px solid #8c8f94;border-radius:4px;cursor:pointer;"
				/>
			</label>
			<label style="display:flex;align-items:center;gap:8px;">
				<?php esc_html_e( 'Text:', 'servantly-sermon-importer' ); ?>
				<input
					type="color"
					name="<?php echo esc_attr( $base ); ?>[resource_btn_custom_text]"
					value="<?php echo esc_attr( $cust_fg ); ?>"
					style="width:44px;height:36px;padding:2px;border:1px solid #8c8f94;border-radius:4px;cursor:pointer;"
				/>
			</label>
		</div>
		<p class="description" style="margin-top:8px;">
			<?php esc_html_e( 'All three download buttons share this style. Colors reference the palette chosen above.', 'servantly-sermon-importer' ); ?>
		</p>
		<?php
	}

	// -------------------------------------------------------------------------
	// Nonce helper for views
	// -------------------------------------------------------------------------

	/**
	 * Return the import nonce field HTML.
	 *
	 * @return string
	 */
	public function import_nonce_field(): string {
		return wp_nonce_field( self::IMPORT_ACTION, 'servantly_si_import_nonce', true, false );
	}
}
