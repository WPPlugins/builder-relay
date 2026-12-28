<?php
/**
 * Push connection snapshots after consent.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use Nexbrin\BuilderRelay\Connections\Store;
use Nexbrin\BuilderRelay\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store sync.
 */
class Store_Sync {

	const LAST_ERROR = 'builder_relay_cloud_sync_last_error';

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Constructor.
	 *
	 * @param Store    $store    Store.
	 * @param Settings $settings Settings.
	 * @param Client   $client   Client.
	 */
	public function __construct( Store $store, Settings $settings, Client $client ) {
		$this->store    = $store;
		$this->settings = $settings;
		$this->client   = $client;
	}

	/**
	 * Hook snapshot push. Traffic events live on Traffic_Reporter.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'builder_relay_cloud_connected', array( $this, 'push' ) );
		add_action( 'builder_relay_connection_saved', array( $this, 'push' ) );
		add_action( 'builder_relay_connection_updated', array( $this, 'push' ) );
		add_action( 'builder_relay_local_pair_deleted', array( $this, 'push' ) );
		add_action( 'builder_relay_refresh_catalog', array( $this, 'push' ), 20 );
		add_action( 'builder_relay_cloud_heartbeat', array( $this, 'push' ) );
		add_action( 'builder_relay_pair_lifecycle', array( $this, 'push' ) );
	}

	/**
	 * Public connection rows for Cloud (never tokens).
	 *
	 * @param array<int, array<string, mixed>> $rows     Store::all() rows.
	 * @param array<int, string>               $pair_map Local id → Cloud pair id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function connections_payload( array $rows, array $pair_map ) {
		$health = get_option( 'builder_relay_conn_health', array() );
		if ( ! is_array( $health ) ) {
			$health = array();
		}

		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id    = isset( $row['id'] ) ? (int) $row['id'] : 0;
			$role  = isset( $row['direction'] ) ? sanitize_key( (string) $row['direction'] ) : '';
			$error = isset( $health[ $id ]['last_error_code'] ) ? sanitize_key( (string) $health[ $id ]['last_error_code'] ) : '';
			$last  = isset( $row['last_ok'] ) ? sanitize_text_field( (string) $row['last_ok'] ) : '';
			$item  = array(
				'id'               => $id,
				'source'           => isset( $row['source'] ) ? sanitize_key( (string) $row['source'] ) : '',
				'remote_url'       => isset( $row['remote_url'] ) ? esc_url_raw( (string) $row['remote_url'] ) : '',
				'remote_site_uuid' => isset( $row['remote_site_uuid'] ) ? sanitize_text_field( (string) $row['remote_site_uuid'] ) : '',
				'remote_name'      => isset( $row['remote_name'] ) ? sanitize_text_field( (string) $row['remote_name'] ) : '',
				'direction'        => $role,
				'role'             => $role,
				'enabled'          => ! empty( $row['enabled'] ),
				'last_ok'          => $last,
				'health'           => '' !== $error ? 'error' : ( '' !== $last ? 'ok' : 'unknown' ),
				'last_error_code'  => $error,
				'cloud_pair_id'    => isset( $pair_map[ $id ] ) ? sanitize_text_field( (string) $pair_map[ $id ] ) : '',
			);
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Snapshot body.
	 *
	 * @return array<string, mixed>
	 */
	public function snapshot() {
		$product = defined( 'BUILDER_RELAY_PRODUCT_ID' ) ? BUILDER_RELAY_PRODUCT_ID : 'builder-relay';
		$local   = get_option( 'builder_relay_settings', array() );
		$local   = is_array( $local ) ? $local : array();
		$receive = ! isset( $local['receive_enabled'] ) || (bool) $local['receive_enabled'];
		$serve   = ! isset( $local['serve_enabled'] ) || (bool) $local['serve_enabled'];

		return array(
			'product_id'      => $product,
			'site_uuid'       => Installer::ensure_site_uuid(),
			'store_url'       => home_url( '/' ),
			'store_name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'has_pro'         => defined( 'BUILDER_RELAY_PRO_VERSION' ),
			'plugin_version'  => defined( 'BUILDER_RELAY_VERSION' ) ? BUILDER_RELAY_VERSION : '',
			'pro_version'     => defined( 'BUILDER_RELAY_PRO_VERSION' ) ? BUILDER_RELAY_PRO_VERSION : '',
			'receive_enabled' => $receive,
			'serve_enabled'   => $serve,
			'connections'     => self::connections_payload( $this->store->all(), $this->settings->pair_map() ),
		);
	}

	/**
	 * Push if Connected. Failures never block local pairing; last error is kept for Connect status.
	 *
	 * @return void
	 */
	public function push() {
		if ( ! $this->settings->has_consent() || ! $this->settings->is_connected() ) {
			return;
		}
		$result = $this->client->sync_store( $this->snapshot() );
		if ( is_wp_error( $result ) ) {
			update_option(
				self::LAST_ERROR,
				array(
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
					'at'      => current_time( 'mysql', true ),
				),
				false
			);
			return;
		}
		delete_option( self::LAST_ERROR );
	}

	/**
	 * Last store-sync failure (empty when OK or never synced).
	 *
	 * @return array<string, string>
	 */
	public static function last_error() {
		$row = get_option( self::LAST_ERROR, array() );
		return is_array( $row ) ? $row : array();
	}
}
