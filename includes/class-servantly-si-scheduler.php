<?php
/**
 * Handles scheduled auto-import via WP-Cron.
 *
 * The cron hook fires every hour. When it fires, the scheduler checks
 * whether the current day-of-week and hour match the admin-configured
 * schedule. If they match (and an atomic lock can be acquired), it runs
 * the full import and stores a summary for display in the Schedule tab.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages WP-Cron scheduling for the auto-import feature.
 */
class SERVANTLY_SI_Scheduler {

	/** WP-Cron hook name. */
	const HOOK = 'servantly_si_auto_import_check';

	/**
	 * Option key for the auto-import lock (stores Unix expiry).
	 *
	 * Uses add_option() for an atomic claim -- get_transient/set_transient
	 * can race when two wp-cron requests overlap.
	 */
	const LOCK_KEY = 'servantly_si_auto_import_lock';

	/** Option key that stores the last run summary. */
	const LAST_RUN_KEY = 'servantly_si_last_auto_import';

	/** Maximum distinct hours per weekday for auto-import (also caps legacy migration). */
	public const MAX_IMPORT_HOURS_PER_DAY = 2;

	/**
	 * YouTube API wrapper instance.
	 *
	 * @var SERVANTLY_SI_YouTube_API
	 */
	private SERVANTLY_SI_YouTube_API $youtube;

	/**
	 * Title parser instance.
	 *
	 * @var SERVANTLY_SI_Title_Parser
	 */
	private SERVANTLY_SI_Title_Parser $parser;

	/**
	 * Constructor.
	 *
	 * @param SERVANTLY_SI_YouTube_API  $youtube YouTube API wrapper.
	 * @param SERVANTLY_SI_Title_Parser $parser  Title parser.
	 */
	public function __construct( SERVANTLY_SI_YouTube_API $youtube, SERVANTLY_SI_Title_Parser $parser ) {
		$this->youtube = $youtube;
		$this->parser  = $parser;
	}

	/**
	 * Register the cron hook and keep the scheduled event in sync.
	 */
	public function init(): void {
		add_action( self::HOOK, array( $this, 'maybe_run_import' ) );
		$this->sync_schedule();
	}

	/**
	 * Ensure the cron event is scheduled (called on init and on settings save).
	 */
	public function sync_schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			// Schedule starting at the top of the next hour.
			$next_hour = ( (int) ( time() / HOUR_IN_SECONDS ) + 1 ) * HOUR_IN_SECONDS;
			wp_schedule_event( $next_hour, 'hourly', self::HOOK );
		}
	}

	/**
	 * Remove the scheduled cron event (call on plugin deactivation).
	 */
	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( self::HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
		}
	}

	/**
	 * Cron callback — runs every hour, checks day/time, fires import if needed.
	 */
	public function maybe_run_import(): void {
		$opts = get_option( 'servantly_si_options', array() );

		// Feature must be enabled and API must be configured.
		if ( empty( $opts['auto_import_enabled'] ) ) {
			return;
		}
		if ( empty( $opts['api_key'] ) || empty( $opts['channel_id'] ) ) {
			return;
		}

		$plan = self::resolve_auto_import_day_hours( $opts );
		if ( empty( $plan ) ) {
			return;
		}

		// Use the site's configured timezone for day/hour comparisons.
		$current_day  = (int) current_time( 'w' ); // 0 = Sunday … 6 = Saturday
		$current_hour = (int) current_time( 'G' ); // 0 – 23

		$hours_today = $plan[ $current_day ] ?? array();
		if ( ! in_array( $current_hour, $hours_today, true ) ) {
			return;
		}

		// Atomic lock for ~55 min so overlapping wp-cron hits cannot both import.
		if ( ! self::acquire_lock( 55 * MINUTE_IN_SECONDS ) ) {
			return;
		}

		// Run the import and store the result.
		$importer = new SERVANTLY_SI_Importer( $this->youtube, $this->parser );
		$result   = $importer->run( SERVANTLY_SI_Importer::RECENT_IMPORT_MAX_VIDEOS );

		$summary = array(
			'time'    => current_time( 'mysql' ),
			'created' => 0,
			'skipped' => 0,
			'errors'  => array(),
		);

		if ( is_array( $result ) ) {
			$summary['created'] = (int) $result['created'];
			$summary['skipped'] = (int) $result['skipped'];
			$summary['errors']  = (array) $result['errors'];
		} elseif ( is_wp_error( $result ) ) {
			$summary['errors'][] = $result->get_error_message();
		}

		update_option( self::LAST_RUN_KEY, $summary );
	}

	/**
	 * Atomically claim the auto-import lock.
	 *
	 * add_option() returns false if the option already exists, so only one
	 * concurrent request can win. Stale locks (past expiry) are cleared and
	 * reclaimed so a crashed run cannot block forever.
	 *
	 * @param int $ttl Lock lifetime in seconds.
	 * @return bool True if this request owns the lock.
	 */
	private static function acquire_lock( int $ttl ): bool {
		$now    = time();
		$expiry = $now + max( 1, $ttl );

		// Fast path: create the lock option if it does not exist.
		if ( add_option( self::LOCK_KEY, $expiry, '', 'no' ) ) {
			return true;
		}

		$existing = get_option( self::LOCK_KEY );
		if ( is_numeric( $existing ) && (int) $existing > $now ) {
			return false;
		}

		// Stale or invalid lock -- delete and try once more.
		delete_option( self::LOCK_KEY );

		return (bool) add_option( self::LOCK_KEY, $expiry, '', 'no' );
	}

	/**
	 * Return the stored last-run summary, or null if never run.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_last_run(): ?array {
		$data = get_option( self::LAST_RUN_KEY );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Normalize stored per-day hours: unique, in-range, at most MAX_IMPORT_HOURS_PER_DAY per day.
	 *
	 * @param array<int|string, mixed> $raw Day index => list of hours.
	 * @return array<int, array<int>>
	 */
	public static function normalize_auto_import_day_hours( array $raw ): array {
		$out = array();
		foreach ( $raw as $day => $hours ) {
			if ( ! is_array( $hours ) ) {
				continue;
			}
			$d = (int) $day;
			if ( $d < 0 || $d > 6 ) {
				continue;
			}
			$uniq = array();
			foreach ( $hours as $h ) {
				$h = (int) $h;
				if ( $h < 0 || $h > 23 ) {
					continue;
				}
				if ( in_array( $h, $uniq, true ) ) {
					continue;
				}
				$uniq[] = $h;
				if ( count( $uniq ) >= self::MAX_IMPORT_HOURS_PER_DAY ) {
					break;
				}
			}
			if ( ! empty( $uniq ) ) {
				$out[ $d ] = $uniq;
			}
		}
		ksort( $out, SORT_NUMERIC );
		return $out;
	}

	/**
	 * Per-day import hours: prefers `auto_import_day_hours`, else legacy days × times (capped).
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 * @return array<int, array<int>> Day of week (0–6) => hours (0–23), up to two hours each.
	 */
	public static function resolve_auto_import_day_hours( array $opts ): array {
		$stored = isset( $opts['auto_import_day_hours'] ) && is_array( $opts['auto_import_day_hours'] )
			? self::normalize_auto_import_day_hours( $opts['auto_import_day_hours'] )
			: array();

		if ( ! empty( $stored ) ) {
			return $stored;
		}

		$days = isset( $opts['auto_import_days'] ) && is_array( $opts['auto_import_days'] )
			? array_values( array_unique( array_map( 'intval', $opts['auto_import_days'] ) ) )
			: array();
		$days = array_values( array_filter( $days, static fn( int $d ) => $d >= 0 && $d <= 6 ) );

		$times = isset( $opts['auto_import_times'] ) && is_array( $opts['auto_import_times'] )
			? array_values( array_unique( array_map( 'intval', $opts['auto_import_times'] ) ) )
			: array();
		$times = array_values( array_filter( $times, static fn( int $h ) => $h >= 0 && $h <= 23 ) );
		$times = array_slice( $times, 0, self::MAX_IMPORT_HOURS_PER_DAY );

		if ( empty( $days ) || empty( $times ) ) {
			return array();
		}

		$legacy = array();
		foreach ( $days as $d ) {
			$legacy[ $d ] = $times;
		}
		return $legacy;
	}
}
