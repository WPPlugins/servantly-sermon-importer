<?php
/**
 * Ring buffer of recent YouTube / import failures for the admin API log tab.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists a bounded list of API error events in a single option.
 */
class SERVANTLY_SI_API_Error_Log {

	public const OPTION_KEY = 'servantly_si_api_error_log';

	/**
	 * Maximum number of log rows to keep.
	 *
	 * @var int
	 */
	private const MAX_ENTRIES = 80;

	/**
	 * Maximum stored bytes of raw API body per row.
	 *
	 * @var int
	 */
	private const MAX_BODY_BYTES = 12000;

	/**
	 * Append one failure row to the ring buffer.
	 *
	 * @param string $context    Short label, e.g. channels.list, playlistItems, import:cron.
	 * @param string $error_code Internal code (ccla_… or http).
	 * @param string $message    Human-readable summary.
	 * @param int    $http_status 0 if not applicable.
	 * @param string $raw_body     YouTube JSON body (truncated in storage).
	 */
	public static function add( string $context, string $error_code, string $message, int $http_status = 0, string $raw_body = '' ): void {
		$raw_body = self::trim_body( $raw_body );
		$row      = array(
			'time'    => current_time( 'mysql' ),
			'utc'     => gmdate( 'c' ),
			'context' => $context,
			'code'    => $error_code,
			'http'    => $http_status,
			'message' => $message,
			'body'    => $raw_body,
		);
		$log      = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift( $log, $row );
		if ( count( $log ) > self::MAX_ENTRIES ) {
			$log = array_slice( $log, 0, self::MAX_ENTRIES );
		}
		update_option( self::OPTION_KEY, $log, false );
	}

	/**
	 * Return all stored log rows (newest first).
	 *
	 * @return list<array{time: string, utc: string, context: string, code: string, http: int, message: string, body: string}>
	 */
	public static function get_all(): array {
		$log = get_option( self::OPTION_KEY, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Remove all API log entries.
	 */
	public static function clear(): void {
		delete_option( self::OPTION_KEY );
	}

	/**
	 * Truncate for DB size; do not log full URLs (may include key= in query in some code paths).
	 *
	 * @param string $raw_body Raw response body.
	 * @return string
	 */
	private static function trim_body( string $raw_body ): string {
		$raw_body = str_replace( array( "\r\n", "\r" ), "\n", $raw_body );
		// Scrub key= in query-style fragments if they ever appear in a logged string.
		$raw_body = (string) preg_replace( '/key=[^&\s]*/i', 'key=***', $raw_body );
		if ( strlen( $raw_body ) > self::MAX_BODY_BYTES ) {
			return substr( $raw_body, 0, self::MAX_BODY_BYTES ) . "\n…";
		}
		return $raw_body;
	}
}
