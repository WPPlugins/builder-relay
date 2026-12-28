<?php
/**
 * Pro capability cards on this plugin’s screens only.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Cloud\Entitlements;
use Nexbrin\BuilderRelay\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog-style cards. Get Pro only when the Pro zip is not active.
 */
class Pro_Cards {

	/**
	 * Connections-tab cards. Not a Dashboard nag. No prices.
	 *
	 * @return void
	 */
	public static function render() {
		$show_teaser = (bool) apply_filters( 'builder_relay_show_pro_teaser', true );
		$plan        = self::plan_snapshot();
		$included    = self::included_label( $plan['plan_label'] );
		$get_pro     = admin_url( 'admin.php?page=builder-relay-get-pro' );

		?>
		<section class="builder-relay-pro-cards" aria-labelledby="br-pro-cards-heading">
			<div class="builder-relay-pro-cards-intro">
				<h2 id="br-pro-cards-heading">
					<?php
					echo $show_teaser
						? esc_html__( 'Pro capabilities', 'builder-relay' )
						: esc_html__( 'Included in your plan', 'builder-relay' );
					?>
				</h2>
				<p>
					<?php
					if ( $show_teaser ) {
						esc_html_e( 'These are optional. Gutenberg pairing in this zip works without Builder Relay Pro and without a Cloud account.', 'builder-relay' );
					} elseif ( '' !== $plan['plan_label'] ) {
						echo esc_html(
							sprintf(
								/* translators: %s: plan_label from Cloud entitlements. */
								__( 'Builder Relay Pro is active. Cloud lists these as included in %s. Gutenberg pairing stays in the free plugin.', 'builder-relay' ),
								$plan['plan_label']
							)
						);
					} else {
						esc_html_e( 'Builder Relay Pro is active on this site. Connect Account to load your Cloud plan label. Gutenberg pairing stays in the free plugin.', 'builder-relay' );
					}
					?>
				</p>
			</div>
			<div class="builder-relay-pro-cards-grid">
				<?php
				self::card(
					__( 'Works with Elementor', 'builder-relay' ),
					__( 'Sync Elementor templates with a paired site.', 'builder-relay' ),
					$show_teaser,
					$get_pro,
					$included
				);
				self::card(
					__( 'Works with Beaver Builder', 'builder-relay' ),
					__( 'Sync Beaver Builder templates and Lite pages with a paired site.', 'builder-relay' ),
					$show_teaser,
					$get_pro,
					$included
				);
				self::card(
					__( 'WordPress page sync', 'builder-relay' ),
					__( 'Import a page when you want a real page on the destination. Templates still refresh into the library.', 'builder-relay' ),
					$show_teaser,
					$get_pro,
					$included
				);
				self::card(
					__( 'Multisite hub', 'builder-relay' ),
					__( 'List network sites and open their Builder Relay pairing screens.', 'builder-relay' ),
					$show_teaser,
					$get_pro,
					$included
				);
				?>
			</div>
		</section>
		<?php
	}

	/**
	 * One capability card.
	 *
	 * @param string $title      Title.
	 * @param string $body       Body.
	 * @param bool   $show_teaser Pro zip is off.
	 * @param string $get_pro    Get Pro URL.
	 * @param string $included   Included label (uses plan_label when Cloud sent one).
	 * @return void
	 */
	private static function card( $title, $body, $show_teaser, $get_pro, $included ) {
		?>
		<article class="builder-relay-card builder-relay-capability-card">
			<div class="builder-relay-pro-card-head">
				<h3><?php echo esc_html( $title ); ?></h3>
				<?php if ( $show_teaser ) : ?>
					<span class="builder-relay-pro-pill"><?php esc_html_e( 'Pro', 'builder-relay' ); ?></span>
				<?php endif; ?>
			</div>
			<p><?php echo esc_html( $body ); ?></p>
			<?php if ( $show_teaser ) : ?>
				<a class="builder-relay-pro-card-link" href="<?php echo esc_url( $get_pro ); ?>"><?php esc_html_e( 'Get Pro', 'builder-relay' ); ?></a>
			<?php else : ?>
				<p class="builder-relay-pro-card-included"><?php echo esc_html( $included ); ?></p>
			<?php endif; ?>
		</article>
		<?php
	}

	/**
	 * Label from Cloud plan_label, never a hard-coded plan name.
	 *
	 * @param string $plan_label Entitlements plan_label.
	 * @return string
	 */
	private static function included_label( $plan_label ) {
		if ( '' !== $plan_label ) {
			return sprintf(
				/* translators: %s: plan_label from Cloud. */
				__( 'Included in %s', 'builder-relay' ),
				$plan_label
			);
		}

		return __( 'Included with Pro', 'builder-relay' );
	}

	/**
	 * Connected entitlements only. Empty when Cloud is down or not Connected.
	 *
	 * @return array{
	 *   plan_label: string,
	 *   max_connections: int|null,
	 *   connections_used: int|null,
	 *   max_servers: int|null,
	 *   max_clients: int|null
	 * }
	 */
	private static function plan_snapshot() {
		$empty = array(
			'plan_label'       => '',
			'max_connections'  => null,
			'connections_used' => null,
			'max_servers'      => null,
			'max_clients'      => null,
		);

		$plugin = Plugin::instance();
		if ( ! $plugin->cloud_settings()->is_connected() ) {
			return $empty;
		}

		$ents = $plugin->cloud_client()->entitlements();
		if ( is_wp_error( $ents ) ) {
			return $empty;
		}

		$raw   = isset( $ents['entitlements'] ) && is_array( $ents['entitlements'] ) ? $ents['entitlements'] : array();
		$usage = isset( $ents['usage'] ) && is_array( $ents['usage'] ) ? $ents['usage'] : array();
		$caps  = Entitlements::normalize( $raw );
		$used  = Entitlements::normalize_usage( $usage );

		return array(
			'plan_label'       => isset( $ents['plan_label'] ) ? sanitize_text_field( (string) $ents['plan_label'] ) : '',
			'max_connections'  => isset( $caps['max_connections'] ) ? (int) $caps['max_connections'] : null,
			'connections_used' => isset( $used['connections'] ) ? (int) $used['connections'] : null,
			'max_servers'      => isset( $caps['max_servers'] ) ? (int) $caps['max_servers'] : null,
			'max_clients'      => isset( $caps['max_clients'] ) ? (int) $caps['max_clients'] : null,
		);
	}
}
