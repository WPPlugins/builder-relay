<?php
/**
 * Plugin bootstrap.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay;

use Nexbrin\BuilderRelay\Adapters\Gutenberg_Adapter;
use Nexbrin\BuilderRelay\Adapters\Gutenberg_Blocks;
use Nexbrin\BuilderRelay\Adapters\Registry;
use Nexbrin\BuilderRelay\Admin\Admin_Page;
use Nexbrin\BuilderRelay\Admin\Cloud_Page;
use Nexbrin\BuilderRelay\Admin\Pattern_Library;
use Nexbrin\BuilderRelay\Admin\Pro_Page;
use Nexbrin\BuilderRelay\Cloud\Client as Cloud_Client;
use Nexbrin\BuilderRelay\Cloud\Commands_Controller;
use Nexbrin\BuilderRelay\Cloud\Mock_Gateway;
use Nexbrin\BuilderRelay\Cloud\Rest_Controller as Cloud_Rest_Controller;
use Nexbrin\BuilderRelay\Cloud\Settings as Cloud_Settings;
use Nexbrin\BuilderRelay\Cloud\Store_Sync;
use Nexbrin\BuilderRelay\Cloud\Traffic_Reporter;
use Nexbrin\BuilderRelay\Cloud\Wake_Auth;
use Nexbrin\BuilderRelay\Connections\Inbound_Tokens;
use Nexbrin\BuilderRelay\Connections\Pairing;
use Nexbrin\BuilderRelay\Connections\Remote_Client;
use Nexbrin\BuilderRelay\Connections\Store;
use Nexbrin\BuilderRelay\Connections\Sync_Policy;
use Nexbrin\BuilderRelay\REST\Admin_Controller;
use Nexbrin\BuilderRelay\REST\Inbound_Controller;
use Nexbrin\BuilderRelay\Security\Encryption;
use Nexbrin\BuilderRelay\Security\Ssrf_Guard;
use Nexbrin\BuilderRelay\Security\Token_Hasher;
use Nexbrin\BuilderRelay\Settings\Repository;
use Nexbrin\BuilderRelay\Sync\Catalog_Cache;
use Nexbrin\BuilderRelay\Sync\Logger;
use Nexbrin\BuilderRelay\Sync\Media_Service;
use Nexbrin\BuilderRelay\Sync\Package;
use Nexbrin\BuilderRelay\Sync\Pipeline;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main plugin.
 */
class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Policy.
	 *
	 * @var Sync_Policy
	 */
	private $policy;

	/**
	 * Catalog cache.
	 *
	 * @var Catalog_Cache
	 */
	private $catalog;

	/**
	 * Cloud settings.
	 *
	 * @var Cloud_Settings
	 */
	private $cloud_settings;

	/**
	 * Cloud client.
	 *
	 * @var Cloud_Client
	 */
	private $cloud_client;

	/**
	 * Singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot.
	 *
	 * @return void
	 */
	public function boot() {
		Installer::maybe_install();
		$this->wire();
	}

	/**
	 * Registry (Pro registers extra adapters here).
	 *
	 * @return Registry
	 */
	public function registry() {
		return $this->registry;
	}

	/**
	 * Settings.
	 *
	 * @return Repository
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Connection store.
	 *
	 * @return Store
	 */
	public function store() {
		return $this->store;
	}

	/**
	 * Cloud settings.
	 *
	 * @return Cloud_Settings
	 */
	public function cloud_settings() {
		return $this->cloud_settings;
	}

	/**
	 * Cloud client.
	 *
	 * @return Cloud_Client
	 */
	public function cloud_client() {
		return $this->cloud_client;
	}

	/**
	 * Wire services and hooks.
	 *
	 * @return void
	 */
	private function wire() {
		$encryption = new Encryption();
		$hasher     = new Token_Hasher();
		$guard      = new Ssrf_Guard();
		$settings   = new Repository();
		$store      = new Store( $encryption );
		$pairing    = new Pairing( $hasher );
		$tokens     = new Inbound_Tokens( $hasher );
		$policy     = new Sync_Policy( $settings );
		$remote     = new Remote_Client( $guard, $settings );
		$package    = new Package();
		$blocks     = new Gutenberg_Blocks();
		$registry   = new Registry();
		$logger     = new Logger();
		$media      = new Media_Service( $remote );
		$pipeline   = new Pipeline( $registry, $package, $media, $logger );
		$catalog    = new Catalog_Cache( $store, $remote, $policy, $pipeline );
		$catalog->hook();

		$registry->register( new Gutenberg_Adapter( $blocks, $package ) );

		/**
		 * Register extra adapters (Pro only — not in this zip).
		 *
		 * @param Registry $registry Registry.
		 */
		do_action( 'builder_relay_register_adapters', $registry );

		$this->registry = $registry;
		$this->settings = $settings;
		$this->store    = $store;
		$this->policy   = $policy;
		$this->catalog  = $catalog;

		$inbound = new Inbound_Controller( $pairing, $tokens, $policy, $registry, $package );
		$admin   = new Admin_Controller( $store, $pairing, $remote, $settings, $policy, $guard, $registry, $pipeline, $package, $logger, $catalog );

		$cloud_settings = new Cloud_Settings( $encryption );
		$cloud_client   = new Cloud_Client( $cloud_settings, new Mock_Gateway() );
		$store_sync     = new Store_Sync( $store, $cloud_settings, $cloud_client );
		$cloud_rest     = new Cloud_Rest_Controller( $cloud_settings, $cloud_client, $store_sync );
		$wake_auth      = new Wake_Auth( $cloud_settings );
		$commands       = new Commands_Controller( $wake_auth );
		$traffic        = new Traffic_Reporter( $cloud_settings, $cloud_client );

		$this->cloud_settings = $cloud_settings;
		$this->cloud_client   = $cloud_client;

		$store_sync->hook();
		$traffic->hook();

		add_action( 'rest_api_init', array( $inbound, 'register' ) );
		add_action( 'rest_api_init', array( $admin, 'register' ) );
		add_action( 'rest_api_init', array( $cloud_rest, 'register' ) );
		add_action( 'rest_api_init', array( $commands, 'register' ) );
		add_action( 'builder_relay_refresh_catalog', array( $catalog, 'refresh' ) );
		add_action( 'init', array( $this, 'maybe_schedule' ) );
		add_action( 'update_option_builder_relay_settings', array( $this, 'maybe_schedule' ) );

		/**
		 * Cloud client is ready (Pro extra-pair gate).
		 *
		 * @param Cloud_Settings $cloud_settings Settings.
		 * @param Cloud_Client   $cloud_client   Client.
		 */
		do_action( 'builder_relay_cloud_ready', $cloud_settings, $cloud_client );

		new Admin_Page();
		new Cloud_Page();
		new Pro_Page();
		new Pattern_Library( $policy, $catalog );
		add_action( 'admin_notices', array( $this, 'nested_pro_notice' ) );
	}

	/**
	 * GitHub clones keep Pro inside pro/. WordPress will not load that nested file.
	 *
	 * @return void
	 */
	public function nested_pro_notice() {
		if ( defined( 'BUILDER_RELAY_PRO_VERSION' ) ) {
			return;
		}
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = ( $screen && isset( $screen->id ) ) ? (string) $screen->id : '';
		if ( 'plugins' !== $id && false === strpos( $id, 'builder-relay' ) ) {
			return;
		}
		if ( is_readable( WP_PLUGIN_DIR . '/builder-relay-pro/builder-relay-pro.php' ) ) {
			return;
		}
		if ( ! is_readable( BUILDER_RELAY_DIR . 'pro/builder-relay-pro.php' ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Builder Relay Pro is in this plugin’s pro/ folder, but WordPress does not load plugins from a subfolder. Copy or symlink that folder to wp-content/plugins/builder-relay-pro and activate Builder Relay Pro. You should then see two rows on Plugins: Builder Relay and Builder Relay Pro.', 'builder-relay' );
		echo '</p></div>';
	}

	/**
	 * Daily catalog refresh when receiving and auto-refresh are on.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		$auto = (bool) $this->settings->get( 'auto_refresh_enabled', true );
		if ( ! $this->policy->can_receive() || ! $auto ) {
			wp_clear_scheduled_hook( 'builder_relay_refresh_catalog' );
			return;
		}
		if ( 'daily' !== get_option( 'builder_relay_cron_interval', '' ) ) {
			wp_clear_scheduled_hook( 'builder_relay_refresh_catalog' );
			update_option( 'builder_relay_cron_interval', 'daily', false );
		}
		if ( ! wp_next_scheduled( 'builder_relay_refresh_catalog' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'builder_relay_refresh_catalog' );
		}

		if ( $this->cloud_settings->is_connected() ) {
			if ( ! wp_next_scheduled( 'builder_relay_cloud_heartbeat' ) ) {
				wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'builder_relay_cloud_heartbeat' );
			}
		} else {
			wp_clear_scheduled_hook( 'builder_relay_cloud_heartbeat' );
		}
	}

}
