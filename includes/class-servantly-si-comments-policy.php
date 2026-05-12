<?php
/**
 * Optional comment / ping disabling (sermon posts only or sitewide).
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers filters based on Settings → Comments policy.
 */
class SERVANTLY_SI_Comments_Policy {

	public const OPTION_KEY = 'servantly_si_options';

	public const POLICY_NONE         = 'none';
	public const POLICY_SERMONS_ONLY = 'sermons_only';
	public const POLICY_SITEWIDE     = 'sitewide';

	/** Category slug used for imported sermons (see importer). */
	private const SERMONS_CATEGORY_SLUG = 'sermons';

	/**
	 * Bootstrap hooks after options are loadable.
	 */
	public static function init(): void {
		$policy = self::current_policy();
		if ( self::POLICY_NONE === $policy ) {
			return;
		}

		if ( self::POLICY_SITEWIDE === $policy ) {
			add_filter( 'comments_open', '__return_false', 20 );
			add_filter( 'pings_open', '__return_false', 20 );
			add_action( 'admin_menu', array( self::class, 'remove_comments_menu' ), 999 );
			add_action( 'wp_before_admin_bar_render', array( self::class, 'remove_comments_admin_bar' ) );
			return;
		}

		if ( self::POLICY_SERMONS_ONLY === $policy ) {
			add_filter( 'comments_open', array( self::class, 'filter_comments_open' ), 20, 2 );
			add_filter( 'pings_open', array( self::class, 'filter_pings_open' ), 20, 2 );
		}
	}

	/**
	 * Read the saved comments policy from plugin options.
	 *
	 * @return string One of POLICY_* constants.
	 */
	public static function current_policy(): string {
		$opts   = get_option( self::OPTION_KEY, array() );
		$policy = is_array( $opts ) && isset( $opts['comments_policy'] ) ? sanitize_key( (string) $opts['comments_policy'] ) : self::POLICY_NONE;
		if ( in_array( $policy, array( self::POLICY_NONE, self::POLICY_SERMONS_ONLY, self::POLICY_SITEWIDE ), true ) ) {
			return $policy;
		}
		return self::POLICY_NONE;
	}

	/**
	 * Close comments on sermon posts only.
	 *
	 * @param mixed $open    Whether comments are open (passed through when not a sermon post).
	 * @param mixed $post_id Post ID.
	 * @return mixed
	 */
	public static function filter_comments_open( $open, $post_id ) {
		$pid = (int) $post_id;
		return self::post_matches_sermon_policy( $pid ) ? false : $open;
	}

	/**
	 * Close pings on sermon posts only.
	 *
	 * @param mixed $open    Whether pings are open.
	 * @param mixed $post_id Post ID.
	 * @return mixed
	 */
	public static function filter_pings_open( $open, $post_id ) {
		$pid = (int) $post_id;
		return self::post_matches_sermon_policy( $pid ) ? false : $open;
	}

	/**
	 * Whether this post is treated as a sermon for comment policy.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function post_matches_sermon_policy( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return false;
		}
		if ( get_post_meta( $post_id, 'sermon_video_id', true ) ) {
			return true;
		}
		if ( has_category( self::SERMONS_CATEGORY_SLUG, $post ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Remove the Comments admin menu (sitewide policy only).
	 */
	public static function remove_comments_menu(): void {
		remove_menu_page( 'edit-comments.php' );
	}

	/**
	 * Remove the Comments admin bar node (sitewide policy only).
	 */
	public static function remove_comments_admin_bar(): void {
		global $wp_admin_bar;
		if ( $wp_admin_bar instanceof WP_Admin_Bar ) {
			$wp_admin_bar->remove_node( 'comments' );
		}
	}
}
