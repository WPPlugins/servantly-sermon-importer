<?php
/**
 * API / import error log tab — recent YouTube JSON error bodies for debugging.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the API log tab.
 */
function servantly_si_render_api_log_tab(): void {
	$entries = SERVANTLY_SI_API_Error_Log::get_all();

	/**
	 * Pretty-print JSON for display; fall back to raw string.
	 *
	 * @param string $raw Response body.
	 * @return string
	 */
	$format_body = static function ( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$data = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $data ) ) {
			return $raw;
		}
		$enc = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $enc ) ? $enc : $raw;
	};

	?>
<h2><?php esc_html_e( 'API & import error log', 'servantly-sermon-importer' ); ?></h2>
<p class="description">
	<?php esc_html_e( 'Recent failures from the YouTube Data API (imports, live checks, and configuration). Raw response bodies are stored so you can read Google’s error reasons (e.g. quotaExceeded, keyInvalid). API keys in stored text are redacted.', 'servantly-sermon-importer' ); ?>
</p>

	<?php if ( isset( $_GET['cleared'] ) && '1' === $_GET['cleared'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Log cleared.', 'servantly-sermon-importer' ); ?></p></div>
<?php endif; ?>

<form method="post" style="margin:1em 0;" onsubmit="return confirm('<?php echo esc_js( __( 'Clear all log entries?', 'servantly-sermon-importer' ) ); ?>');">
	<?php wp_nonce_field( 'servantly_si_clear_api_log' ); ?>
	<input type="hidden" name="servantly_si_clear_api_log" value="1" />
	<?php
	submit_button( __( 'Clear log', 'servantly-sermon-importer' ), 'delete', 'submit', false );
	?>
</form>

	<?php if ( empty( $entries ) ) : ?>
	<p><?php esc_html_e( 'No errors recorded yet.', 'servantly-sermon-importer' ); ?></p>
	<?php else : ?>
	<table class="widefat striped" style="table-layout:fixed;">
		<thead>
			<tr>
				<th scope="col" style="width:11em;"><?php esc_html_e( 'Time (site)', 'servantly-sermon-importer' ); ?></th>
				<th scope="col" style="width:8em;"><?php esc_html_e( 'HTTP', 'servantly-sermon-importer' ); ?></th>
				<th scope="col" style="width:12em;"><?php esc_html_e( 'Context', 'servantly-sermon-importer' ); ?></th>
				<th scope="col" style="width:10em;"><?php esc_html_e( 'Code', 'servantly-sermon-importer' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Message and response body', 'servantly-sermon-importer' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $entries as $row ) : ?>
			<?php
			$http   = isset( $row['http'] ) ? (int) $row['http'] : 0;
			$body   = isset( $row['body'] ) ? (string) $row['body'] : '';
			$pretty = $format_body( $body );
			?>
			<tr>
				<td>
					<code style="font-size:11px;"><?php echo esc_html( $row['time'] ?? '—' ); ?></code>
				</td>
				<td><?php echo $http > 0 ? (int) $http : '—'; ?></td>
				<td><code style="font-size:11px;word-break:break-all;"><?php echo esc_html( $row['context'] ?? '—' ); ?></code></td>
				<td><code style="font-size:11px;word-break:break-all;"><?php echo esc_html( $row['code'] ?? '—' ); ?></code></td>
				<td>
					<div style="margin-bottom:6px;"><?php echo esc_html( $row['message'] ?? '' ); ?></div>
					<?php if ( '' !== $pretty ) : ?>
						<details>
							<summary style="cursor:pointer;"><?php esc_html_e( 'Response body (JSON)', 'servantly-sermon-importer' ); ?></summary>
							<pre style="max-height:240px;overflow:auto;font-size:11px;white-space:pre-wrap;word-break:break-word;background:#f6f7f7;padding:8px;border:1px solid #c3c4c7;margin-top:6px;"><?php echo esc_html( $pretty ); ?></pre>
						</details>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>
	<?php
}
