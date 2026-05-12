<?php
/**
 * Shared YouTube live-stream detection logic.
 *
 * Detects a live stream using a fixed 2–quota-unit pattern (no search.list):
 *
 * 1. playlistItems.list on the channel uploads playlist (1 unit) — a batch of
 *    recent video IDs, derived as UU + channelId suffix (same as YouTube’s hidden
 *    uploads list used elsewhere in this plugin).
 * 2. videos.list with snippet + liveStreamingDetails (1 unit) — inspects
 *    snippet.liveBroadcastContent and actualEndTime.
 *
 * Result is cached in the servantly_si_live_status transient so all callers
 * (shortcode, watch page, REST endpoint) share one API round-trip. TTL is
 * shorter while live so "stream ended" is picked up sooner (~1 min vs ~2 min offline).
 *
 * YouTube is only called when the current time (site timezone) falls within a
 * window around a configured service time (Service Times tab), so quota is not
 * spent 24/7. Outside that window, detect() returns null without any API use.
 * Window length is configured on the Service Times tab (before / service length / after).
 * Default: 15 min before + 90 min typical service + 30 min after (e.g. 9:30 start → 9:15–11:30).
 * Filters may still override: servantly_si_live_check_before_minutes,
 * servantly_si_live_check_service_length_minutes, servantly_si_live_check_after_minutes.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static utility for detecting an active YouTube live stream.
 */
class SERVANTLY_SI_Live_Detector {

	/** Shared transient key used by all callers. */
	const TRANSIENT_KEY = 'servantly_si_live_status';

	/** Transient TTL when live (short so end-of-stream is detected quickly). */
	const TTL_LIVE = MINUTE_IN_SECONDS;

	/** Transient TTL when offline (slightly longer to limit API use between services). */
	const TTL_OFFLINE = 2 * MINUTE_IN_SECONDS;

	/** Option key: last YouTube live probe outcome (for admin diagnostics). */
	public const LAST_PROBE_OPTION = 'servantly_si_last_live_probe';

	/**
	 * Filtered before / service / after minutes (matches live-check window logic).
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 * @return array{before: int, service: int, after: int}
	 */
	public static function get_live_window_minutes( array $opts ): array {
		$before_m  = (int) ( $opts['live_check_before_minutes'] ?? 15 );
		$service_m = (int) ( $opts['live_check_service_length_minutes'] ?? 90 );
		$after_m   = (int) ( $opts['live_check_after_minutes'] ?? 30 );
		$before_m  = (int) apply_filters( 'servantly_si_live_check_before_minutes', $before_m );
		$service_m = (int) apply_filters( 'servantly_si_live_check_service_length_minutes', $service_m );
		$after_m   = (int) apply_filters( 'servantly_si_live_check_after_minutes', $after_m );

		return array(
			'before'  => max( 0, $before_m ),
			'service' => max( 1, $service_m ),
			'after'   => max( 0, $after_m ),
		);
	}

	/**
	 * Upcoming or in-progress live-check windows (site timezone), for admin preview.
	 *
	 * @param array<string, mixed> $opts   Plugin options (service_times + live window fields).
	 * @param int                  $limit  Max rows.
	 * @return list<array{label: string, start_ts: int, end_ts: int, in_window: bool, start_local: string, end_local: string}>
	 */
	public static function get_upcoming_live_windows( array $opts, int $limit = 12 ): array {
		$raw = $opts['service_times'] ?? array();
		if ( empty( $raw ) || ! is_array( $raw ) ) {
			return array();
		}
		$w      = self::get_live_window_minutes( $opts );
		$tz     = wp_timezone();
		$now    = new \DateTimeImmutable( 'now', $tz );
		$now_ts = $now->getTimestamp();
		$t0     = $now->setTime( 0, 0, 0 );

		$windows = array();
		for ( $i = -1; $i <= 28; $i++ ) {
			$date = $t0->modify( sprintf( '%+d', $i ) . ' day' );
			foreach ( $raw as $st ) {
				if ( ! is_array( $st ) ) {
					continue;
				}
				$wday = isset( $st['day'] ) ? (int) $st['day'] : -1;
				$time = isset( $st['time'] ) ? trim( (string) $st['time'] ) : '';
				if ( $wday < 0 || $wday > 6 || ! preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $time ) ) {
					continue;
				}
				if ( (int) $date->format( 'w' ) !== $wday ) {
					continue;
				}
				$hm       = array_map( 'intval', explode( ':', $time, 2 ) );
				$h        = $hm[0] ?? 0;
				$min      = $hm[1] ?? 0;
				$start    = $date->setTime( $h, $min, 0 );
				$start_ts = $start->getTimestamp();
				$win_from = $start_ts - ( $w['before'] * MINUTE_IN_SECONDS );
				$win_to   = $start_ts + ( ( $w['service'] + $w['after'] ) * MINUTE_IN_SECONDS );
				if ( $win_to < $now_ts ) {
					continue;
				}
				$label = isset( $st['label'] ) ? sanitize_text_field( (string) $st['label'] ) : '';
				if ( '' === $label ) {
					$label = wp_date( 'D', $start_ts, $tz ) . ' ' . $time;
				}
				$fmt       = get_option( 'date_format' ) . ', ' . get_option( 'time_format' );
				$windows[] = array(
					'label'       => $label,
					'start_ts'    => $win_from,
					'end_ts'      => $win_to,
					'in_window'   => ( $now_ts >= $win_from && $now_ts <= $win_to ),
					'start_local' => wp_date( $fmt, $win_from, $tz ),
					'end_local'   => wp_date( $fmt, $win_to, $tz ),
				);
			}
		}
		usort(
			$windows,
			static function ( array $a, array $b ): int {
				return $a['start_ts'] <=> $b['start_ts'];
			}
		);
		return array_slice( $windows, 0, max( 1, $limit ) );
	}

	/**
	 * Last stored live API probe (success or failure).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_last_live_probe(): ?array {
		$row = get_option( self::LAST_PROBE_OPTION, null );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Return live stream data or null if the channel is not live.
	 *
	 * Outside a service-time window, returns null with no YouTube calls. Within the
	 * window, reads the transient first; only hits the YouTube API when the cache
	 * is empty or expired.
	 *
	 * @return array{live:bool,video_id:string,url:string,title:string,thumbnail:string}|null
	 */
	public static function detect(): ?array {
		if ( ! self::is_within_live_check_window() ) {
			return null;
		}

		$cached = get_transient( self::TRANSIENT_KEY );

		if ( false !== $cached ) {
			return is_array( $cached ) && ! empty( $cached['live'] ) ? $cached : null;
		}

		$opts       = get_option( 'servantly_si_options', array() );
		$api_key    = $opts['api_key'] ?? '';
		$channel_id = $opts['channel_id'] ?? '';

		if ( ! $api_key || ! $channel_id ) {
			set_transient( self::TRANSIENT_KEY, array( 'live' => false ), self::TTL_OFFLINE );
			return null;
		}

		$live = self::detect_from_uploads_playlist( $api_key, $channel_id );

		if ( $live ) {
			set_transient( self::TRANSIENT_KEY, $live, self::TTL_LIVE );
			return $live;
		}

		set_transient( self::TRANSIENT_KEY, array( 'live' => false ), self::TTL_OFFLINE );
		return null;
	}

	/**
	 * True when now (site timezone) is inside any “live check” window for configured service times.
	 *
	 * If no service times are saved, returns false and no YouTube live checks will run.
	 * Window: from “before” minutes before start through “service length + after” minutes after start.
	 *
	 * @return bool
	 */
	private static function is_within_live_check_window(): bool {
		$opts = get_option( 'servantly_si_options', array() );
		$raw  = $opts['service_times'] ?? array();
		if ( empty( $raw ) || ! is_array( $raw ) ) {
			return false;
		}

		$w         = self::get_live_window_minutes( $opts );
		$before_m  = $w['before'];
		$service_m = $w['service'];
		$after_m   = $w['after'];

		$tz  = wp_timezone();
		$now = new \DateTimeImmutable( 'now', $tz );
		$ts  = $now->getTimestamp();
		$t0  = $now->setTime( 0, 0, 0 );

		for ( $i = -7; $i <= 7; $i++ ) {
			$date = $t0->modify( sprintf( '%+d', $i ) . ' day' );

			foreach ( $raw as $st ) {
				if ( ! is_array( $st ) ) {
					continue;
				}
				$wday = isset( $st['day'] ) ? (int) $st['day'] : -1;
				$time = isset( $st['time'] ) ? trim( (string) $st['time'] ) : '';
				if ( $wday < 0 || $wday > 6 || ! preg_match( '/^([01]?\d|2[0-3]):[0-5]\d$/', $time ) ) {
					continue;
				}
				if ( (int) $date->format( 'w' ) !== $wday ) {
					continue;
				}
				$hm       = array_map( 'intval', explode( ':', $time, 2 ) );
				$h        = $hm[0] ?? 0;
				$min      = $hm[1] ?? 0;
				$start    = $date->setTime( $h, $min, 0 );
				$start_ts = $start->getTimestamp();
				$win_from = $start_ts - ( $before_m * MINUTE_IN_SECONDS );
				$win_to   = $start_ts + ( ( $service_m + $after_m ) * MINUTE_IN_SECONDS );
				if ( $ts >= $win_from && $ts <= $win_to ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Check recent uploads for a live broadcast.
	 *
	 * Uses playlistItems.list (1 unit) + videos.list batch (1 unit) = 2 units per check.
	 * Several recent items are included so a live stream is still found if it is
	 * not the single newest upload (e.g. same-day non-live video published after go-live).
	 *
	 * @param string $api_key    YouTube Data API v3 key.
	 * @param string $channel_id YouTube channel ID (UC…).
	 * @return array|null Live stream data or null.
	 */
	private static function detect_from_uploads_playlist( string $api_key, string $channel_id ): ?array {
		// Uploads playlist ID is the channel ID with UC prefix replaced by UU
		// (same convention as the uploads list resolved via channels.list elsewhere).
		if ( strpos( $channel_id, 'UC' ) !== 0 ) {
			self::record_live_probe(
				array(
					'ok'      => false,
					'detail'  => 'error',
					'phase'   => 'config',
					'message' => __( 'Live detection needs a channel ID starting with UC.', 'servantly-sermon-importer' ),
					'http'    => 0,
				)
			);
			return null;
		}
		$playlist_id = 'UU' . substr( $channel_id, 2 );

		$playlist_url = add_query_arg(
			array(
				'part'       => 'snippet',
				'playlistId' => $playlist_id,
				'maxResults' => '5',
				'key'        => $api_key,
			),
			'https://www.googleapis.com/youtube/v3/playlistItems'
		);

		$response = wp_remote_get(
			esc_url_raw( $playlist_url ),
			array( 'timeout' => 8 )
		);

		if ( is_wp_error( $response ) ) {
			SERVANTLY_SI_API_Error_Log::add( 'live:playlistItems', 'http', $response->get_error_message(), 0, '' );
			self::record_live_probe(
				array(
					'ok'      => false,
					'detail'  => 'error',
					'phase'   => 'playlistItems',
					'message' => $response->get_error_message(),
					'http'    => 0,
				)
			);
			return null;
		}
		$pcode = (int) wp_remote_retrieve_response_code( $response );
		$praw  = wp_remote_retrieve_body( $response );
		if ( 200 !== $pcode ) {
			SERVANTLY_SI_API_Error_Log::add(
				'live:playlistItems',
				'youtube_http',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Live detection: playlistItems returned HTTP %d.', 'servantly-sermon-importer' ),
					$pcode
				),
				$pcode,
				$praw
			);
			self::record_live_probe(
				array(
					'ok'      => false,
					'detail'  => 'error',
					'phase'   => 'playlistItems',
					'message' => sprintf(
						/* translators: %d: HTTP status */
						__( 'playlistItems HTTP %d', 'servantly-sermon-importer' ),
						$pcode
					),
					'http'    => $pcode,
				)
			);
			return null;
		}

		$body = json_decode( $praw, true );

		if ( empty( $body['items'] ) ) {
			self::record_live_probe(
				array(
					'ok'      => true,
					'detail'  => 'offline',
					'phase'   => 'playlistItems',
					'message' => __( 'Uploads playlist returned no items.', 'servantly-sermon-importer' ),
					'http'    => 200,
				)
			);
			return null;
		}

		$video_ids = array_filter(
			array_map(
				static function ( array $item ): string {
					return $item['snippet']['resourceId']['videoId'] ?? '';
				},
				$body['items']
			)
		);

		if ( empty( $video_ids ) ) {
			self::record_live_probe(
				array(
					'ok'      => true,
					'detail'  => 'offline',
					'phase'   => 'playlistItems',
					'message' => __( 'No video IDs in recent uploads.', 'servantly-sermon-importer' ),
					'http'    => 200,
				)
			);
			return null;
		}

		$videos_url = add_query_arg(
			array(
				'part' => 'snippet,liveStreamingDetails',
				'id'   => implode( ',', $video_ids ),
				'key'  => $api_key,
			),
			'https://www.googleapis.com/youtube/v3/videos'
		);

		$response = wp_remote_get(
			esc_url_raw( $videos_url ),
			array( 'timeout' => 8 )
		);

		if ( is_wp_error( $response ) ) {
			SERVANTLY_SI_API_Error_Log::add( 'live:videos.list', 'http', $response->get_error_message(), 0, '' );
			self::record_live_probe(
				array(
					'ok'      => false,
					'detail'  => 'error',
					'phase'   => 'videos.list',
					'message' => $response->get_error_message(),
					'http'    => 0,
				)
			);
			return null;
		}
		$vcode = (int) wp_remote_retrieve_response_code( $response );
		$vraw  = wp_remote_retrieve_body( $response );
		if ( 200 !== $vcode ) {
			SERVANTLY_SI_API_Error_Log::add(
				'live:videos.list',
				'youtube_http',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Live detection: videos.list returned HTTP %d.', 'servantly-sermon-importer' ),
					$vcode
				),
				$vcode,
				$vraw
			);
			self::record_live_probe(
				array(
					'ok'      => false,
					'detail'  => 'error',
					'phase'   => 'videos.list',
					'message' => sprintf(
						/* translators: %d: HTTP status */
						__( 'videos.list HTTP %d', 'servantly-sermon-importer' ),
						$vcode
					),
					'http'    => $vcode,
				)
			);
			return null;
		}

		$body = json_decode( $vraw, true );

		if ( empty( $body['items'] ) ) {
			self::record_live_probe(
				array(
					'ok'      => true,
					'detail'  => 'offline',
					'phase'   => 'videos.list',
					'message' => __( 'videos.list returned no items.', 'servantly-sermon-importer' ),
					'http'    => 200,
				)
			);
			return null;
		}

		foreach ( $body['items'] as $item ) {
			if ( 'live' !== ( $item['snippet']['liveBroadcastContent'] ?? '' ) ) {
				continue;
			}

			// If actualEndTime is present the broadcast has already finished,
			// even if liveBroadcastContent hasn't updated yet on YouTube's end.
			if ( ! empty( $item['liveStreamingDetails']['actualEndTime'] ) ) {
				continue;
			}

			$live = self::build_live_data( $item['id'], $item['snippet'] ?? array() );
			self::record_live_probe(
				array(
					'ok'       => true,
					'detail'   => 'live',
					'phase'    => 'videos.list',
					'message'  => $live['title'] ?? $live['video_id'],
					'http'     => 200,
					'video_id' => $live['video_id'],
				)
			);
			return $live;
		}

		self::record_live_probe(
			array(
				'ok'      => true,
				'detail'  => 'offline',
				'phase'   => 'videos.list',
				'message' => __( 'No active live video in recent uploads.', 'servantly-sermon-importer' ),
				'http'    => 200,
			)
		);
		return null;
	}

	/**
	 * Persist last live YouTube probe for the Service Times admin screen.
	 *
	 * @param array<string, mixed> $row ok, detail, phase, message, http, optional video_id.
	 */
	private static function record_live_probe( array $row ): void {
		$row['at_local'] = current_time( 'mysql' );
		$row['at_utc']   = gmdate( 'c' );
		update_option( self::LAST_PROBE_OPTION, $row, false );
	}

	/**
	 * Build the normalised live-stream data array from a video ID and snippet.
	 *
	 * @param string              $video_id YouTube video ID.
	 * @param array<string,mixed> $snippet  YouTube snippet object.
	 * @return array{live:bool,video_id:string,url:string,title:string,thumbnail:string}
	 */
	private static function build_live_data( string $video_id, array $snippet ): array {
		$thumbs    = $snippet['thumbnails'] ?? array();
		$thumb_url = '';
		foreach ( array( 'maxres', 'standard', 'high', 'medium', 'default' ) as $size ) {
			if ( ! empty( $thumbs[ $size ]['url'] ) ) {
				$thumb_url = $thumbs[ $size ]['url'];
				break;
			}
		}

		return array(
			'live'      => true,
			'video_id'  => $video_id,
			'url'       => 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id ),
			'title'     => sanitize_text_field( $snippet['title'] ?? '' ),
			'thumbnail' => sanitize_url( $thumb_url ),
		);
	}
}
