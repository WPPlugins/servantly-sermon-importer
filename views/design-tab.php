<?php
/**
 * Design tab view — layout pickers and color customization.
 *
 * @package Servantly_Sermon_Importer
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Design tab.
 *
 * @param SERVANTLY_SI_Admin $admin Admin instance.
 */
function servantly_si_render_design_tab( SERVANTLY_SI_Admin $admin ): void {
	$opts           = $admin->get_options();
	$palette_preset = $opts['frontend_palette'] ?? SERVANTLY_SI_Palettes::DEFAULT_PRESET;
	$palette_custom = isset( $opts['palette_custom'] ) && is_array( $opts['palette_custom'] ) ? $opts['palette_custom'] : array();
	$resolved       = SERVANTLY_SI_Palettes::get_resolved_tokens();
	$presets        = SERVANTLY_SI_Palettes::get_presets();
	$token_defs     = SERVANTLY_SI_Palettes::get_token_definitions();
	$token_groups   = SERVANTLY_SI_Palettes::get_token_groups();

	$single_layout  = $opts['single_sermon_layout'] ?? 'classic';
	$custom_fonts   = '1' === (string) ( $opts['single_custom_fonts'] ?? '0' );
	$font_heading   = (string) ( $opts['single_font_heading'] ?? '' );
	$font_body      = (string) ( $opts['single_font_body'] ?? '' );
	$hero_layout    = $opts['hero_shortcode_layout'] ?? 'classic';
	$archive_layout = $opts['archive_layout'] ?? 'grid';
	$desc_style     = $opts['description_style'] ?? 'article';
	$nav_style      = in_array( $opts['single_nav_style'] ?? 'none', SERVANTLY_SI_Template::NAV_STYLES, true ) ? $opts['single_nav_style'] : 'none';
	$nav_back_label = (string) ( $opts['single_nav_back_label'] ?? '' );
	$nav_home_label = (string) ( $opts['single_nav_home_label'] ?? '' );
	$nav_show_home  = '0' !== (string) ( $opts['single_nav_show_home'] ?? '1' );
	$nav_page_id    = absint( $opts['single_nav_archive_page'] ?? 0 );

	?>
<style>
/* ── Design tab styles ──────────────────────────────────────────────────────── */
.servantly-design-wrap { max-width: 980px; }
.servantly-design-wrap h2 { margin: 28px 0 6px; }
.servantly-design-wrap .description { margin: 0 0 20px; color: #555; }

/* Layout cards */
.servantly-layout-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
	gap: 14px;
	margin: 0 0 32px;
}
.servantly-layout-card {
	position: relative;
	border: 2px solid #ddd;
	border-radius: 10px;
	padding: 0;
	background: #fff;
	cursor: pointer;
	transition: border-color .18s, box-shadow .18s;
	overflow: hidden;
}
.servantly-layout-card:hover {
	border-color: #999;
	box-shadow: 0 4px 16px rgba(0,0,0,.1);
}
.servantly-layout-card input[type="radio"] {
	position: absolute;
	opacity: 0;
	width: 0;
	height: 0;
}
.servantly-layout-card.is-selected {
	border-color: #2271b1;
	box-shadow: 0 0 0 3px rgba(34,113,177,.18);
}
.servantly-layout-card__preview {
	height: 90px;
	background: #f0f0f0;
	display: flex;
	align-items: center;
	justify-content: center;
	font-size: 1.6rem;
	line-height: 1;
}
.servantly-layout-card__meta {
	padding: 10px 12px 12px;
}
.servantly-layout-card__name {
	font-size: .88rem;
	font-weight: 700;
	color: #1a1a1a;
	margin: 0 0 2px;
}
.servantly-layout-card__desc {
	font-size: .75rem;
	color: #666;
	line-height: 1.35;
	margin: 0;
}
.servantly-layout-card.is-selected .servantly-layout-card__name {
	color: #2271b1;
}
.servantly-layout-card.is-selected::after {
	content: '✓';
	position: absolute;
	top: 7px;
	right: 10px;
	background: #2271b1;
	color: #fff;
	border-radius: 50%;
	width: 20px;
	height: 20px;
	font-size: .72rem;
	font-weight: 700;
	display: flex;
	align-items: center;
	justify-content: center;
}

/* Palette preset cards */
.servantly-palette-grid {
	display: flex;
	flex-wrap: wrap;
	gap: 10px;
	margin: 0 0 28px;
}
.servantly-palette-swatch {
	position: relative;
	border: 2px solid #ddd;
	border-radius: 8px;
	padding: 10px 16px 10px 10px;
	background: #fff;
	cursor: pointer;
	display: flex;
	align-items: center;
	gap: 10px;
	min-width: 140px;
	transition: border-color .15s;
}
.servantly-palette-swatch:hover { border-color: #999; }
.servantly-palette-swatch input[type="radio"] {
	position: absolute;
	opacity: 0;
	width: 0;
	height: 0;
}
.servantly-palette-swatch.is-selected { border-color: #2271b1; }
.servantly-palette-swatch__dots {
	display: flex;
	gap: 4px;
	flex-shrink: 0;
}
.servantly-palette-swatch__dot {
	width: 14px;
	height: 14px;
	border-radius: 50%;
	border: 1px solid rgba(0,0,0,.12);
}
.servantly-palette-swatch__label {
	font-size: .82rem;
	font-weight: 600;
	color: #1a1a1a;
	white-space: nowrap;
}
.servantly-palette-swatch.is-selected .servantly-palette-swatch__label { color: #2271b1; }

/* Color tokens panel */
.servantly-token-group {
	margin: 0 0 28px;
	border: 1px solid #e0e0e0;
	border-radius: 8px;
	overflow: hidden;
}
.servantly-token-group__heading {
	background: #f8f8f8;
	padding: 10px 16px;
	font-size: .85rem;
	font-weight: 700;
	color: #333;
	text-transform: uppercase;
	letter-spacing: .06em;
	border-bottom: 1px solid #e0e0e0;
	margin: 0;
}
.servantly-token-row {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 9px 16px;
	border-bottom: 1px solid #f0f0f0;
}
.servantly-token-row:last-child { border-bottom: none; }
.servantly-token-row__swatch {
	width: 28px;
	height: 28px;
	border-radius: 5px;
	border: 1px solid rgba(0,0,0,.15);
	flex-shrink: 0;
	cursor: pointer;
	position: relative;
	overflow: hidden;
}
.servantly-token-row__swatch input[type="color"] {
	position: absolute;
	inset: -2px;
	width: calc(100% + 4px);
	height: calc(100% + 4px);
	border: none;
	padding: 0;
	cursor: pointer;
	opacity: 0;
}
.servantly-token-row__color-preview {
	position: absolute;
	inset: 0;
	pointer-events: none;
}
.servantly-token-row__label {
	flex: 1;
	font-size: .88rem;
	color: #333;
}
.servantly-token-row__hex {
	font-family: monospace;
	font-size: .8rem;
	color: #555;
	background: #f4f4f4;
	border: 1px solid #e0e0e0;
	border-radius: 4px;
	padding: 3px 7px;
	width: 82px;
	text-align: center;
}
.servantly-token-row__reset {
	background: none;
	border: none;
	cursor: pointer;
	color: #aaa;
	font-size: .8rem;
	padding: 2px 4px;
	border-radius: 4px;
	line-height: 1;
	transition: color .15s, background .15s;
	flex-shrink: 0;
}
.servantly-token-row__reset:hover { color: #c22; background: #fff0f0; }
.servantly-token-row__reset[disabled] { opacity: .3; cursor: default; }

.servantly-design-section-divider {
	border: none;
	border-top: 1px solid #e8e8e8;
	margin: 36px 0 28px;
}

.servantly-design-note {
	background: #f0f6fc;
	border-left: 3px solid #2271b1;
	padding: 10px 16px;
	font-size: .88rem;
	color: #1a1a1a;
	border-radius: 0 6px 6px 0;
	margin: 0 0 24px;
}
</style>

<div class="servantly-design-wrap">

<form method="post" action="options.php" id="servantly-design-form">
	<?php settings_fields( 'servantly_si_settings' ); ?>
	<input type="hidden" name="servantly_si_options[_design_tab_save]" value="1">

	<!-- ── Layouts ─────────────────────────────────────────────────────── -->
	<h2><?php esc_html_e( 'Layouts', 'servantly-sermon-importer' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Choose how each sermon surface is presented. All layouts are fully responsive and use your color tokens below.', 'servantly-sermon-importer' ); ?></p>

	<h3><?php esc_html_e( 'Single Sermon Page', 'servantly-sermon-importer' ); ?></h3>
	<div class="servantly-layout-grid" data-field="single_sermon_layout">
		<?php
		$single_layouts = array(
			'classic'   => array(
				'name'    => __( 'Classic', 'servantly-sermon-importer' ),
				'desc'    => __( 'Centered content column with tinted page background. Clean and versatile.', 'servantly-sermon-importer' ),
				'preview' => '🏛️',
			),
			'hero'      => array(
				'name'    => __( 'Hero', 'servantly-sermon-importer' ),
				'desc'    => __( 'Full-bleed thumbnail header with overlaid title, then content below.', 'servantly-sermon-importer' ),
				'preview' => '🖼️',
			),
			'minimal'   => array(
				'name'    => __( 'Minimal', 'servantly-sermon-importer' ),
				'desc'    => __( 'White card centered on a light background. Stripe-style clean aesthetic.', 'servantly-sermon-importer' ),
				'preview' => '◻️',
			),
			'sidebar'   => array(
				'name'    => __( 'Sidebar', 'servantly-sermon-importer' ),
				'desc'    => __( 'Two-column: video on the left, meta and description on the right.', 'servantly-sermon-importer' ),
				'preview' => '⬛',
			),
			'editorial' => array(
				'name'    => __( 'Editorial', 'servantly-sermon-importer' ),
				'desc'    => __( 'Clean single column. Large title, video, buttons, then the description as readable sections. Tags at the bottom.', 'servantly-sermon-importer' ),
				'preview' => '📖',
			),
			'showcase'  => array(
				'name'    => __( 'Showcase', 'servantly-sermon-importer' ),
				'desc'    => __( 'Bold header band in your accent color, the video overlapping it, and a two-column layout with an "At a Glance" sidebar. Stacks on phones.', 'servantly-sermon-importer' ),
				'preview' => '🎞️',
			),
		);
		foreach ( $single_layouts as $slug => $info ) :
			$is_selected = $single_layout === $slug;
			?>
		<label class="servantly-layout-card <?php echo $is_selected ? 'is-selected' : ''; ?>" data-slug="<?php echo esc_attr( $slug ); ?>">
			<input type="radio" name="servantly_si_options[single_sermon_layout]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_selected ); ?>>
			<div class="servantly-layout-card__preview"><?php echo esc_html( $info['preview'] ); ?></div>
			<div class="servantly-layout-card__meta">
				<p class="servantly-layout-card__name"><?php echo esc_html( $info['name'] ); ?></p>
				<p class="servantly-layout-card__desc"><?php echo esc_html( $info['desc'] ); ?></p>
			</div>
		</label>
		<?php endforeach; ?>
	</div>

	<h4 style="margin:0 0 6px;"><?php esc_html_e( 'Fonts (Editorial and Showcase)', 'servantly-sermon-importer' ); ?></h4>
	<p class="description" style="margin-bottom:10px;"><?php esc_html_e( 'By default these layouts use your theme\'s fonts: titles and section headings use the theme\'s heading font, everything else uses its body font.', 'servantly-sermon-importer' ); ?></p>
	<label style="display:block;margin:0 0 12px;">
		<input type="checkbox" name="servantly_si_options[single_custom_fonts]" value="1" <?php checked( $custom_fonts ); ?>>
		<?php esc_html_e( 'Use custom fonts instead of the theme\'s fonts', 'servantly-sermon-importer' ); ?>
	</label>
	<table class="form-table" role="presentation" style="margin:0 0 8px;">
		<tr>
			<th scope="row"><label for="servantly-font-heading"><?php esc_html_e( 'Heading font', 'servantly-sermon-importer' ); ?></label></th>
			<td><input type="text" class="regular-text" id="servantly-font-heading" name="servantly_si_options[single_font_heading]" value="<?php echo esc_attr( $font_heading ); ?>" placeholder="&quot;Playfair Display&quot;, Georgia, serif"></td>
		</tr>
		<tr>
			<th scope="row"><label for="servantly-font-body"><?php esc_html_e( 'Body font', 'servantly-sermon-importer' ); ?></label></th>
			<td><input type="text" class="regular-text" id="servantly-font-body" name="servantly_si_options[single_font_body]" value="<?php echo esc_attr( $font_body ); ?>" placeholder="Inter, Arial, sans-serif"></td>
		</tr>
	</table>
	<p class="description" style="margin-bottom:32px;">
		<?php
		printf(
			/* translators: 1: --servantly-font-heading, 2: --servantly-font-body */
			esc_html__( 'Applies only when the box above is checked. Enter a CSS font stack; the font must already be loaded by your theme or another plugin. Leave a field blank to set %1$s or %2$s in your own CSS instead.', 'servantly-sermon-importer' ),
			'<code>--servantly-font-heading</code>',
			'<code>--servantly-font-body</code>'
		);
		?>
	</p>

	<h4 style="margin:0 0 6px;"><?php esc_html_e( 'Page navigation', 'servantly-sermon-importer' ); ?></h4>
	<p class="description" style="margin-bottom:10px;"><?php esc_html_e( 'Shows a way back to your sermons above the title on every sermon page, in every layout. Phones always see the short back-link form.', 'servantly-sermon-importer' ); ?></p>
	<fieldset style="margin:0 0 12px;">
		<legend class="screen-reader-text"><?php esc_html_e( 'Page navigation', 'servantly-sermon-importer' ); ?></legend>
		<?php
		$nav_choices = array(
			'none'       => __( 'None', 'servantly-sermon-importer' ),
			'back'       => __( 'Back button ("← All Sermons")', 'servantly-sermon-importer' ),
			'breadcrumb' => __( 'Breadcrumb ("Home › Sermons › 2 Timothy › Title")', 'servantly-sermon-importer' ),
		);
		foreach ( $nav_choices as $slug => $label ) :
			?>
		<label style="display:block;margin:0 0 6px;">
			<input type="radio" name="servantly_si_options[single_nav_style]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $nav_style, $slug ); ?>>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php endforeach; ?>
	</fieldset>
	<table class="form-table" role="presentation" style="margin:0 0 32px;">
		<tr>
			<th scope="row"><label for="servantly-nav-back-label"><?php esc_html_e( 'Back button text', 'servantly-sermon-importer' ); ?></label></th>
			<td><input type="text" class="regular-text" id="servantly-nav-back-label" name="servantly_si_options[single_nav_back_label]" value="<?php echo esc_attr( $nav_back_label ); ?>" placeholder="<?php esc_attr_e( 'All Sermons', 'servantly-sermon-importer' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="servantly-nav-home-label"><?php esc_html_e( 'First breadcrumb item', 'servantly-sermon-importer' ); ?></label></th>
			<td>
				<input type="text" class="regular-text" id="servantly-nav-home-label" name="servantly_si_options[single_nav_home_label]" value="<?php echo esc_attr( $nav_home_label ); ?>" placeholder="<?php esc_attr_e( 'Home', 'servantly-sermon-importer' ); ?>">
				<label style="display:block;margin-top:8px;">
					<input type="checkbox" name="servantly_si_options[single_nav_show_home]" value="1" <?php checked( $nav_show_home ); ?>>
					<?php esc_html_e( 'Start the breadcrumb with the home page', 'servantly-sermon-importer' ); ?>
				</label>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="servantly-nav-archive-page"><?php esc_html_e( 'Sermons page', 'servantly-sermon-importer' ); ?></label></th>
			<td>
				<?php
				wp_dropdown_pages(
					array(
						'name'              => 'servantly_si_options[single_nav_archive_page]',
						'id'                => 'servantly-nav-archive-page',
						'selected'          => (int) $nav_page_id,
						'show_option_none'  => esc_html__( '— Detect automatically —', 'servantly-sermon-importer' ),
						'option_none_value' => '0',
					)
				);
				$nav_auto = SERVANTLY_SI_Template::nav_archive_target( array( 'single_nav_archive_page' => 0 ) );
				?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: URL the back button and "Sermons" breadcrumb currently link to. */
						esc_html__( 'Where "Sermons" and the back button link to. Detect automatically uses the first published page with the Sermon Archive template, or else the Sermons category: %s', 'servantly-sermon-importer' ),
						'<code>' . esc_html( $nav_auto['url'] ) . '</code>'
					);
					?>
				</p>
			</td>
		</tr>
	</table>

	<h3><?php esc_html_e( 'Homepage Hero Shortcode', 'servantly-sermon-importer' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Controls the [servantly_latest_sermon] hero block on your homepage.', 'servantly-sermon-importer' ); ?></p>
	<div class="servantly-layout-grid" data-field="hero_shortcode_layout">
		<?php
		$hero_layouts = array(
			'classic'   => array(
				'name'    => __( 'Classic', 'servantly-sermon-importer' ),
				'desc'    => __( 'Thumbnail background with gradient and right-aligned content.', 'servantly-sermon-importer' ),
				'preview' => '🌅',
			),
			'split'     => array(
				'name'    => __( 'Split', 'servantly-sermon-importer' ),
				'desc'    => __( '50/50 layout: thumbnail left, text right. Great for widescreen homepages.', 'servantly-sermon-importer' ),
				'preview' => '⬜',
			),
			'cinematic' => array(
				'name'    => __( 'Cinematic', 'servantly-sermon-importer' ),
				'desc'    => __( 'Tall full-bleed dark background with bold centered title.', 'servantly-sermon-importer' ),
				'preview' => '🎬',
			),
			'minimal'   => array(
				'name'    => __( 'Minimal', 'servantly-sermon-importer' ),
				'desc'    => __( 'Light card with thumbnail inset. Subtle and content-first.', 'servantly-sermon-importer' ),
				'preview' => '📄',
			),
		);
		foreach ( $hero_layouts as $slug => $info ) :
			$is_selected = $hero_layout === $slug;
			?>
		<label class="servantly-layout-card <?php echo $is_selected ? 'is-selected' : ''; ?>" data-slug="<?php echo esc_attr( $slug ); ?>">
			<input type="radio" name="servantly_si_options[hero_shortcode_layout]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_selected ); ?>>
			<div class="servantly-layout-card__preview"><?php echo esc_html( $info['preview'] ); ?></div>
			<div class="servantly-layout-card__meta">
				<p class="servantly-layout-card__name"><?php echo esc_html( $info['name'] ); ?></p>
				<p class="servantly-layout-card__desc"><?php echo esc_html( $info['desc'] ); ?></p>
			</div>
		</label>
		<?php endforeach; ?>
	</div>

	<h3><?php esc_html_e( 'Sermon Archive Page', 'servantly-sermon-importer' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Controls the layout of the full sermon library.', 'servantly-sermon-importer' ); ?></p>
	<div class="servantly-layout-grid" data-field="archive_layout">
		<?php
		$archive_layouts = array(
			'grid'     => array(
				'name'    => __( 'Grid', 'servantly-sermon-importer' ),
				'desc'    => __( 'Uniform card grid. Clean and easy to browse.', 'servantly-sermon-importer' ),
				'preview' => '▦',
			),
			'magazine' => array(
				'name'    => __( 'Magazine', 'servantly-sermon-importer' ),
				'desc'    => __( 'Featured large card + smaller recent grid. Editorial and eye-catching.', 'servantly-sermon-importer' ),
				'preview' => '📰',
			),
			'list'     => array(
				'name'    => __( 'List', 'servantly-sermon-importer' ),
				'desc'    => __( 'Horizontal rows with thumbnail, title, and meta. Compact and text-heavy.', 'servantly-sermon-importer' ),
				'preview' => '☰',
			),
		);
		foreach ( $archive_layouts as $slug => $info ) :
			$is_selected = $archive_layout === $slug;
			?>
		<label class="servantly-layout-card <?php echo $is_selected ? 'is-selected' : ''; ?>" data-slug="<?php echo esc_attr( $slug ); ?>">
			<input type="radio" name="servantly_si_options[archive_layout]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_selected ); ?>>
			<div class="servantly-layout-card__preview"><?php echo esc_html( $info['preview'] ); ?></div>
			<div class="servantly-layout-card__meta">
				<p class="servantly-layout-card__name"><?php echo esc_html( $info['name'] ); ?></p>
				<p class="servantly-layout-card__desc"><?php echo esc_html( $info['desc'] ); ?></p>
			</div>
		</label>
		<?php endforeach; ?>
	</div>

	<h3><?php esc_html_e( 'Sermon Description Style', 'servantly-sermon-importer' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Choose how the sermon description / notes are displayed below the video. All styles support both plain text and structured HTML using the helper classes documented below.', 'servantly-sermon-importer' ); ?></p>
	<div class="servantly-layout-grid" data-field="description_style">
		<?php
		$desc_styles = array(
			'classic' => array(
				'name'    => __( 'Classic', 'servantly-sermon-importer' ),
				'desc'    => __( 'Subtle left-border box with tinted background. Clean and unobtrusive.', 'servantly-sermon-importer' ),
				'preview' => '▐',
			),
			'article' => array(
				'name'    => __( 'Article', 'servantly-sermon-importer' ),
				'desc'    => __( 'Editorial typography with decorative section labels, takeaway cards, and animated reveal. Recommended.', 'servantly-sermon-importer' ),
				'preview' => '✦',
			),
			'summary' => array(
				'name'    => __( 'Summary', 'servantly-sermon-importer' ),
				'desc'    => __( 'Elevated card with soft shadow, fade-in animation, and generous whitespace.', 'servantly-sermon-importer' ),
				'preview' => '◈',
			),
			'minimal' => array(
				'name'    => __( 'Minimal', 'servantly-sermon-importer' ),
				'desc'    => __( 'Clean inline typography. No box, no background. Lets the content breathe.', 'servantly-sermon-importer' ),
				'preview' => '≡',
			),
			'cards'   => array(
				'name'    => __( 'Cards', 'servantly-sermon-importer' ),
				'desc'    => __( 'Accent-tinted card with bold top rule. Great for key takeaways or highlights.', 'servantly-sermon-importer' ),
				'preview' => '◧',
			),
		);
		foreach ( $desc_styles as $slug => $info ) :
			$is_selected = $desc_style === $slug;
			?>
		<label class="servantly-layout-card <?php echo $is_selected ? 'is-selected' : ''; ?>" data-slug="<?php echo esc_attr( $slug ); ?>">
			<input type="radio" name="servantly_si_options[description_style]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_selected ); ?>>
			<div class="servantly-layout-card__preview"><?php echo esc_html( $info['preview'] ); ?></div>
			<div class="servantly-layout-card__meta">
				<p class="servantly-layout-card__name"><?php echo esc_html( $info['name'] ); ?></p>
				<p class="servantly-layout-card__desc"><?php echo esc_html( $info['desc'] ); ?></p>
			</div>
		</label>
		<?php endforeach; ?>
	</div>

	<details class="servantly-design-note" style="margin-top:-8px;cursor:pointer;">
		<summary style="font-weight:700;list-style:none;display:flex;align-items:center;gap:6px;">
			<span style="font-size:1.1em;">&#9654;</span>
			<?php esc_html_e( 'How to format description HTML — click to expand', 'servantly-sermon-importer' ); ?>
		</summary>
		<div style="margin-top:14px;line-height:1.7;font-size:.88rem;">
			<p style="margin:0 0 12px;">
				<?php esc_html_e( 'Paste the following HTML template into any sermon\'s Description field (Manage Sermons → Desc row). Replace the placeholder text with your own content. All colors follow your active palette automatically.', 'servantly-sermon-importer' ); ?>
			</p>

		<textarea
				readonly
				rows="60"
				style="width:100%;font-family:monospace;font-size:.78rem;padding:12px;border:1px solid #ddd;border-radius:6px;background:#f8f8f8;resize:vertical;color:#333;"
			><span class="servantly-desc__eyebrow">Sermon Study Guide</span>
<span class="servantly-desc__church">Your Church Name</span>

<span class="servantly-desc__section-label">Summary</span>
<p>Enter your summary paragraph here. This is where the main overview of the sermon goes.</p>

<span class="servantly-desc__section-label">Key Passages</span>
<div class="servantly-desc__quote">
	<p>"Your scripture quote text goes here."</p>
	<span class="servantly-desc__quote-ref">Book Chapter:Verse (Translation)</span>
</div>
<div class="servantly-desc__quote">
	<p>"A second scripture quote goes here."</p>
	<span class="servantly-desc__quote-ref">Book Chapter:Verse (Translation)</span>
</div>

<span class="servantly-desc__section-label">Scripture References</span>
<p class="servantly-desc__bullets">
	Romans 8:28 (primary text)<br>
	John 3:16 (referenced in introduction)<br>
	Psalm 139:1-2 (mentioned in closing)
</p>

<span class="servantly-desc__section-label">Main Themes</span>
<div class="servantly-desc__themes">
	<div class="servantly-desc__theme-item">
	<span class="servantly-desc__theme-num">1</span>
	<div><strong>First Theme Title</strong><br><span>Brief description of this theme from the sermon.</span></div>
	</div>
	<div class="servantly-desc__theme-item">
	<span class="servantly-desc__theme-num">2</span>
	<div><strong>Second Theme Title</strong><br><span>Brief description of this theme from the sermon.</span></div>
	</div>
	<div class="servantly-desc__theme-item">
	<span class="servantly-desc__theme-num">3</span>
	<div><strong>Third Theme Title</strong><br><span>Brief description of this theme from the sermon.</span></div>
	</div>
</div>

<span class="servantly-desc__section-label">Discussion Questions</span>
<div class="servantly-desc__questions">
	<div class="servantly-desc__question">
	<span class="servantly-desc__question-num">1</span>
	<div>Your first discussion question goes here?
		<span class="servantly-desc__question-ref">Book 1:1 · Book 2:2</span>
	</div>
	</div>
	<div class="servantly-desc__question">
	<span class="servantly-desc__question-num">2</span>
	<div>Your second discussion question goes here?</div>
	</div>
	<div class="servantly-desc__question">
	<span class="servantly-desc__question-num">3</span>
	<div>Your third discussion question goes here?</div>
	</div>
</div>

<span class="servantly-desc__section-label">Key Takeaways</span>
<div class="servantly-desc__takeaways">
	<div class="servantly-desc__takeaway">
	<span class="servantly-desc__check">&#10003;</span>
	<span>First key takeaway from the sermon.</span>
	</div>
	<div class="servantly-desc__takeaway">
	<span class="servantly-desc__check">&#10003;</span>
	<span>Second key takeaway from the sermon.</span>
	</div>
	<div class="servantly-desc__takeaway">
	<span class="servantly-desc__check">&#10003;</span>
	<span>Third key takeaway from the sermon.</span>
	</div>
</div>

<span class="servantly-desc__section-label">This Week</span>
<div class="servantly-desc__week-grid">
	<div class="servantly-desc__week-card">
	<span class="servantly-desc__week-card-label">Scripture Reading</span>
	<p>Read [passage] each day this week, paying attention to [focus area].</p>
	</div>
	<div class="servantly-desc__week-card">
	<span class="servantly-desc__week-card-label">Personal Reflection</span>
	<p>What is one thing from this sermon that you want to apply to your life this week?</p>
	</div>
</div></textarea>

			<p style="margin:14px 0 8px;font-weight:700;"><?php esc_html_e( 'Available classes:', 'servantly-sermon-importer' ); ?></p>
			<table style="width:100%;border-collapse:collapse;font-size:.82rem;">
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__eyebrow</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Small uppercase label above the title (e.g. "Sermon Study Guide")', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__church</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Muted church name / subtitle line below the eyebrow', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__section-label</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Section heading with gold accent rule — place before each content block', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__quote / __quote-ref</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Scripture quote block with left accent border. __quote-ref for the citation line.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__bullets</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Styled body text paragraph — consistent line-height and color', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__themes / __theme-item / __theme-num</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Numbered theme list. __theme-num is the gold circle badge. Wrap content in a <div>.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__questions / __question / __question-num / __question-ref</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Discussion question cards. __question-num is the outlined circle. __question-ref for scripture references below the question.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__takeaways / __takeaway / __check</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Takeaway card list with hover effects. __check is the accent checkmark.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__week-grid / __week-card / __week-card-label</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Two-column action grid (Scripture Reading / Reflection). Stacks to one column on mobile.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr>
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__highlight</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Inline accent highlight around a key phrase.', 'servantly-sermon-importer' ); ?></td>
				</tr>
			</table>

			<p style="margin:14px 0 0;color:#666;font-size:.82rem;">
				<?php esc_html_e( 'Tip: All ccla-* classes are supported as backward-compatible aliases — existing descriptions do not need to be rewritten.', 'servantly-sermon-importer' ); ?>
			</p>

			<h4 style="margin:24px 0 8px;font-size:.95rem;"><?php esc_html_e( 'Structured descriptions (optional)', 'servantly-sermon-importer' ); ?></h4>
			<p style="margin:0 0 10px;">
				<?php esc_html_e( 'Any description works in every layout, including plain text. Descriptions marked up with the section classes below get enhanced styling in the Editorial and Showcase layouts: large section headings, a lead paragraph, a takeaways card, numbered theme cards and a scripture references list. In the Showcase layout, the scripture references section is moved out of the description into the sidebar.', 'servantly-sermon-importer' ); ?>
			</p>
			<p style="margin:0 0 10px;">
				<?php esc_html_e( 'Write the description on a single line, with no line breaks between tags. Line breaks in plain-text descriptions still become <br> tags; in HTML descriptions they are left alone.', 'servantly-sermon-importer' ); ?>
			</p>
			<textarea
				readonly
				rows="8"
				style="width:100%;font-family:monospace;font-size:.78rem;padding:12px;border:1px solid #ddd;border-radius:6px;background:#f8f8f8;resize:vertical;color:#333;"
			><div class="servantly-desc__summary"><section class="servantly-desc__sec servantly-desc__sec--summary"><h2 class="servantly-desc__section-label">Summary</h2><p class="servantly-desc__lead">…</p></section><section class="servantly-desc__sec servantly-desc__sec--takeaways"><h2 class="servantly-desc__section-label">Key Takeaways</h2><ul class="servantly-desc__takeaways"><li class="servantly-desc__takeaway"><span class="servantly-desc__check" aria-hidden="true">&#10003;</span><span>…</span></li></ul></section><section class="servantly-desc__sec servantly-desc__sec--themes"><h2 class="servantly-desc__section-label">Main Themes</h2><ol class="servantly-desc__themes"><li><h3 class="servantly-desc__theme-title">…</h3><p class="servantly-desc__theme-text">…</p></li></ol></section><section class="servantly-desc__sec servantly-desc__sec--refs"><h2 class="servantly-desc__section-label">Scripture References</h2><ul class="servantly-desc__refs"><li class="servantly-desc__ref"><span class="servantly-desc__ref-verse">John 3:16</span><span class="servantly-desc__ref-note">…</span></li></ul></section></div></textarea>

			<table style="width:100%;border-collapse:collapse;font-size:.82rem;margin-top:12px;">
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">section.servantly-desc__sec</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'One section of the description, with an h2.servantly-desc__section-label heading. Add a modifier: --summary, --takeaways, --themes or --refs.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">.servantly-desc__lead</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Larger opening paragraph.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">ul.servantly-desc__takeaways</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Takeaways as list items (li.servantly-desc__takeaway) with a .servantly-desc__check icon.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr style="border-bottom:1px solid #e0e0e0;">
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">ol.servantly-desc__themes</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Numbered theme cards. Each li holds an h3.servantly-desc__theme-title and a p.servantly-desc__theme-text.', 'servantly-sermon-importer' ); ?></td>
				</tr>
				<tr>
					<td style="padding:6px 10px 6px 0;font-family:monospace;white-space:nowrap;color:#2271b1;">ul.servantly-desc__refs</td>
					<td style="padding:6px 0;"><?php esc_html_e( 'Scripture references. Each li.servantly-desc__ref holds a .servantly-desc__ref-verse and a .servantly-desc__ref-note.', 'servantly-sermon-importer' ); ?></td>
				</tr>
			</table>

			<p style="margin:14px 0 0;color:#666;font-size:.82rem;">
				<?php esc_html_e( 'The ccla-* equivalents (ccla-sec, ccla-sec--refs, ccla-lead, ccla-takeaways, ccla-themes, ccla-theme-title, ccla-refs, ccla-ref, …) are accepted as backward-compatible aliases.', 'servantly-sermon-importer' ); ?>
			</p>
		</div>
	</details>

	<hr class="servantly-design-section-divider">

	<!-- ── Color Palette ───────────────────────────────────────────────── -->
	<h2><?php esc_html_e( 'Color Palette', 'servantly-sermon-importer' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Pick a preset to quickly apply a coordinated palette, then fine-tune any individual color below. Individual overrides are applied on top of the selected preset.', 'servantly-sermon-importer' ); ?></p>

	<div class="servantly-palette-grid">
		<?php
		foreach ( $presets as $slug => $preset ) :
			$preset_tokens = $preset['tokens'];
			$is_active     = $palette_preset === $slug;
			?>
		<label class="servantly-palette-swatch <?php echo $is_active ? 'is-selected' : ''; ?>" data-preset="<?php echo esc_attr( $slug ); ?>">
			<input type="radio" name="servantly_si_options[frontend_palette]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $is_active ); ?>>
			<div class="servantly-palette-swatch__dots">
				<span class="servantly-palette-swatch__dot" style="background:<?php echo esc_attr( $preset_tokens['gold'] ?? '#ccc' ); ?>"></span>
				<span class="servantly-palette-swatch__dot" style="background:<?php echo esc_attr( $preset_tokens['navy'] ?? '#222' ); ?>"></span>
				<span class="servantly-palette-swatch__dot" style="background:<?php echo esc_attr( $preset_tokens['secondary'] ?? '#444' ); ?>"></span>
			</div>
			<span class="servantly-palette-swatch__label"><?php echo esc_html( $preset['label'] ); ?></span>
		</label>
		<?php endforeach; ?>
	</div>

	<div class="servantly-design-note">
		<?php esc_html_e( "Individual overrides below are applied on top of the selected preset. Leave a field blank to use the preset's default. Click a color swatch to open the color picker.", 'servantly-sermon-importer' ); ?>
	</div>

	<?php
	foreach ( $token_groups as $group_id => $group ) :
		$group_keys = $group['keys'];
		?>
	<div class="servantly-token-group">
		<h4 class="servantly-token-group__heading"><?php echo esc_html( $group['label'] ); ?></h4>
		<?php
		foreach ( $group_keys as $key ) :
			if ( ! isset( $token_defs[ $key ] ) ) {
				continue;
			}
			$def          = $token_defs[ $key ];
			$current      = $resolved[ $key ] ?? '#ffffff';
			$override     = $palette_custom[ $key ] ?? '';
			$has_override = '' !== $override;
			?>
		<div class="servantly-token-row" data-token="<?php echo esc_attr( $key ); ?>">
			<div class="servantly-token-row__swatch" style="background:<?php echo esc_attr( $current ); ?>;">
				<div class="servantly-token-row__color-preview" style="background:<?php echo esc_attr( $current ); ?>;"></div>
				<input
					type="color"
					class="servantly-color-input"
					name="servantly_si_options[palette_custom][<?php echo esc_attr( $key ); ?>]"
					value="<?php echo esc_attr( $has_override ? $override : $current ); ?>"
					data-token="<?php echo esc_attr( $key ); ?>"
					data-default="<?php echo esc_attr( $current ); ?>"
				>
			</div>
			<label class="servantly-token-row__label" for="servantly-color-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $def['label'] ); ?></label>
			<span class="servantly-token-row__hex" data-hex-for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( strtolower( $current ) ); ?></span>
			<button
				type="button"
				class="servantly-token-row__reset"
				data-token="<?php echo esc_attr( $key ); ?>"
				data-preset-value="<?php echo esc_attr( $current ); ?>"
				<?php disabled( ! $has_override ); ?>
				title="<?php esc_attr_e( 'Reset to preset default', 'servantly-sermon-importer' ); ?>"
			>↺</button>
		</div>
		<?php endforeach; ?>
	</div>
	<?php endforeach; ?>

	<?php submit_button( __( 'Save Design Settings', 'servantly-sermon-importer' ) ); ?>
</form>

</div>

<script>
(function () {
	// Layout card radio toggle.
	document.querySelectorAll( '.servantly-layout-card' ).forEach( function ( card ) {
		var radio = card.querySelector( 'input[type="radio"]' );
		if ( ! radio ) return;
		function updateCards() {
			var grid = card.closest( '.servantly-layout-grid' );
			if ( ! grid ) return;
			grid.querySelectorAll( '.servantly-layout-card' ).forEach( function ( c ) {
				c.classList.toggle( 'is-selected', c.querySelector( 'input[type="radio"]' ).checked );
			} );
		}
		radio.addEventListener( 'change', updateCards );
		card.addEventListener( 'click', function () {
			radio.checked = true;
			radio.dispatchEvent( new Event( 'change' ) );
		} );
	} );

	// Palette preset radio toggle.
	document.querySelectorAll( '.servantly-palette-swatch' ).forEach( function ( swatch ) {
		var radio = swatch.querySelector( 'input[type="radio"]' );
		if ( ! radio ) return;
		radio.addEventListener( 'change', function () {
			document.querySelectorAll( '.servantly-palette-swatch' ).forEach( function ( s ) {
				s.classList.toggle( 'is-selected', s.querySelector( 'input[type="radio"]' ).checked );
			} );
		} );
		swatch.addEventListener( 'click', function () {
			radio.checked = true;
			radio.dispatchEvent( new Event( 'change' ) );
		} );
	} );

	// Color picker: sync swatch preview and hex display.
	document.querySelectorAll( '.servantly-color-input' ).forEach( function ( input ) {
		var row    = input.closest( '.servantly-token-row' );
		var swatch = row ? row.querySelector( '.servantly-token-row__swatch' ) : null;
		var preview = row ? row.querySelector( '.servantly-token-row__color-preview' ) : null;
		var hexEl  = row ? row.querySelector( '.servantly-token-row__hex' ) : null;
		var reset  = row ? row.querySelector( '.servantly-token-row__reset' ) : null;

		function syncUI( val ) {
			if ( swatch ) swatch.style.background = val;
			if ( preview ) preview.style.background = val;
			if ( hexEl )  hexEl.textContent = val.toLowerCase();
			if ( reset )  reset.disabled = false;
		}

		input.addEventListener( 'input', function () { syncUI( input.value ); } );

		// Clicking the swatch area opens the hidden color input.
		if ( swatch ) {
			swatch.addEventListener( 'click', function ( e ) {
				if ( e.target !== input ) input.click();
			} );
		}

		// Reset button: clear override and restore preset value.
		if ( reset ) {
			reset.addEventListener( 'click', function () {
				var preset = reset.getAttribute( 'data-preset-value' );
				input.value = preset;
				syncUI( preset );
				// Clear the hidden value so the server sees an empty string.
				input.name = input.name; // keep but empty for form; server will treat empty as "no override".
				input.value = '';
				if ( swatch ) swatch.style.background = preset;
				if ( preview ) preview.style.background = preset;
				if ( hexEl ) hexEl.textContent = preset.toLowerCase();
				reset.disabled = true;
			} );
		}
	} );
}());
</script>
	<?php
}
