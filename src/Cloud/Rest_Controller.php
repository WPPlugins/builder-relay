<?php
/**
 * Cloud admin REST (consent, pairing poll, entitlements).
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use Nexbrin\BuilderRelay\Security\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST.
 */
class Rest_Controller {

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
	 * Store sync.
	 *
	 * @var Store_Sync|null
	 */
	private $sync;

	/**
	 * Constructor.
	 *
	 * @param Settings        $settings Settings.
	 * @param Client          $client   Client.
	 * @param Store_Sync|null $sync     Optional sync (free + Pro).
	 */
	public function __construct( Settings $settings, Client $client, $sync = null ) {
		$this->settings = $settings;
		$this->client   = $client;
		$this->sync     = $sync instanceof Store_Sync ? $sync : null;
	}

	/**
	 * Routes.
	 *
	 * @return void
	 */
	public function register() {
		$cap = array( $this, 'permissions' );

		register_rest_route(
			'builder-relay/v1',
			'/cloud/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/cloud/connect',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'connect' ),
				'permission_callback' => $cap,
				'args'                => array(
					'consent' => array(
						'required' => true,
						'type'     => 'boolean',
					),
				),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/cloud/pairing/(?P<id>[A-Za-z0-9._-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'poll' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/cloud/disconnect',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'disconnect' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/cloud/sync',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'sync' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/cloud/site-pairs',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'site_pairs' ),
				'permission_callback' => $cap,
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/cloud/resync',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'resync' ),
				'permission_callback' => $cap,
			)
		);
	}

	/**
	 * Capability.
	 *
	 * @return bool
	 */
	public function permissions() {
		return Capabilities::current_user_can_manage();
	}

	/**
	 * Status + last known plan_label.
	 *
	 * @return WP_REST_Response
	 */
	public function status() {
		$account  = $this->settings->account();
		$sync_err  = Store_Sync::last_error();
		$event_err = Traffic_Reporter::last_error();
		$payload   = array(
			'consent'         => $this->settings->has_consent(),
			'connected'       => $this->settings->is_connected(),
			'mock'            => $this->client->uses_mock(),
			'app_url'         => $this->client->app_url(),
			'api_base'        => $this->client->api_base(),
			'environment'     => Hosts::environment_type(),
			'has_pro'         => defined( 'BUILDER_RELAY_PRO_VERSION' ),
			'connect_is_free' => true,
			'plan_label'      => isset( $account['plan_label'] ) ? $account['plan_label'] : '',
			'store_name'      => isset( $account['store_name'] ) ? $account['store_name'] : '',
			'account_email'   => isset( $account['account_email'] ) ? $account['account_email'] : '',
			'entitlements'    => array(),
			'sync_error'       => isset( $sync_err['message'] ) ? (string) $sync_err['message'] : '',
			'event_error'      => isset( $event_err['message'] ) ? (string) $event_err['message'] : '',
			'event_error_meta' => $event_err,
		);

		if ( $this->settings->is_connected() ) {
			$ents = $this->client->entitlements();
			if ( ! is_wp_error( $ents ) ) {
				$payload['plan_label']   = isset( $ents['plan_label'] ) ? (string) $ents['plan_label'] : $payload['plan_label'];
				$raw_ents                = isset( $ents['entitlements'] ) && is_array( $ents['entitlements'] ) ? $ents['entitlements'] : array();
				$raw_usage               = isset( $ents['usage'] ) && is_array( $ents['usage'] ) ? $ents['usage'] : array();
				$payload['entitlements'] = Entitlements::normalize( $raw_ents );
				$payload['usage']        = Entitlements::normalize_usage( $raw_usage );
			}
		}

		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Consent then start Cloud pairing.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function connect( WP_REST_Request $request ) {
		if ( ! $request->get_param( 'consent' ) ) {
			return new WP_Error(
				'consent_required',
				__( 'Check the consent box before connecting.', 'builder-relay' ),
				array( 'status' => 403 )
			);
		}

		$this->settings->grant_consent();
		$started = $this->client->start_pairing();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		return new WP_REST_Response( $started, 200 );
	}

	/**
	 * Poll until completed + store_token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function poll( WP_REST_Request $request ) {
		$id   = sanitize_text_field( (string) $request['id'] );
		$poll = $this->client->poll_pairing( $id );
		if ( is_wp_error( $poll ) ) {
			return $poll;
		}

		$status = isset( $poll['status'] ) ? (string) $poll['status'] : '';
		$token  = isset( $poll['store_token'] ) ? (string) $poll['store_token'] : '';
		$secret = isset( $poll['callback_secret'] ) ? (string) $poll['callback_secret'] : '';
		if ( 'completed' === $status && '' !== $token ) {
			$this->settings->connect(
				$token,
				array(
					'account_email' => isset( $poll['account_email'] ) ? $poll['account_email'] : '',
					'store_name'    => isset( $poll['store_name'] ) ? $poll['store_name'] : '',
					'plan_label'    => isset( $poll['plan_label'] ) ? $poll['plan_label'] : '',
					'pairing_id'    => $id,
				),
				$secret
			);
		} elseif ( '' !== $secret && $this->settings->is_connected() ) {
			$this->settings->set_callback_secret( $secret );
		}

		unset( $poll['store_token'], $poll['callback_secret'] );
		$poll['connected'] = $this->settings->is_connected();
		return new WP_REST_Response( $poll, 200 );
	}

	/**
	 * Revoke Cloud token.
	 *
	 * @return WP_REST_Response
	 */
	public function disconnect() {
		if ( $this->settings->is_connected() ) {
			$this->client->remote_disconnect();
		}
		$this->settings->disconnect();
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'connected' => false,
			),
			200
		);
	}

	/**
	 * Push the local connection snapshot to Cloud.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function sync() {
		if ( ! $this->sync ) {
			return new WP_Error( 'api_error', __( 'Cloud sync is not available.', 'builder-relay' ), array( 'status' => 500 ) );
		}
		if ( ! $this->settings->is_connected() ) {
			return new WP_Error( 'not_connected', __( 'Connect this site to Nexbrin Cloud first. Your existing local pair still works.', 'builder-relay' ), array( 'status' => 403 ) );
		}
		$this->sync->push();
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Pro: apply Cloud pairs now (poll fallback). Free no-ops unless Pro hooked.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function resync() {
		if ( ! $this->settings->is_connected() ) {
			return new WP_Error( 'not_connected', __( 'Connect this site to Nexbrin Cloud first. Your existing local pair still works.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		/**
		 * Apply Cloud pairs immediately (Pro Pair_Apply).
		 */
		do_action( 'builder_relay_cloud_resync' );

		return new WP_REST_Response(
			array(
				'ok' => true,
			),
			200
		);
	}

	/**
	 * Cloud pairs for this store. Tokens are stripped — Pro applies server-side.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function site_pairs() {
		if ( ! $this->settings->is_connected() ) {
			return new WP_Error( 'not_connected', __( 'Connect this site to Nexbrin Cloud first. Your existing local pair still works.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		$list = $this->client->list_site_pairs();
		if ( is_wp_error( $list ) ) {
			return $list;
		}

		$pairs = array();
		$raw   = isset( $list['pairs'] ) && is_array( $list['pairs'] ) ? $list['pairs'] : array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$pairs[] = array(
				'id'               => isset( $row['id'] ) ? sanitize_text_field( (string) $row['id'] ) : '',
				'role'             => isset( $row['role'] ) ? sanitize_key( (string) $row['role'] ) : '',
				'remote_url'       => isset( $row['remote_url'] ) ? esc_url_raw( (string) $row['remote_url'] ) : '',
				'remote_site_uuid' => isset( $row['remote_site_uuid'] ) ? sanitize_text_field( (string) $row['remote_site_uuid'] ) : '',
				'remote_name'      => isset( $row['remote_name'] ) ? sanitize_text_field( (string) $row['remote_name'] ) : '',
				'source'           => isset( $row['source'] ) ? sanitize_key( (string) $row['source'] ) : '',
			);
		}

		return new WP_REST_Response(
			array(
				'ok'    => true,
				'pairs' => $pairs,
			),
			200
		);
	}
}
