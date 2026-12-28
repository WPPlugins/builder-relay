<?php
/**
 * Plugin Name:       Builder Relay
 * Plugin URI:        https://nexbrin.com/products/builders/builder-relay/
 * Description:       Share Gutenberg block patterns and synced blocks between WordPress sites.
 * Version:           0.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Nexbrin
 * Author URI:        https://nexbrin.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       builder-relay
 * Domain Path:       /languages
 *
 * @package Nexbrin\BuilderRelay
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'BUILDER_RELAY_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-warning"><p>';
			echo esc_html__( 'Another copy of Builder Relay is already active. Keep one folder named builder-relay and deactivate the extra copy (GitHub zips often unpack as builder-relay-BR-2-…).', 'builder-relay' );
			echo '</p></div>';
		}
	);
	return;
}

define( 'BUILDER_RELAY_VERSION', '0.3.0' );
define( 'BUILDER_RELAY_FILE', __FILE__ );
define( 'BUILDER_RELAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'BUILDER_RELAY_URL', plugin_dir_url( __FILE__ ) );
define( 'BUILDER_RELAY_SLUG', 'builder-relay' );
define( 'BUILDER_RELAY_PRODUCT_ID', 'builder-relay' );

require_once BUILDER_RELAY_DIR . 'src/Autoloader.php';

Nexbrin\BuilderRelay\Autoloader::register();

register_activation_hook( BUILDER_RELAY_FILE, array( 'Nexbrin\BuilderRelay\Installer', 'activate' ) );
register_deactivation_hook( BUILDER_RELAY_FILE, array( 'Nexbrin\BuilderRelay\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		Nexbrin\BuilderRelay\Plugin::instance()->boot();
	}
);
