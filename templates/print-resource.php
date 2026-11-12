<?php
/**
 * Printable view of a sermon's notes or transcript drawer.
 *
 * Served by SERVANTLY_SI_Template::maybe_render_print_view() for
 * `?servantly_print=notes|transcript` on a single sermon.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the standalone print page.
 *
 * @param array $data {
 *     Page data.
 *
 *     @type bool   $lines     Add a ruled "My Notes" column beside the content.
 *     @type string $site      Site name.
 *     @type string $label     Resource label, e.g. "Sermon Notes".
 *     @type string $title     Sermon title.
 *     @type string $meta      "Speaker · date · scripture" line.
 *     @type string $permalink Sermon URL.
 *     @type string $content   Raw drawer content (sanitised here with wp_kses_post).
 * }
 */
function servantly_si_render_print_resource( array $data ): void {
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow" />
	<title><?php echo esc_html( $data['label'] . ' – ' . wp_strip_all_tags( $data['title'] ) . ' – ' . $data['site'] ); ?></title>
	<?php wp_print_styles( 'servantlySermonPrint' ); ?>
</head>
<body class="servantly-print<?php echo $data['lines'] ? ' servantly-print--lines' : ''; ?>">
	<div class="servantly-print__toolbar">
		<a class="servantly-print__back" href="<?php echo esc_url( $data['permalink'] ); ?>" data-servantly-back data-close-label="<?php esc_attr_e( '✕ Close', 'servantly-sermon-importer' ); ?>"><?php esc_html_e( '← Back to sermon', 'servantly-sermon-importer' ); ?></a>
		<button type="button" class="servantly-print__button" data-servantly-print>
			<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
			<?php esc_html_e( 'Print or save as PDF', 'servantly-sermon-importer' ); ?>
		</button>
	</div>

	<main class="servantly-print__page">
		<header class="servantly-print__header">
			<h1 class="servantly-print__title"><?php echo esc_html( $data['title'] ); ?></h1>
			<?php if ( '' !== $data['meta'] ) : ?>
				<p class="servantly-print__meta"><?php echo esc_html( $data['meta'] ); ?></p>
			<?php endif; ?>
		</header>

		<div class="servantly-print__sheet">
			<div class="servantly-res-drawer__body servantly-print__body">
				<?php echo wp_kses_post( $data['content'] ); ?>
			</div>
			<?php if ( $data['lines'] ) : ?>
				<aside class="servantly-print__lines" aria-hidden="true">
					<span class="servantly-print__lines-label"><?php esc_html_e( 'My Notes', 'servantly-sermon-importer' ); ?></span>
				</aside>
			<?php endif; ?>
		</div>

		<footer class="servantly-print__footer">
			<?php echo esc_html( implode( ' · ', array_filter( array( $data['label'], $data['site'] ) ) ) ); ?>
			<br /><?php echo esc_html( $data['permalink'] ); ?>
		</footer>
	</main>

	<?php wp_print_scripts( 'servantlySermonPrint' ); ?>
</body>
</html>
	<?php
}
