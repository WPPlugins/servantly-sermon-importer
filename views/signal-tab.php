<?php
/**
 * WhoKnew Signal™ upsell tab — "Notify Your Congregation".
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the Signal upsell tab.
 */
function servantly_si_render_signal_tab(): void {
	$wporg_signal = 'https://wordpress.org/plugins/whoknew-signal-push-notifications/';
	$signal_site  = 'https://whoknew.io/whoknew-signal/';
	?>
<div class="servantly-signal-upsell">
	<div class="servantly-signal-wrap">
		<div class="servantly-signal-accent-bar" aria-hidden="true"></div>
		<div class="servantly-signal-inner">
			<header class="servantly-signal-header">
				<div class="servantly-signal-eyebrow">
					<span class="servantly-signal-eyebrow-bar" aria-hidden="true"></span>
					<span class="servantly-signal-eyebrow-label"><?php esc_html_e( 'WhoKnew Signal', 'servantly-sermon-importer' ); ?></span>
				</div>
				<h2 class="servantly-signal-title">
					<?php
					echo wp_kses(
						__( 'Your Congregation Leaves Sunday. <em>Your Sermons Shouldn\'t.</em>', 'servantly-sermon-importer' ),
						array( 'em' => array() )
					);
					?>
				</h2>
				<p class="servantly-signal-subtitle">
					<?php esc_html_e( 'When this plugin publishes a new sermon, Signal automatically pushes it to every subscriber — iPhone, Android, every browser. Free, no SaaS, no Firebase. Your subscribers stay on your server.', 'servantly-sermon-importer' ); ?>
				</p>
			</header>

			<div class="servantly-signal-body">
				<div class="servantly-signal-col-left">
					<article class="servantly-signal-story">
						<div class="servantly-signal-story-inner">
							<div class="servantly-signal-story-eyebrow"><?php esc_html_e( 'Why we built it', 'servantly-sermon-importer' ); ?></div>
							<p>
								<?php esc_html_e( 'We were paying OneSignal $228 a year to send push notifications from a single WordPress site. One day we actually looked at how it worked — and it bothered us. Every subscriber we\'d earned was stored on their servers. If they raised prices, we\'d either pay up or lose the entire list.', 'servantly-sermon-importer' ); ?>
							</p>
							<p>
								<?php esc_html_e( 'We looked at the "self-hosted" alternatives, but they all ran on Firebase behind the scenes. Most of them charged extra just to support iPhones. So we built our own — and within a week of switching, delivery rate went up and the bill went away.', 'servantly-sermon-importer' ); ?>
							</p>
							<p class="servantly-signal-stat">
								<strong>$228</strong>
								<span><?php esc_html_e( 'per year with OneSignal vs.', 'servantly-sermon-importer' ); ?></span>
								<strong>$0</strong>
								<span><?php esc_html_e( 'with Signal — same site, same subscribers, better delivery.', 'servantly-sermon-importer' ); ?></span>
							</p>
						</div>
					</article>
				</div>

				<div class="servantly-signal-col-right">
					<div class="servantly-signal-values">
						<div class="servantly-signal-value-card">
							<span class="servantly-signal-value-icon" aria-hidden="true">📣</span>
							<div class="servantly-signal-value-name"><?php esc_html_e( 'Auto-notify on sermon publish', 'servantly-sermon-importer' ); ?></div>
							<p class="servantly-signal-value-desc"><?php esc_html_e( 'Every sermon this plugin creates triggers a push to every subscriber automatically. Free.', 'servantly-sermon-importer' ); ?></p>
						</div>
						<div class="servantly-signal-value-card">
							<span class="servantly-signal-value-icon" aria-hidden="true">📱</span>
							<div class="servantly-signal-value-name"><?php esc_html_e( 'iOS, Android, every browser', 'servantly-sermon-importer' ); ?></div>
							<p class="servantly-signal-value-desc"><?php esc_html_e( 'Chrome, Safari, Firefox, Edge — including iPhone. No app store required.', 'servantly-sermon-importer' ); ?></p>
						</div>
						<div class="servantly-signal-value-card servantly-signal-value-card--wide">
							<span class="servantly-signal-value-icon" aria-hidden="true">🔒</span>
							<div class="servantly-signal-value-name"><?php esc_html_e( 'Your subscribers, your server', 'servantly-sermon-importer' ); ?></div>
							<p class="servantly-signal-value-desc"><?php esc_html_e( 'No Firebase, no relay, no SaaS. Every subscriber token lives in your WordPress database — not on someone else\'s servers.', 'servantly-sermon-importer' ); ?></p>
						</div>
					</div>

					<blockquote class="servantly-signal-quote">
						<?php esc_html_e( '"Within a week of switching, we\'d cut our costs from $228 a year to next to nothing, and our delivery rate actually went up."', 'servantly-sermon-importer' ); ?>
						<cite><?php esc_html_e( 'J. Moody, Founder of WhoKnew™', 'servantly-sermon-importer' ); ?></cite>
					</blockquote>

					<div class="servantly-signal-cta-row">
						<a class="servantly-signal-btn servantly-signal-btn--primary" href="<?php echo esc_url( $wporg_signal ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Download Free', 'servantly-sermon-importer' ); ?>
						</a>
						<a class="servantly-signal-btn servantly-signal-btn--secondary" href="<?php echo esc_url( $signal_site ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'See How It Works', 'servantly-sermon-importer' ); ?>
						</a>
					</div>
					<p class="servantly-signal-foot">
						<?php esc_html_e( 'Free forever. Unlimited subscribers. No credit card.', 'servantly-sermon-importer' ); ?>
					</p>
				</div>
			</div>
		</div>
	</div>
</div>
	<?php
}
