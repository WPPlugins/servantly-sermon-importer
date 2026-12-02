<?php
/**
 * WP-CLI commands for sermon maintenance.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `wp servantly sermons backfill-duration`
 */
class SERVANTLY_SI_CLI {

	/**
	 * Register commands. Called only when WP-CLI is loading the plugin.
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		WP_CLI::add_command(
			'servantly sermons backfill-duration',
			array( self::class, 'backfill_duration' ),
			array(
				'shortdesc' => 'Fetch YouTube durations for sermons that do not have one yet.',
				'synopsis'  => array(
					array(
						'type'        => 'assoc',
						'name'        => 'batches',
						'description' => 'How many videos.list calls to make. Each call costs 1 quota unit and covers up to 50 sermons. Default 1.',
						'optional'    => true,
						'default'     => 1,
					),
				),
			)
		);
	}

	/**
	 * Fetch ISO 8601 durations in quota-sized batches.
	 *
	 * ## OPTIONS
	 *
	 * [--batches=<number>]
	 * : How many videos.list calls to make. Each call costs 1 quota unit and covers up to 50 sermons. Default 1.
	 *
	 * ## EXAMPLES
	 *
	 *     wp servantly sermons backfill-duration
	 *     wp servantly sermons backfill-duration --batches=5
	 *
	 * @param array<int, string>    $args       Positional arguments. Unused.
	 * @param array<string, string> $assoc_args Flag arguments.
	 */
	public static function backfill_duration( array $args, array $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		$opts    = get_option( 'servantly_si_options', array() );
		$api_key = is_array( $opts ) && isset( $opts['api_key'] ) ? (string) $opts['api_key'] : '';
		$channel = is_array( $opts ) && isset( $opts['channel_id'] ) ? (string) $opts['channel_id'] : '';
		if ( '' === $api_key || '' === $channel ) {
			WP_CLI::error( 'Set the YouTube API key and channel ID in Sermon Importer → Settings first.' );
		}

		$batches = isset( $assoc_args['batches'] ) ? (int) $assoc_args['batches'] : 1;
		if ( $batches < 1 ) {
			$batches = 1;
		}
		if ( $batches > 100 ) {
			WP_CLI::warning( 'Capped this run at 100 batches (100 quota units). Run the command again to continue.' );
			$batches = 100;
		}

		$importer = new SERVANTLY_SI_Importer(
			new SERVANTLY_SI_YouTube_API( $api_key, $channel ),
			new SERVANTLY_SI_Title_Parser()
		);

		$total_updated = 0;
		for ( $i = 1; $i <= $batches; $i++ ) {
			$result = $importer->backfill_duration_batch();
			if ( ! empty( $result['failed'] ) ) {
				WP_CLI::error( $result['error'] ? $result['error'] : 'YouTube did not return durations.' );
			}

			$total_updated += (int) $result['updated'];
			WP_CLI::log(
				sprintf(
					'Batch %1$d: saved %2$d duration(s). %3$d sermon(s) still need one.',
					$i,
					(int) $result['updated'],
					(int) $result['remaining']
				)
			);

			if ( (int) $result['remaining'] < 1 ) {
				break;
			}
		}

		WP_CLI::success(
			sprintf(
				'Saved %d duration(s). Each batch used 1 YouTube quota unit.',
				$total_updated
			)
		);
	}
}
