<?php
/**
 * WhoKnew Shield™ upsell tab — “Protect Your Church”.
 *
 * @package Servantly_Sermon_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output the Shield upsell tab.
 */
function servantly_si_render_shield_tab(): void {
	$wporg_shield = 'https://wordpress.org/plugins/whoknew-shield/';
	$shield_site  = 'https://whoknew.io/whoknew-shield/';
	?>
<div class="servantly-shield-upsell">
	<div class="servantly-shield-wrap">
		<div class="servantly-shield-accent-bar" aria-hidden="true"></div>
		<div class="servantly-shield-inner">
			<header class="servantly-shield-header">
				<div class="servantly-shield-eyebrow">
					<span class="servantly-shield-eyebrow-bar" aria-hidden="true"></span>
					<span class="servantly-shield-eyebrow-label"><?php esc_html_e( 'WhoKnew Shield', 'servantly-sermon-importer' ); ?></span>
				</div>
				<h2 class="servantly-shield-title">
					<?php
					echo wp_kses(
						__( 'Your Church Staff Is <em>Being Targeted</em> Right Now', 'servantly-sermon-importer' ),
						array( 'em' => array() )
					);
					?>
				</h2>
				<p class="servantly-shield-subtitle">
					<?php esc_html_e( 'Every email address, phone number, and physical address on your church website is being harvested by bots — the same bots behind spam calls, phishing emails, and junk mail floods.', 'servantly-sermon-importer' ); ?>
				</p>
			</header>

			<div class="servantly-shield-body">
				<div class="servantly-shield-col-left">
					<article class="servantly-shield-story">
						<div class="servantly-shield-story-inner">
							<div class="servantly-shield-story-eyebrow"><?php esc_html_e( 'Why this matters', 'servantly-sermon-importer' ); ?></div>
							<p>
								<?php esc_html_e( 'Pastor’s email. Office phone number. The address where your children’s ministry meets every Wednesday night. It’s all sitting in your page source code, readable by every scraper that crawls the web.', 'servantly-sermon-importer' ); ?>
							</p>
							<p>
								<?php esc_html_e( 'Wordfence won’t stop them — in a real 30-day test, Wordfence recorded zero threats while WhoKnew Shield™ intercepted 491. Not because there were no attacks. Because Shield caught them before Wordfence ever saw them.', 'servantly-sermon-importer' ); ?>
							</p>
							<p class="servantly-shield-stat">
								<strong>491</strong>
								<span><?php esc_html_e( 'interceptions vs.', 'servantly-sermon-importer' ); ?></span>
								<strong>0</strong>
								<span><?php esc_html_e( 'recorded by Wordfence in the same window — same site, same month.', 'servantly-sermon-importer' ); ?></span>
							</p>
						</div>
					</article>
				</div>

				<div class="servantly-shield-col-right">
					<div class="servantly-shield-values">
						<div class="servantly-shield-value-card">
							<span class="servantly-shield-value-icon" aria-hidden="true">🔒</span>
							<div class="servantly-shield-value-name"><?php esc_html_e( 'Military-grade encryption', 'servantly-sermon-importer' ); ?></div>
							<p class="servantly-shield-value-desc"><?php esc_html_e( 'Bots see unreadable gibberish instead of your staff contacts.', 'servantly-sermon-importer' ); ?></p>
						</div>
						<div class="servantly-shield-value-card">
							<span class="servantly-shield-value-icon" aria-hidden="true">🪤</span>
							<div class="servantly-shield-value-name"><?php esc_html_e( 'Scraper Trap™ honeypots', 'servantly-sermon-importer' ); ?></div>
							<p class="servantly-shield-value-desc"><?php esc_html_e( 'Catches and blocks bots automatically, before they finish harvesting.', 'servantly-sermon-importer' ); ?></p>
						</div>
						<div class="servantly-shield-value-card servantly-shield-value-card--wide">
							<span class="servantly-shield-value-icon" aria-hidden="true">🌐</span>
							<div class="servantly-shield-value-name"><?php esc_html_e( '16 million bad IPs', 'servantly-sermon-importer' ); ?></div>
							<p class="servantly-shield-value-desc"><?php esc_html_e( 'Known bad addresses blocked before they ever knock on your site.', 'servantly-sermon-importer' ); ?></p>
						</div>
					</div>

					<blockquote class="servantly-shield-quote">
						<?php esc_html_e( '“We caught 47 scrapers in the first 24 hours. Spam dropped to nearly zero within weeks.”', 'servantly-sermon-importer' ); ?>
						<cite><?php esc_html_e( 'WhoKnew Shield user', 'servantly-sermon-importer' ); ?></cite>
					</blockquote>

					<div class="servantly-shield-cta-row">
						<a class="servantly-shield-btn servantly-shield-btn--primary" href="<?php echo esc_url( $wporg_shield ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Download Free', 'servantly-sermon-importer' ); ?>
						</a>
						<a class="servantly-shield-btn servantly-shield-btn--secondary" href="<?php echo esc_url( $shield_site ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'See How It Works', 'servantly-sermon-importer' ); ?>
						</a>
					</div>
					<p class="servantly-shield-foot">
						<?php esc_html_e( 'Free trial available. No credit card. Takes 2 minutes to activate.', 'servantly-sermon-importer' ); ?>
					</p>
				</div>
			</div>
		</div>
	</div>
</div>
	<?php
}
