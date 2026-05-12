<?php
/**
 * YouTube Data API v3 wrapper using the WordPress HTTP API.
 *
 * Uses playlistItems.list (1 quota unit/page) against the channel's uploads
 * playlist rather than search.list (100 quota units/page), which is the
 * recommended approach for reliably fetching all videos from a channel.
 *
 * For standard channel IDs (UC…), the uploads playlist ID is derived as UU + the
 * remainder of the id (no channels.list). Optional channels.list + transient remain
 * only for atypical channel identifiers.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches every video from a YouTube channel via the YouTube Data API v3.
 */
class SERVANTLY_SI_YouTube_API {

	private const CHANNELS_API       = 'https://www.googleapis.com/youtube/v3/channels';
	private const PLAYLIST_ITEMS_API = 'https://www.googleapis.com/youtube/v3/playlistItems';

	/** Transient name prefix; value is hashed channel id. */
	private const UPLOADS_PLAYLIST_CACHE_PREFIX = 'servantly_si_upl_';

	/**
	 * How long to cache the UC→uploads-playlist resolution (id is stable for the channel’s lifetime).
	 */
	private const UPLOADS_PLAYLIST_CACHE_TTL = 30 * DAY_IN_SECONDS;

	/**
	 * YouTube Data API v3 key.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * YouTube channel ID (UCxxxxxxx…).
	 *
	 * @var string
	 */
	private string $channel_id;

	/**
	 * Constructor.
	 *
	 * @param string $api_key    YouTube Data API v3 key.
	 * @param string $channel_id YouTube channel ID.
	 */
	public function __construct( string $api_key, string $channel_id ) {
		$this->api_key    = $api_key;
		$this->channel_id = $channel_id;
	}

	/**
	 * Clear cached uploads playlist id for a channel (e.g. when settings change).
	 *
	 * @param string $channel_id YouTube channel ID.
	 */
	public static function clear_uploads_playlist_cache( string $channel_id ): void {
		$channel_id = trim( $channel_id );
		if ( '' === $channel_id ) {
			return;
		}
		delete_transient( self::UPLOADS_PLAYLIST_CACHE_PREFIX . md5( $channel_id ) );
	}

	/**
	 * Transient key for the uploads-playlist id cache.
	 */
	private function uploads_playlist_cache_key(): string {
		return self::UPLOADS_PLAYLIST_CACHE_PREFIX . md5( $this->channel_id );
	}

	/**
	 * Fetch videos from the channel uploads playlist (newest first).
	 *
	 * @param int|null $max_items Pass a positive limit (e.g. 100) to fetch only the newest N items
	 *                              across one or more playlist pages; null = entire playlist.
	 * @return array<int, array<string, string>>|WP_Error List of video data arrays, or WP_Error on failure.
	 */
	public function get_all_videos( ?int $max_items = null ) {
		$playlist_id = $this->get_uploads_playlist_id();

		if ( is_wp_error( $playlist_id ) ) {
			return $playlist_id;
		}

		return $this->fetch_all_playlist_items( $playlist_id, $max_items );
	}

	/**
	 * Resolve the channel uploads playlist ID: derive UU from UC (no API) when possible;
	 * otherwise use channels.list (cached).
	 *
	 * Every YouTube channel has a hidden uploads playlist whose ID matches the
	 * channel id with a "UU" prefix (versus "UC" for the channel). Deriving it
	 * avoids channels.list and matches the same rule used for live detection.
	 *
	 * @return string|WP_Error Uploads playlist ID or WP_Error on failure.
	 */
	private function get_uploads_playlist_id() {
		$this->channel_id = trim( $this->channel_id );
		$this->api_key    = trim( $this->api_key );

		if ( '' === $this->channel_id || '' === $this->api_key ) {
			$msg = __( 'YouTube API key and channel ID must be set before importing.', 'servantly-sermon-importer' );
			$this->log_failure( 'config', 'servantly_si_youtube_config', $msg, 0, '' );
			return new WP_Error(
				'servantly_si_youtube_config',
				$msg
			);
		}

		// Default case: standard channel id (UC…); uploads playlist is UU + same suffix (no API call).
		if ( 0 === strpos( $this->channel_id, 'UC' ) && strlen( $this->channel_id ) > 2 ) {
			$derived = 'UU' . substr( $this->channel_id, 2 );
			return sanitize_text_field( $derived );
		}

		$cache_key   = $this->uploads_playlist_cache_key();
		$cached      = get_transient( $cache_key );
		$playlist_id = is_string( $cached ) ? trim( $cached ) : '';

		if ( '' !== $playlist_id && 0 === strpos( $playlist_id, 'UU' ) ) {
			return sanitize_text_field( $playlist_id );
		}

		$url      = add_query_arg(
			array(
				'part' => 'contentDetails',
				'id'   => $this->channel_id,
				'key'  => $this->api_key,
			),
			self::CHANNELS_API
		);
		$response = wp_remote_get(
			esc_url_raw( $url ),
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->log_failure( 'channels.list', 'http', $response->get_error_message(), 0, '' );
			return $response;
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );

		if ( 200 !== (int) $status ) {
			$msg = self::format_api_http_error(
				/* translators: %d: HTTP status code */
				sprintf( __( 'YouTube Channels API returned HTTP %d.', 'servantly-sermon-importer' ), (int) $status ),
				$body
			);
			$this->log_failure( 'channels.list', 'servantly_si_channels_api_error', $msg, (int) $status, $body );
			return new WP_Error(
				'servantly_si_channels_api_error',
				$msg,
				array(
					'body'   => $body,
					'status' => (int) $status,
				)
			);
		}

		$data = json_decode( $body, true );

		$playlist_id = $data['items'][0]['contentDetails']['relatedPlaylists']['uploads'] ?? '';

		if ( '' === $playlist_id || ! is_string( $playlist_id ) ) {
			$msg = __( 'Could not find uploads playlist for this channel. Check that the channel ID is correct.', 'servantly-sermon-importer' );
			$this->log_failure( 'channels.list', 'servantly_si_no_uploads_playlist', $msg, 200, $body );
			return new WP_Error(
				'servantly_si_no_uploads_playlist',
				$msg
			);
		}

		$playlist_id = sanitize_text_field( $playlist_id );
		set_transient( $cache_key, $playlist_id, self::UPLOADS_PLAYLIST_CACHE_TTL );

		return $playlist_id;
	}

	/**
	 * Parse YouTube API error JSON and append reason/message to the default text.
	 *
	 * @param string $base_message Shown on its own if the body has no error object.
	 * @param string $body         Raw response body.
	 * @return string
	 */
	private static function format_api_http_error( string $base_message, string $body ): string {
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data['error'] ) || ! is_array( $data['error'] ) ) {
			return $base_message;
		}
		$err = $data['error'];
		// YouTube sometimes returns HTML (e.g. <a href="...">) in message; strip for admin UI and logs.
		$msg = isset( $err['message'] ) ? wp_strip_all_tags( (string) $err['message'] ) : '';
		$why = '';
		if ( ! empty( $err['errors'] ) && is_array( $err['errors'] ) && isset( $err['errors'][0] ) && is_array( $err['errors'][0] ) ) {
			$why = isset( $err['errors'][0]['reason'] ) ? wp_strip_all_tags( (string) $err['errors'][0]['reason'] ) : '';
		}
		$bits = array_filter( array( $why, $msg ) );
		if ( empty( $bits ) ) {
			return $base_message;
		}
		return $base_message . ' ' . sprintf(
			/* translators: %s: YouTube error reason/message from API JSON */
			__( 'Details: %s', 'servantly-sermon-importer' ),
			implode( ' — ', array_unique( $bits ) )
		);
	}

	/**
	 * GET a playlist page; retry once on 403/429 for the first page (intermittent API behavior).
	 *
	 * @param string $url      Full request URL.
	 * @param bool   $is_first First page of the playlist.
	 * @return array|WP_Error
	 */
	private function request_playlist_page( string $url, bool $is_first ) {
		$response = wp_remote_get(
			esc_url_raw( $url ),
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! $is_first ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 403 === $code || 429 === $code ) {
			sleep( 2 );
			$response = wp_remote_get(
				esc_url_raw( $url ),
				array(
					'timeout' => 15,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
		}
		return $response;
	}

	/**
	 * Page through playlist items and return normalised video data.
	 *
	 * PlaylistItems.list costs 1 quota unit per request (vs search.list at 100).
	 * When $max_items is set, stops after that many videos (newest first).
	 *
	 * @param string   $playlist_id The uploads playlist ID.
	 * @param int|null $max_items   Maximum videos to return, or null for all.
	 * @return array<int, array<string, string>>|WP_Error
	 */
	private function fetch_all_playlist_items( string $playlist_id, ?int $max_items = null ) {
		$videos          = array();
		$next_page_token = '';

		do {
			$args = array(
				'part'       => 'id,snippet,contentDetails',
				'playlistId' => $playlist_id,
				'maxResults' => 50,
				'key'        => $this->api_key,
			);

			if ( '' !== $next_page_token ) {
				$args['pageToken'] = $next_page_token;
			}

			$url      = add_query_arg( $args, self::PLAYLIST_ITEMS_API );
			$is_root  = ( '' === $next_page_token );
			$response = $this->request_playlist_page( $url, $is_root );

			if ( is_wp_error( $response ) ) {
				$this->log_failure( 'playlistItems', 'http', $response->get_error_message(), 0, '' );
				return $response;
			}

			$status = wp_remote_retrieve_response_code( $response );
			$body   = wp_remote_retrieve_body( $response );

			if ( 200 !== (int) $status ) {
				$msg = self::format_api_http_error(
					/* translators: %d: HTTP status code */
					sprintf( __( 'YouTube Playlist API returned HTTP %d.', 'servantly-sermon-importer' ), (int) $status ),
					$body
				);
				$this->log_failure( 'playlistItems', 'servantly_si_playlist_api_error', $msg, (int) $status, $body );
				return new WP_Error(
					'servantly_si_playlist_api_error',
					$msg,
					array(
						'body'   => $body,
						'status' => (int) $status,
					)
				);
			}

			$data = json_decode( $body, true );

			if ( ! is_array( $data ) || ! isset( $data['items'] ) ) {
				$msg = __( 'YouTube API returned an unexpected response.', 'servantly-sermon-importer' );
				$this->log_failure( 'playlistItems', 'servantly_si_youtube_invalid_response', $msg, (int) $status, $body );
				return new WP_Error(
					'servantly_si_youtube_invalid_response',
					$msg
				);
			}

			$hit_max = false;
			foreach ( $data['items'] as $raw_item ) {
				$video_id = $raw_item['contentDetails']['videoId'] ?? '';

				if ( '' === $video_id ) {
					continue;
				}

				$video_id  = sanitize_text_field( $video_id );
				$snippet   = isset( $raw_item['snippet'] ) && is_array( $raw_item['snippet'] ) ? $raw_item['snippet'] : array();
				$thumbnail = $this->get_thumbnail( $snippet, $video_id );

				$videos[] = array(
					'video_id'    => $video_id,
					'title'       => sanitize_text_field( $snippet['title'] ?? '' ),
					'description' => sanitize_textarea_field( $snippet['description'] ?? '' ),
					'published'   => sanitize_text_field( $snippet['publishedAt'] ?? '' ),
					'thumbnail'   => esc_url_raw( $thumbnail ),
					'youtube_url' => esc_url_raw( 'https://www.youtube.com/watch?v=' . $video_id ),
					'embed_url'   => esc_url_raw( 'https://www.youtube.com/embed/' . $video_id ),
				);

				if ( null !== $max_items && count( $videos ) >= $max_items ) {
					$videos  = array_slice( $videos, 0, $max_items );
					$hit_max = true;
					break;
				}
			}

			$next_page_token = $hit_max ? '' : ( isset( $data['nextPageToken'] ) ? sanitize_text_field( $data['nextPageToken'] ) : '' );

		} while ( '' !== $next_page_token );

		return $videos;
	}

	/**
	 * Extract the best available thumbnail URL from a snippet array.
	 *
	 * Only returns thumbnails hosted on i.ytimg.com that include the video ID —
	 * this filters out channel icons, community-post images, and other non-video
	 * assets that YouTube sometimes returns for playlist items.
	 *
	 * @param array<string, mixed> $snippet  YouTube snippet data.
	 * @param string               $video_id The video ID used to validate the URL.
	 * @return string Thumbnail URL or empty string.
	 */
	private function get_thumbnail( array $snippet, string $video_id ): string {
		$thumbnails = $snippet['thumbnails'] ?? array();

		foreach ( array( 'maxres', 'standard', 'high', 'medium', 'default' ) as $size ) {
			if ( empty( $thumbnails[ $size ]['url'] ) ) {
				continue;
			}
			$url = (string) $thumbnails[ $size ]['url'];
			// Reject thumbnails that aren't actual video stills (e.g. channel avatars
			// from yt3.ggpht.com, or community-post images that don't carry the video ID).
			if ( false !== strpos( $url, 'i.ytimg.com/vi/' . $video_id ) ) {
				return $url;
			}
		}

		return '';
	}

	/**
	 * Record a failed API interaction for the admin "API / Import log" tab.
	 *
	 * @param string $context `channels.list`, `playlistItems`, or `config`.
	 * @param string $code    Error code or "http" for transport errors.
	 * @param string $message Summary shown in the list.
	 * @param int    $http    HTTP status, or 0.
	 * @param string $body    Raw YouTube body (if any).
	 */
	private function log_failure( string $context, string $code, string $message, int $http, string $body ): void {
		SERVANTLY_SI_API_Error_Log::add( $context, $code, $message, $http, $body );
	}
}

// Drop uploads-playlist cache when the YouTube channel id changes so a new resolution runs once.
add_action(
	'update_option_servantly_si_options',
	static function ( $old_value, $value ): void {
		if ( ! is_array( $old_value ) || ! is_array( $value ) ) {
			return;
		}
		$old_ch = isset( $old_value['channel_id'] ) ? trim( (string) $old_value['channel_id'] ) : '';
		$new_ch = isset( $value['channel_id'] ) ? trim( (string) $value['channel_id'] ) : '';
		if ( $old_ch === $new_ch ) {
			return;
		}
		SERVANTLY_SI_YouTube_API::clear_uploads_playlist_cache( $old_ch );
		SERVANTLY_SI_YouTube_API::clear_uploads_playlist_cache( $new_ch );
	},
	10,
	2
);
