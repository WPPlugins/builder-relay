<?php
/**
 * Optional Cloud signup cards on this plugin’s screens only.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attract Connect / consent. Gutenberg pairing stays local.
 */
class Cloud_Cards {

	/**
	 * Connections-tab Cloud row. Not a Dashboard nag. No prices.
	 *
	 * @return void
	 */
	public static function render() {
		$connected = Plugin::instance()->cloud_settings()->is_connected();
		$account   = Plugin::instance()->cloud_settings()->account();
		$plan      = isset( $account['plan_label'] ) ? sanitize_text_field( (string) $account['plan_label'] ) : '';
		$connect   = admin_url( 'admin.php?page=builder-relay-connect' );
		?>
		<section class="builder-relay-pro-cards" aria-labelledby="br-cloud-cards-heading">
			<div class="builder-relay-pro-cards-intro">
				<h2 id="br-cloud-cards-heading"><?php esc_html_e( 'Cloud capabilities', 'builder-relay' ); ?></h2>
				<p>
					<?php
					if ( $connected ) {
						if ( '' !== $plan ) {
							echo esc_html(
								sprintf(
									/* translators: %s: plan_label from Cloud. */
									__( 'This site is connected to Nexbrin Cloud (%s). Gutenberg pairing still works if you disconnect.', 'builder-relay' ),
									$plan
								)
							);
						} else {
							esc_html_e( 'This site is connected to Nexbrin Cloud. Gutenberg pairing still works if you disconnect.', 'builder-relay' );
						}
					} else {
						esc_html_e( 'These Cloud services are optional and work from free Builder Relay — Pro is not required to Connect. Gutenberg pairing between two WordPress sites also works without an account.', 'builder-relay' );
					}
					?>
				</p>
			</div>
			<div class="builder-relay-pro-cards-grid">
				<?php
				self::card(
					__( 'Choose client and server', 'builder-relay' ),
					__( 'After you sign up, pick which of your WordPress sites serve a library and which receive. You only see sites on your Cloud account.', 'builder-relay' ),
					$connected,
					$connect,
					$plan
				);
				self::card(
					__( 'See pull activity', 'builder-relay' ),
					__( 'Cloud can show how often a client pulled from a library. Pairing and refresh still run on your WordPress sites.', 'builder-relay' ),
					$connected,
					$connect,
					$plan
				);
				self::card(
					__( 'One login, every site', 'builder-relay' ),
					__( 'Create a Nexbrin Cloud account, then Connect each WordPress site. Later you can invite another account to pair across logins.', 'builder-relay' ),
					$connected,
					$connect,
					$plan
				);
				?>
			</div>
		</section>
		<?php
	}

	/**
	 * One Cloud card.
	 *
	 * @param string $title     Title.
	 * @param string $body      Body.
	 * @param bool   $connected Site has a store_token.
	 * @param string $connect   Connect Account URL.
	 * @param string $plan      plan_label or empty.
	 * @return void
	 */
	private static function card( $title, $body, $connected, $connect, $plan ) {
		?>
		<article class="builder-relay-card builder-relay-capability-card">
			<div class="builder-relay-pro-card-head">
				<h3><?php echo esc_html( $title ); ?></h3>
				<?php if ( ! $connected ) : ?>
					<span class="builder-relay-cloud-pill"><?php esc_html_e( 'Cloud', 'builder-relay' ); ?></span>
				<?php endif; ?>
			</div>
			<p><?php echo esc_html( $body ); ?></p>
			<?php if ( $connected ) : ?>
				<p class="builder-relay-pro-card-included">
					<?php
					if ( '' !== $plan ) {
						echo esc_html(
							sprintf(
								/* translators: %s: plan_label from Cloud. */
								__( 'Included in %s', 'builder-relay' ),
								$plan
							)
						);
					} else {
						esc_html_e( 'Connected', 'builder-relay' );
					}
					?>
				</p>
			<?php else : ?>
				<a class="builder-relay-pro-card-link" href="<?php echo esc_url( $connect ); ?>"><?php esc_html_e( 'Connect free', 'builder-relay' ); ?></a>
			<?php endif; ?>
		</article>
		<?php
	}
}
