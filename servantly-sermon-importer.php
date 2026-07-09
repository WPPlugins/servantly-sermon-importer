<?php
/**
 * Plugin bootstrap file.
 *
 * @package Servantly_Sermon_Importer
 *
 * Plugin Name:       Servantly Sermon Archive with YouTube Import and Live Detection
 * Plugin URI:        https://servantly.org
 * Description:       Pulls videos from the YouTube channel you connect (any church or ministry) and imports them as standard WordPress posts in the Sermons category, with custom taxonomies compatible with Search & Filter.
 * Version:           2.1.12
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

define( 'SERVANTLY_SI_VERSION', '2.1.12' );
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

// Clear cron event on plugin deactivation.
register_deactivation_hook( SERVANTLY_SI_FILE, array( 'SERVANTLY_SI_Scheduler', 'unschedule' ) );

// Optional comment / ping control (Settings → Comments policy).
add_action( 'plugins_loaded', array( 'SERVANTLY_SI_Comments_Policy', 'init' ), 5 );
