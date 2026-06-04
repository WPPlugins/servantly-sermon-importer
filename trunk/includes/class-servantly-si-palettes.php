<?php
/**
 * Front-end color palettes (preset + custom) for sermon archive, watch, and hero UI.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers named palettes and resolves CSS custom properties for inline output.
 */
class SERVANTLY_SI_Palettes {

	public const OPTION_PRESET = 'frontend_palette';
	public const OPTION_CUSTOM = 'palette_custom';

	/** Default preset slug — original Calvary-style look. */
	public const DEFAULT_PRESET = 'mountain';

	/**
	 * Token definitions: option key => [ 'label' => …, 'var' => CSS custom property name ].
	 *
	 * @var array<string, array{label: string, var: string}>
	 */
	private const TOKENS = array(
		// ── Accent colors ─────────────────────────────────────────────────────
		'gold'           => array(
			'label' => 'Primary accent',
			'var'   => '--servantly-gold',
		),
		'gold_dark'      => array(
			'label' => 'Primary accent (hover / dark)',
			'var'   => '--servantly-gold-dark',
		),
		'navy'           => array(
			'label' => 'Hero / dark header',
			'var'   => '--servantly-navy',
		),
		'navy_dark'      => array(
			'label' => 'Hero overlay base',
			'var'   => '--servantly-navy-dark',
		),
		'secondary'      => array(
			'label' => 'Secondary accent (stripes, buttons)',
			'var'   => '--servantly-secondary',
		),
		'secondary_dark' => array(
			'label' => 'Secondary accent (hover)',
			'var'   => '--servantly-secondary-dark',
		),
		'live'           => array(
			'label' => 'Live / alert red',
			'var'   => '--servantly-live',
		),
		// ── Surfaces & backgrounds ────────────────────────────────────────────
		'page_bg'        => array(
			'label' => 'Page background',
			'var'   => '--servantly-page-bg',
		),
		'surface_bg'     => array(
			'label' => 'Surface / description box',
			'var'   => '--servantly-surface-bg',
		),
		'card_bg'        => array(
			'label' => 'Sermon card background',
			'var'   => '--servantly-card-bg',
		),
		'border_color'   => array(
			'label' => 'Borders & dividers',
			'var'   => '--servantly-border',
		),
		// ── Typography ────────────────────────────────────────────────────────
		'text_primary'   => array(
			'label' => 'Heading text',
			'var'   => '--servantly-text-primary',
		),
		'text_secondary' => array(
			'label' => 'Muted / byline text',
			'var'   => '--servantly-text-secondary',
		),
		// ── Badges ────────────────────────────────────────────────────────────
		'badge_bg'       => array(
			'label' => 'Tag & series badge background',
			'var'   => '--servantly-badge-bg',
		),
		'badge_text'     => array(
			'label' => 'Tag & series badge text',
			'var'   => '--servantly-badge-text',
		),
		// ── Overlays ──────────────────────────────────────────────────────────
		'hero_tint'      => array(
			'label' => 'Hero overlay tint color',
			'var'   => '--servantly-hero-tint',
		),
		'player_bg'      => array(
			'label' => 'Video player background',
			'var'   => '--servantly-player-bg',
		),
		// ── Watch page ────────────────────────────────────────────────────────
		'watch_bg'       => array(
			'label' => 'Watch page background',
			'var'   => '--servantly-watch-bg',
		),
		'watch_surface'  => array(
			'label' => 'Watch page panels',
			'var'   => '--servantly-watch-surface',
		),
		'watch_footer'   => array(
			'label' => 'Watch page footer bar',
			'var'   => '--servantly-watch-footer',
		),
		'watch_panel'    => array(
			'label' => 'Watch page thumbnail strip',
			'var'   => '--servantly-watch-panel',
		),
		'gray_700'       => array(
			'label' => 'Body text gray',
			'var'   => '--servantly-gray-700',
		),
		'gray_500'       => array(
			'label' => 'Muted text gray',
			'var'   => '--servantly-gray-500',
		),
	);

	/**
	 * Named presets (slug => label + token hex map).
	 *
	 * @return array<string, array{label: string, tokens: array<string, string>}>
	 */
	public static function get_presets(): array {
		return array(
			'mountain' => array(
				'label'  => __( 'Mountain Mesa', 'servantly-sermon-importer' ),
				'tokens' => self::mountain_tokens(),
			),
			'river'    => array(
				'label'  => __( 'River Stone', 'servantly-sermon-importer' ),
				'tokens' => array(
					'gold'           => '#0ea5e9',
					'gold_dark'      => '#0284c7',
					'navy'           => '#0c1929',
					'navy_dark'      => '#050d18',
					'secondary'      => '#0369a1',
					'secondary_dark' => '#075985',
					'live'           => '#dc2626',
					'page_bg'        => '#eef3f7',
					'surface_bg'     => '#f0f7fc',
					'card_bg'        => '#ffffff',
					'border_color'   => '#cfe0ee',
					'text_primary'   => '#0c1929',
					'text_secondary' => '#475569',
					'badge_bg'       => '#0c1929',
					'badge_text'     => '#ffffff',
					'hero_tint'      => '#050d18',
					'player_bg'      => '#000000',
					'watch_bg'       => '#060f1a',
					'watch_surface'  => '#0f2847',
					'watch_footer'   => '#0a192f',
					'watch_panel'    => '#1a3a5c',
					'gray_700'       => '#334155',
					'gray_500'       => '#64748b',
				),
			),
			'forest'   => array(
				'label'  => __( 'Forest Path', 'servantly-sermon-importer' ),
				'tokens' => array(
					'gold'           => '#22c55e',
					'gold_dark'      => '#15803d',
					'navy'           => '#14532d',
					'navy_dark'      => '#052e16',
					'secondary'      => '#166534',
					'secondary_dark' => '#14532d',
					'live'           => '#ef4444',
					'page_bg'        => '#ecf5ee',
					'surface_bg'     => '#f0f9f1',
					'card_bg'        => '#ffffff',
					'border_color'   => '#c9e8ce',
					'text_primary'   => '#14532d',
					'text_secondary' => '#3d7a4e',
					'badge_bg'       => '#14532d',
					'badge_text'     => '#ffffff',
					'hero_tint'      => '#052e16',
					'player_bg'      => '#000000',
					'watch_bg'       => '#0a1a0f',
					'watch_surface'  => '#142f1c',
					'watch_footer'   => '#0f2315',
					'watch_panel'    => '#1e4028',
					'gray_700'       => '#374151',
					'gray_500'       => '#6b7280',
				),
			),
			'dusk'     => array(
				'label'  => __( 'Desert Dusk', 'servantly-sermon-importer' ),
				'tokens' => array(
					'gold'           => '#c084fc',
					'gold_dark'      => '#9333ea',
					'navy'           => '#1e1b4b',
					'navy_dark'      => '#312e81',
					'secondary'      => '#7c3aed',
					'secondary_dark' => '#5b21b6',
					'live'           => '#fb7185',
					'page_bg'        => '#f3effa',
					'surface_bg'     => '#f8f4fd',
					'card_bg'        => '#ffffff',
					'border_color'   => '#e0d5f5',
					'text_primary'   => '#1e1b4b',
					'text_secondary' => '#6d6a8a',
					'badge_bg'       => '#1e1b4b',
					'badge_text'     => '#ffffff',
					'hero_tint'      => '#150a1f',
					'player_bg'      => '#000000',
					'watch_bg'       => '#150a1f',
					'watch_surface'  => '#261636',
					'watch_footer'   => '#1a1026',
					'watch_panel'    => '#352048',
					'gray_700'       => '#374151',
					'gray_500'       => '#6b7280',
				),
			),
			'desert'   => array(
				'label'  => __( 'Adobe Sun', 'servantly-sermon-importer' ),
				'tokens' => array(
					'gold'           => '#ea580c',
					'gold_dark'      => '#c2410c',
					'navy'           => '#431407',
					'navy_dark'      => '#292524',
					'secondary'      => '#a16207',
					'secondary_dark' => '#854d0e',
					'live'           => '#dc2626',
					'page_bg'        => '#f7f0ea',
					'surface_bg'     => '#fdf5ee',
					'card_bg'        => '#ffffff',
					'border_color'   => '#e8d5c4',
					'text_primary'   => '#292524',
					'text_secondary' => '#78716c',
					'badge_bg'       => '#431407',
					'badge_text'     => '#ffffff',
					'hero_tint'      => '#1c1410',
					'player_bg'      => '#000000',
					'watch_bg'       => '#1c1410',
					'watch_surface'  => '#292018',
					'watch_footer'   => '#231a14',
					'watch_panel'    => '#3d2e22',
					'gray_700'       => '#44403c',
					'gray_500'       => '#78716c',
				),
			),
			'slate'    => array(
				'label'  => __( 'Coastal Slate', 'servantly-sermon-importer' ),
				'tokens' => array(
					'gold'           => '#64748b',
					'gold_dark'      => '#475569',
					'navy'           => '#1e293b',
					'navy_dark'      => '#0f172a',
					'secondary'      => '#334155',
					'secondary_dark' => '#1e293b',
					'live'           => '#f43f5e',
					'page_bg'        => '#eef0f3',
					'surface_bg'     => '#f1f5f9',
					'card_bg'        => '#ffffff',
					'border_color'   => '#cbd5e1',
					'text_primary'   => '#1e293b',
					'text_secondary' => '#64748b',
					'badge_bg'       => '#1e293b',
					'badge_text'     => '#ffffff',
					'hero_tint'      => '#0f172a',
					'player_bg'      => '#000000',
					'watch_bg'       => '#0f172a',
					'watch_surface'  => '#1e293b',
					'watch_footer'   => '#172033',
					'watch_panel'    => '#334155',
					'gray_700'       => '#334155',
					'gray_500'       => '#64748b',
				),
			),
		);
	}

	/**
	 * Default Mountain preset token hex map.
	 *
	 * @return array<string, string>
	 */
	private static function mountain_tokens(): array {
		return array(
			'gold'           => '#d6754f',
			'gold_dark'      => '#b85c38',
			'navy'           => '#1a2744',
			'navy_dark'      => '#111c36',
			'secondary'      => '#226053',
			'secondary_dark' => '#1a4a3e',
			'live'           => '#e03030',
			'page_bg'        => '#e9e8e7',
			'surface_bg'     => '#f5f5f4',
			'card_bg'        => '#ffffff',
			'border_color'   => '#e0ddd9',
			'text_primary'   => '#1a1a1a',
			'text_secondary' => '#555555',
			'badge_bg'       => '#1a2744',
			'badge_text'     => '#ffffff',
			'hero_tint'      => '#0a0a0a',
			'player_bg'      => '#000000',
			'watch_bg'       => '#0f1117',
			'watch_surface'  => '#1c2333',
			'watch_footer'   => '#13171f',
			'watch_panel'    => '#243044',
			'gray_700'       => '#374151',
			'gray_500'       => '#6b7280',
		);
	}

	/**
	 * Token keys used in the palette UI and CSS variables.
	 *
	 * @return list<string>
	 */
	public static function get_token_keys(): array {
		return array_keys( self::TOKENS );
	}

	/**
	 * Tokens grouped by UI category for the Design tab color panel.
	 *
	 * @return array<string, array{label: string, keys: list<string>}>
	 */
	public static function get_token_groups(): array {
		return array(
			'accent'     => array(
				'label' => __( 'Accent Colors', 'servantly-sermon-importer' ),
				'keys'  => array( 'gold', 'gold_dark', 'navy', 'navy_dark', 'secondary', 'secondary_dark', 'live' ),
			),
			'surfaces'   => array(
				'label' => __( 'Backgrounds & Surfaces', 'servantly-sermon-importer' ),
				'keys'  => array( 'page_bg', 'surface_bg', 'card_bg', 'border_color' ),
			),
			'typography' => array(
				'label' => __( 'Typography', 'servantly-sermon-importer' ),
				'keys'  => array( 'text_primary', 'text_secondary' ),
			),
			'badges'     => array(
				'label' => __( 'Badges & Tags', 'servantly-sermon-importer' ),
				'keys'  => array( 'badge_bg', 'badge_text' ),
			),
			'overlays'   => array(
				'label' => __( 'Overlays & Media', 'servantly-sermon-importer' ),
				'keys'  => array( 'hero_tint', 'player_bg' ),
			),
			'watch'      => array(
				'label' => __( 'Watch / Live Stream Page', 'servantly-sermon-importer' ),
				'keys'  => array( 'watch_bg', 'watch_surface', 'watch_footer', 'watch_panel', 'gray_700', 'gray_500' ),
			),
		);
	}

	/**
	 * Human labels and CSS variable names per token key.
	 *
	 * @return array<string, array{label: string, var: string}>
	 */
	public static function get_token_definitions(): array {
		return self::TOKENS;
	}

	/**
	 * Allowed preset slugs including "custom".
	 *
	 * @return list<string>
	 */
	public static function get_allowed_preset_slugs(): array {
		return array_merge( array_keys( self::get_presets() ), array( 'custom' ) );
	}

	/**
	 * Resolve merged token hex values for stored options.
	 *
	 * @param array<string, mixed> $opts Plugin options row.
	 * @return array<string, string>
	 */
	public static function resolve_tokens( array $opts ): array {
		$slug = isset( $opts[ self::OPTION_PRESET ] ) ? sanitize_key( (string) $opts[ self::OPTION_PRESET ] ) : self::DEFAULT_PRESET;
		$base = self::mountain_tokens();

		// Apply named-preset values as the base (skipped when slug is 'custom').
		if ( 'custom' !== $slug ) {
			$presets = self::get_presets();
			if ( isset( $presets[ $slug ]['tokens'] ) && is_array( $presets[ $slug ]['tokens'] ) ) {
				$base = array_merge( $base, $presets[ $slug ]['tokens'] );
			}
		}

		// Always apply per-token palette_custom overrides on top of the preset so
		// users can pick a quick-start preset and fine-tune individual tokens without
		// having to switch to the full custom mode.
		$custom = isset( $opts[ self::OPTION_CUSTOM ] ) && is_array( $opts[ self::OPTION_CUSTOM ] ) ? $opts[ self::OPTION_CUSTOM ] : array();
		foreach ( self::TOKENS as $key => $_def ) {
			if ( isset( $custom[ $key ] ) && '' !== $custom[ $key ] ) {
				$c = sanitize_hex_color( (string) $custom[ $key ] );
				if ( $c ) {
					$base[ $key ] = $c;
				}
			}
		}

		return $base;
	}

	/**
	 * Build :root { … } CSS for wp_add_inline_style.
	 *
	 * @param array<string, string> $tokens Resolved hex map.
	 * @return string
	 */
	public static function build_root_css( array $tokens ): string {
		$lines = array( ':root {' );
		foreach ( self::TOKENS as $key => $def ) {
			if ( empty( $tokens[ $key ] ) ) {
				continue;
			}
			$hex = sanitize_hex_color( $tokens[ $key ] );
			if ( ! $hex ) {
				continue;
			}
			$lines[] = "\t" . $def['var'] . ': ' . $hex . ';';
		}
		$lines[] = '}';
		return implode( "\n", $lines );
	}

	/**
	 * Resolved tokens for the current site options.
	 *
	 * @return array<string, string>
	 */
	public static function get_resolved_tokens(): array {
		$opts = get_option( 'servantly_si_options', array() );
		return is_array( $opts ) ? self::resolve_tokens( $opts ) : self::mountain_tokens();
	}
}
