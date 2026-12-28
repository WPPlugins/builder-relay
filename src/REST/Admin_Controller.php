<?php
/**
 * Authenticated admin REST.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\REST;

use Nexbrin\BuilderRelay\Adapters\Registry;
use Nexbrin\BuilderRelay\Connections\Pairing;
use Nexbrin\BuilderRelay\Connections\Remote_Client;
use Nexbrin\BuilderRelay\Connections\Store;
use Nexbrin\BuilderRelay\Connections\Sync_Policy;
use Nexbrin\BuilderRelay\Installer;
use Nexbrin\BuilderRelay\Security\Capabilities;
use Nexbrin\BuilderRelay\Security\Ssrf_Guard;
use Nexbrin\BuilderRelay\Settings\Repository;
use Nexbrin\BuilderRelay\Sync\Catalog_Cache;
use Nexbrin\BuilderRelay\Sync\Logger;
use Nexbrin\BuilderRelay\Sync\Package;
use Nexbrin\BuilderRelay\Sync\Pipeline;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin REST.
 */
class Admin_Controller {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Pairing.
	 *
	 * @var Pairing
	 */
	private $pairing;

	/**
	 * Remote.
	 *
	 * @var Remote_Client
	 */
	private $remote;

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Policy.
	 *
	 * @var Sync_Policy
	 */
	private $policy;

	/**
	 * Guard.
	 *
	 * @var Ssrf_Guard
	 */
	private $guard;

	/**
	 * Registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Pipeline.
	 *
	 * @var Pipeline
	 */
	private $pipeline;

	/**
	 * Package.
	 *
	 * @var Package
	 */
	private $package;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Catalog cache.
	 *
	 * @var Catalog_Cache
	 */
	private $catalog;

	/**
	 * Constructor.
	 *
	 * @param Store         $store    Store.
	 * @param Pairing       $pairing  Pairing.
	 * @param Remote_Client $remote   Remote.
	 * @param Repository    $settings Settings.
	 * @param Sync_Policy   $policy   Policy.
	 * @param Ssrf_Guard    $guard    Guard.
	 * @param Registry      $registry Registry.
	 * @param Pipeline      $pipeline Pipeline.
	 * @param Package       $package  Package.
	 * @param Logger        $logger   Logger.
	 * @param Catalog_Cache $catalog  Catalog.
	 */
	public function __construct(
		Store $store,
		Pairing $pairing,
		Remote_Client $remote,
		Repository $settings,
		Sync_Policy $policy,
		Ssrf_Guard $guard,
		Registry $registry,
		Pipeline $pipeline,
		Package $package,
		Logger $logger,
		Catalog_Cache $catalog
	) {
		$this->store    = $store;
		$this->pairing  = $pairing;
		$this->remote   = $remote;
		$this->settings = $settings;
		$this->policy   = $policy;
		$this->guard    = $guard;
		$this->registry = $registry;
		$this->pipeline = $pipeline;
		$this->package  = $package;
		$this->logger   = $logger;
		$this->catalog  = $catalog;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register() {
		$manage = array( Capabilities::class, 'rest_manage' );

		register_rest_route(
			'builder-relay/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => $manage,
				),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/pairing',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_pairing' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/connections',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_connections' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'add_connection' ),
					'permission_callback' => $manage,
				),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/connections/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_connection' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/connections/(?P<id>\d+)/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'test_connection' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/connections/(?P<id>\d+)/pause',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'pause_connection' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/connections/(?P<id>\d+)/reverse',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reverse_connection' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/refresh',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'refresh' ),
				'permission_callback' => $manage,
				'args'                => array(
					'connection_id' => array(
						'description'       => __( 'Refresh only this pair. Omit or 0 to refresh every enabled pair.', 'builder-relay' ),
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/auto-sync',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'auto_sync' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/library',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'library' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/pull',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'pull' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/activity',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'activity' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/export/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export_item' ),
				'permission_callback' => $manage,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import_package' ),
				'permission_callback' => $manage,
			)
		);
	}

	/**
	 * Status.
	 *
	 * @return WP_REST_Response
	 */
	public function status() {
		return new WP_REST_Response(
			array(
				'site_uuid' => Installer::ensure_site_uuid(),
				'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'site_url'  => home_url( '/' ),
				'adapters'  => $this->registry->summaries(),
				'settings'  => $this->settings->all(),
				'pro_url'   => 'https://nexbrin.com',
			),
			200
		);
	}

	/**
	 * Settings GET.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings() {
		return new WP_REST_Response( $this->settings->all(), 200 );
	}

	/**
	 * Settings POST.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ) {
		return new WP_REST_Response( $this->settings->update( $request->get_json_params() ), 200 );
	}

	/**
	 * Create pairing code.
	 *
	 * @return WP_REST_Response
	 */
	public function create_pairing() {
		return new WP_REST_Response( $this->pairing->create(), 200 );
	}

	/**
	 * List connections.
	 *
	 * @return WP_REST_Response
	 */
	public function list_connections() {
		return new WP_REST_Response( array( 'connections' => $this->store->all() ), 200 );
	}

	/**
	 * Add by pairing code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_connection( WP_REST_Request $request ) {
		$url  = $this->guard->normalize( (string) $request->get_param( 'remote_url' ) );
		$code = strtoupper( preg_replace( '/[^A-Z0-9]/', '', (string) $request->get_param( 'pairing_code' ) ) );

		$result = $this->remote->pair(
			$url,
			array(
				'pairing_code' => $code,
				'site_url'     => home_url( '/' ),
				'site_uuid'    => Installer::ensure_site_uuid(),
				'site_name'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['connection_token'] ) ) {
			return new WP_Error( 'api_error', __( 'The remote site did not return a connection token.', 'builder-relay' ) );
		}

		$id = $this->store->insert(
			array(
				'source'           => 'local_pair',
				'remote_url'       => isset( $result['site_url'] ) ? $this->guard->normalize( $result['site_url'] ) : $url,
				'remote_site_uuid' => isset( $result['site_uuid'] ) ? $result['site_uuid'] : '',
				'remote_name'      => isset( $result['site_name'] ) ? $result['site_name'] : '',
				'token'            => $result['connection_token'],
				'direction'        => 'receive',
			)
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		return new WP_REST_Response( $this->store->get( $id ), 201 );
	}

	/**
	 * Delete.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function delete_connection( WP_REST_Request $request ) {
		$this->store->delete( (int) $request['id'] );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Test.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function test_connection( WP_REST_Request $request ) {
		$row = $this->store->get_raw( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}

		$started_ms = (int) round( microtime( true ) * 1000 );
		$ping       = $this->remote->get( $row['remote_url'], 'ping', $this->store->token( $row ) );
		$public     = $this->store->get( (int) $row['id'] );
		if ( ! is_array( $public ) ) {
			$public = array(
				'id'         => (int) $row['id'],
				'remote_url' => $row['remote_url'],
			);
		}
		if ( is_wp_error( $ping ) ) {
			do_action(
				'builder_relay_connection_tested',
				$public,
				array(
					'status'        => 'failed',
					'duration_ms'   => max( 0, (int) round( microtime( true ) * 1000 ) - $started_ms ),
					'error_code'    => $ping->get_error_code() ? $ping->get_error_code() : 'unreachable',
					'error_message' => $ping->get_error_message(),
				)
			);
			$ping->add_data( array( 'status' => 502 ) );
			return $ping;
		}

		$this->store->update( (int) $row['id'], array( 'last_ok' => current_time( 'mysql', true ) ) );
		do_action(
			'builder_relay_connection_tested',
			$public,
			array(
				'status'      => 'success',
				'duration_ms' => max( 0, (int) round( microtime( true ) * 1000 ) - $started_ms ),
			)
		);
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'site_name' => isset( $ping['site_name'] ) ? $ping['site_name'] : '',
				'site_uuid' => isset( $ping['site_uuid'] ) ? $ping['site_uuid'] : '',
			),
			200
		);
	}

	/**
	 * Pause / resume.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pause_connection( WP_REST_Request $request ) {
		$row = $this->store->get( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}
		$enabled = $request->get_param( 'enabled' );
		$this->store->update( (int) $request['id'], array( 'enabled' => (bool) $enabled ) );
		return new WP_REST_Response( $this->store->get( (int) $request['id'] ), 200 );
	}

	/**
	 * Reverse: dest creates a code; we tell the user to finish on the other site.
	 * Automated reverse: this site creates a pairing code and asks remote to... we cannot
	 * create a code on the remote. Reverse locally means we start serving and show a new code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function reverse_connection( WP_REST_Request $request ) {
		$row = $this->store->get( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}

		$direction = isset( $row['direction'] ) ? $row['direction'] : 'receive';
		$next      = ( 'both' === $direction ) ? 'receive' : 'both';
		$this->store->update( (int) $request['id'], array( 'direction' => $next ) );
		$code = $this->pairing->create();

		return new WP_REST_Response(
			array(
				'connection' => $this->store->get( (int) $request['id'] ),
				'pairing'    => $code,
				'message'    => __( 'This site can now serve. On the other site, add this pairing code so they can pull from here (both ways).', 'builder-relay' ),
			),
			200
		);
	}

	/**
	 * Refresh remote catalog into cache.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function refresh( WP_REST_Request $request ) {
		$result = $this->catalog->refresh( (int) $request->get_param( 'connection_id' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Process a batch of queued Elementor/Beaver upserts after Refresh.
	 *
	 * @return WP_REST_Response
	 */
	public function auto_sync() {
		return new WP_REST_Response( $this->catalog->process_auto_sync(), 200 );
	}

	/**
	 * Cached library.
	 *
	 * @return WP_REST_Response
	 */
	public function library() {
		return new WP_REST_Response(
			array(
				'items'    => $this->catalog->items(),
				'patterns' => $this->catalog->patterns(),
			),
			200
		);
	}

	/**
	 * Import one remote item onto this site.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pull( WP_REST_Request $request ) {
		$conn_id = (int) $request->get_param( 'connection_id' );
		$adapter = sanitize_key( (string) $request->get_param( 'adapter' ) );
		$id      = (int) $request->get_param( 'source_id' );
		if ( '' === $adapter ) {
			$adapter = 'gutenberg';
		}

		$conn = $this->store->get( $conn_id );
		$raw  = $this->store->get_raw( $conn_id );
		if ( ! $conn || ! $raw ) {
			return new WP_Error( 'not_found', __( 'Connection not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}
		if ( ! $this->policy->can_receive( $conn ) ) {
			return new WP_Error( 'sync_disabled', __( 'Receiving is turned off on this site.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		$token = $this->store->token( $raw );
		$pkg   = $this->remote->get( $raw['remote_url'], 'items/' . $adapter . '/' . $id, $token );
		if ( is_wp_error( $pkg ) ) {
			return $pkg;
		}

		$first            = ( ! empty( $pkg['items'][0] ) && is_array( $pkg['items'][0] ) ) ? $pkg['items'][0] : array();
		$first['adapter'] = $adapter;
		if ( ! Catalog_Cache::needs_manual_import( $first ) ) {
			return new WP_Error(
				'use_refresh',
				__( 'Templates update when you refresh the library. Import is only for pages.', 'builder-relay' ),
				array( 'status' => 400 )
			);
		}

		if ( empty( $pkg['source'] ) || ! is_array( $pkg['source'] ) ) {
			$pkg['source'] = array();
		}
		if ( empty( $pkg['source']['site_uuid'] ) && ! empty( $raw['remote_site_uuid'] ) ) {
			$pkg['source']['site_uuid'] = (string) $raw['remote_site_uuid'];
		}

		return new WP_REST_Response( $this->pipeline->import( $pkg, $raw['remote_url'], $token ), 200 );
	}

	/**
	 * Activity.
	 *
	 * @return WP_REST_Response
	 */
	public function activity() {
		return new WP_REST_Response( array( 'logs' => $this->logger->recent() ), 200 );
	}

	/**
	 * Export one local item as JSON download body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export_item( WP_REST_Request $request ) {
		$adapter = $this->registry->get( 'gutenberg' );
		if ( ! $adapter ) {
			return new WP_Error( 'builder_missing', __( 'Gutenberg is not available.', 'builder-relay' ) );
		}
		$item = $adapter->export_item( (int) $request['id'] );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		return new WP_REST_Response(
			$this->package->wrap(
				'gutenberg',
				array(
					'site_uuid' => Installer::ensure_site_uuid(),
					'home'      => home_url( '/' ),
					'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				),
				array( $item )
			),
			200
		);
	}

	/**
	 * Import JSON package.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function import_package( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'invalid_package', __( 'Send a Builder Relay JSON package.', 'builder-relay' ) );
		}
		return new WP_REST_Response( $this->pipeline->import( $body ), 200 );
	}
}
