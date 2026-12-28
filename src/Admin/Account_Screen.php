<?php
/**
 * Shared Connect / Upgrade account screen.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Cloud\Hosts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Account screen markup and assets.
 */
class Account_Screen {

	/**
	 * Enqueue CSS/JS for this screen.
	 *
	 * @param bool $on_screen Whether the current hook is this screen.
	 * @return void
	 */
	public static function enqueue( $on_screen ) {
		if ( ! $on_screen ) {
			return;
		}

		Assets::enqueue_style();

		$js = BUILDER_RELAY_DIR . 'assets/admin/cloud.js';
		wp_enqueue_script(
			'builder-relay-cloud',
			BUILDER_RELAY_URL . 'assets/admin/cloud.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : BUILDER_RELAY_VERSION,
			true
		);

		$has_pro = defined( 'BUILDER_RELAY_PRO_VERSION' );
		$app_url = Hosts::app_url();

		wp_localize_script(
			'builder-relay-cloud',
			'builderRelayCloud',
			array(
				'root'   => esc_url_raw( rest_url( 'builder-relay/v1/' ) ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'appUrl' => esc_url_raw( $app_url ),
				'i18n'   => array(
					'connect'          => __( 'Connect', 'builder-relay' ),
					'openCloud'        => __( 'Open Builder Relay Cloud', 'builder-relay' ),
					'consentRequired'  => __( 'Check the consent box before connecting.', 'builder-relay' ),
					'connecting'       => __( 'Starting…', 'builder-relay' ),
					'polling'          => __( 'Complete Connect in the Builder Relay Cloud tab that opened. This page updates when you finish.', 'builder-relay' ),
					'disconnect'       => __( 'Disconnect', 'builder-relay' ),
					'connected'        => __( 'Connected', 'builder-relay' ),
					'notConnected'     => __( 'Not connected', 'builder-relay' ),
					'disconnected'     => __( 'Disconnected. Local Gutenberg pairing still works.', 'builder-relay' ),
					'notConnectedHint' => $has_pro
						? __( 'Not connected. Connect Account is free. Gutenberg pairing also works without Cloud.', 'builder-relay' )
						: __( 'Not connected. Connect Account is free — Builder Relay Pro is not required. Gutenberg pairing also works without Cloud.', 'builder-relay' ),
					'notConnectedMock' => __( 'Not connected. Debug Cloud mock starts after you click Connect (free plugin; Pro not required).', 'builder-relay' ),
					/* translators: %s: Account email or store name. */
					'connectedAs'      => __( "You're connected as %s.", 'builder-relay' ),
					/* translators: %s: Plan label from Cloud. */
					'plan'             => __( 'Plan: %s', 'builder-relay' ),
					/* translators: %s: Maximum connections from entitlements. */
					'sitePairs'        => __( 'Connections allowed on this plan: %s', 'builder-relay' ),
					/* translators: %s: Maximum servers from entitlements. */
					'maxServers'       => __( 'Servers: %s', 'builder-relay' ),
					/* translators: %s: Maximum clients from entitlements. */
					'maxClients'       => __( 'Clients: %s', 'builder-relay' ),
					'resync'           => __( 'Resync from Cloud', 'builder-relay' ),
					'resyncOk'         => __( 'Cloud pairs were applied.', 'builder-relay' ),
				),
			)
		);
	}

	/**
	 * Status card + Pro card.
	 *
	 * @return void
	 */
	public static function render() {
		$has_pro = defined( 'BUILDER_RELAY_PRO_VERSION' );
		?>
		<div class="wrap builder-relay-wrap builder-relay-account-wrap">
			<h1 class="screen-reader-text"><?php esc_html_e( 'Nexbrin Cloud', 'builder-relay' ); ?></h1>

			<section class="builder-relay-card builder-relay-account" id="builder-relay-cloud" aria-labelledby="br-cloud-status-heading">
				<div class="builder-relay-account-row">
					<p id="br-cloud-status-heading" class="builder-relay-account-status">
						<?php esc_html_e( 'Status:', 'builder-relay' ); ?>
						<strong id="br-cloud-status-badge" class="builder-relay-status-pending"><?php esc_html_e( 'Loading…', 'builder-relay' ); ?></strong>
					</p>
					<a class="button" id="br-cloud-my-account" href="<?php echo esc_url( Hosts::app_url() ); ?>" target="_blank" rel="noopener noreferrer" hidden>
						<?php esc_html_e( 'My Account', 'builder-relay' ); ?>
					</a>
				</div>

				<p id="br-cloud-account-line" class="builder-relay-account-email"></p>
				<p id="br-cloud-plan" hidden></p>
				<p id="br-cloud-status" class="builder-relay-empty" hidden></p>

				<div id="br-cloud-disconnected-panel">
					<p>
						<?php
						if ( $has_pro ) {
							esc_html_e( 'Connect Account is part of free Builder Relay (Pro is not required to connect). Gutenberg pairing is local and does not need Cloud.', 'builder-relay' );
						} else {
							esc_html_e( 'Connect Account is free — Builder Relay Pro is not required. Gutenberg pairing between two WordPress sites also works without Cloud. After Connect, Nexbrin Cloud can show which sites serve or receive and how often a client pulled.', 'builder-relay' );
						}
						?>
					</p>
					<p class="builder-relay-empty">
						<?php esc_html_e( 'If you connect, this site sends its URL, site name, and site identifier to Nexbrin Cloud. No WordPress password, pattern content, customers, or admin email. Hosts and legal URLs are listed read-only under Settings.', 'builder-relay' ); ?>
						<?php
						echo ' ';
						$terms   = Hosts::terms_url();
						$privacy = Hosts::privacy_policy_url();
						echo wp_kses(
							sprintf(
								/* translators: 1: Terms of Service link, 2: Privacy Policy link. */
								__( 'Read the %1$s and %2$s before connecting.', 'builder-relay' ),
								'<a href="' . esc_url( $terms ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms of Service', 'builder-relay' ) . '</a>',
								'<a href="' . esc_url( $privacy ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'builder-relay' ) . '</a>'
							),
							array(
								'a' => array(
									'href'   => array(),
									'target' => array(),
									'rel'    => array(),
								),
							)
						);
						?>
					</p>
					<p class="builder-relay-consent">
						<label for="br-cloud-consent">
							<input type="checkbox" id="br-cloud-consent" value="1" />
							<?php esc_html_e( 'I consent to connect this site to Nexbrin Cloud.', 'builder-relay' ); ?>
						</label>
					</p>
					<p>
						<button type="button" class="button button-primary" id="br-cloud-connect" disabled><?php esc_html_e( 'Connect', 'builder-relay' ); ?></button>
					</p>
					<div id="br-cloud-pairing" hidden></div>
				</div>

				<div id="br-cloud-connected-panel" hidden>
					<?php if ( $has_pro ) : ?>
						<p>
							<button type="button" class="button" id="br-cloud-resync"><?php esc_html_e( 'Resync from Cloud', 'builder-relay' ); ?></button>
						</p>
					<?php endif; ?>
					<p class="builder-relay-empty">
						<?php
						if ( $has_pro ) {
							esc_html_e( 'This site shares its connections with Nexbrin Cloud. Open My Account to pick serve or receive, invite another account, and see pull counts. Extra pairs created in Cloud appear here automatically.', 'builder-relay' );
						} else {
							esc_html_e( 'This site shares its connections with Nexbrin Cloud (URL, site name, and pair list — not tokens or passwords). Open My Account to pick which sites serve or receive and to see how often clients pulled.', 'builder-relay' );
						}
						?>
					</p>
					<div class="builder-relay-account-row builder-relay-account-disconnect">
						<p><?php esc_html_e( 'Want to disconnect for any reason?', 'builder-relay' ); ?></p>
						<button type="button" class="button" id="br-cloud-disconnect"><?php esc_html_e( 'Disconnect', 'builder-relay' ); ?></button>
					</div>
				</div>
			</section>

			<section class="builder-relay-card builder-relay-upgrade-panel" aria-labelledby="builder-relay-upgrade-title">
				<div class="builder-relay-upgrade-copy">
					<p class="builder-relay-upgrade-kicker">
						<?php
						echo $has_pro
							? esc_html__( 'Pro is active', 'builder-relay' )
							: esc_html__( 'Builder Relay Pro', 'builder-relay' );
						?>
					</p>
					<h2 id="builder-relay-upgrade-title">
						<?php
						echo $has_pro
							? esc_html__( 'Builder Relay Pro is active on this site', 'builder-relay' )
							: esc_html__( 'Pro adds more builders, page sync, and Multisite', 'builder-relay' );
						?>
					</h2>
					<p>
						<?php
						if ( $has_pro ) {
							esc_html_e( 'Gutenberg pairing stays local. Pro adds Elementor and Beaver Builder support, plus Multisite and page sync. Cloud never disables pairs you already have.', 'builder-relay' );
						} else {
							esc_html_e( 'This plugin already includes complete Gutenberg pairing. Builder Relay Pro adds support for Elementor and Beaver Builder, plus Multisite and page sync.', 'builder-relay' );
						}
						?>
					</p>
					<ul class="builder-relay-upgrade-points">
						<li><?php esc_html_e( 'Works with Elementor', 'builder-relay' ); ?></li>
						<li><?php esc_html_e( 'Works with Beaver Builder', 'builder-relay' ); ?></li>
						<li><?php esc_html_e( 'WordPress page sync', 'builder-relay' ); ?></li>
						<li><?php esc_html_e( 'Multisite hub', 'builder-relay' ); ?></li>
					</ul>
					<p class="builder-relay-upgrade-actions">
						<a class="builder-relay-upgrade-cta" href="https://nexbrin.com" target="_blank" rel="noopener noreferrer">
							<?php
							echo $has_pro
								? esc_html__( 'Open nexbrin.com', 'builder-relay' )
								: esc_html__( 'Upgrade now', 'builder-relay' );
							?>
						</a>
					</p>
				</div>
				<div class="builder-relay-upgrade-visual" aria-hidden="true">
					<svg viewBox="0 0 320 220" width="320" height="220" focusable="false">
						<defs>
							<linearGradient id="br-upgrade-glow" x1="0" y1="0" x2="1" y2="1">
								<stop offset="0%" stop-color="#2271b1" stop-opacity="0.16"/>
								<stop offset="100%" stop-color="#00a32a" stop-opacity="0.08"/>
							</linearGradient>
						</defs>
						<rect x="8" y="18" width="304" height="184" rx="16" fill="url(#br-upgrade-glow)"/>
						<rect x="24" y="40" width="118" height="96" rx="10" fill="#fff" stroke="#2271b1" stroke-width="2"/>
						<rect x="24" y="40" width="118" height="22" rx="10" fill="#2271b1"/>
						<circle cx="36" cy="51" r="3" fill="#72aee6"/>
						<circle cx="46" cy="51" r="3" fill="#72aee6"/>
						<rect x="36" y="74" width="44" height="8" rx="3" fill="#2271b1"/>
						<rect x="36" y="90" width="90" height="6" rx="3" fill="#dcdcde"/>
						<rect x="36" y="104" width="72" height="6" rx="3" fill="#e7e7e8"/>
						<text x="83" y="150" text-anchor="middle" font-size="12" font-weight="700" fill="#135e96">A</text>
						<rect x="178" y="64" width="118" height="96" rx="10" fill="#fff" stroke="#1d2327" stroke-width="2"/>
						<rect x="178" y="64" width="118" height="22" rx="10" fill="#1d2327"/>
						<circle cx="190" cy="75" r="3" fill="#a7aaad"/>
						<circle cx="200" cy="75" r="3" fill="#a7aaad"/>
						<rect x="190" y="98" width="44" height="8" rx="3" fill="#1d2327"/>
						<rect x="190" y="114" width="90" height="6" rx="3" fill="#dcdcde"/>
						<rect x="190" y="128" width="72" height="6" rx="3" fill="#e7e7e8"/>
						<text x="237" y="176" text-anchor="middle" font-size="12" font-weight="700" fill="#1d2327">B</text>
						<path d="M146 84c12-18 28-18 40 0" fill="none" stroke="#2271b1" stroke-width="3" stroke-linecap="round"/>
						<path d="M178 78l10 6-8 8" fill="none" stroke="#2271b1" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
						<circle cx="160" cy="72" r="10" fill="#2271b1"/>
						<path d="M156 72h8M160 68v8" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
					</svg>
				</div>
			</section>
		</div>
		<?php
	}
}
