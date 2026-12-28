<?php
/**
 * Nexbrin Cloud HTTP. Consent is checked on every request.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use Nexbrin\BuilderRelay\Installer;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client.
 */
class Client {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Mock.
	 *
	 * @var Mock_Gateway
	 */
	private $mock;

	/**
	 * Constructor.
	 *
	 * @param Settings     $settings Settings.
	 * @param Mock_Gateway $mock     Mock gateway.
	 */
	public function __construct( Settings $settings, Mock_Gateway $mock ) {
		$this->settings = $settings;
		$this->mock     = $mock;
	}

	/**
	 * Use the in-plugin mock. Opt-in only — Local sites default to staging SaaS.
	 *
	 * @return bool
	 */
	public function uses_mock() {
		return defined( 'BUILDER_RELAY_MOCK_API' ) && BUILDER_RELAY_MOCK_API;
	}

	/**
	 * API base with no trailing slash.
	 *
	 * @return string
	 */
	public function api_base() {
		return Hosts::api_base_url();
	}

	/**
	 * Merchant portal origin (pairing / My Account).
	 *
	 * @return string
	 */
	public function app_url() {
		return Hosts::app_url();
	}

	/**
	 * Start Cloud store pairing after consent.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function start_pairing() {
		$body = array(
			'product_id' => BUILDER_RELAY_PRODUCT_ID,
			'store_url'  => home_url( '/' ),
			'store_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_uuid'  => Installer::ensure_site_uuid(),
		);
		return $this->request( 'POST', '/api/v1/stores/pairing', $body, false );
	}

	/**
	 * Poll pairing.
	 *
	 * @param string $pairing_id Pairing id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function poll_pairing( $pairing_id ) {
		$path = '/api/v1/stores/pairing/' . rawurlencode( $pairing_id );
		return $this->request( 'GET', $path, array(), false );
	}

	/**
	 * Disconnect on Cloud.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function remote_disconnect() {
		return $this->request( 'POST', '/api/v1/stores/disconnect', array( 'product_id' => BUILDER_RELAY_PRODUCT_ID ), true );
	}

	/**
	 * Entitlements (plan_label only from here).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function entitlements() {
		return $this->request( 'GET', '/api/v1/account/entitlements?product_id=' . rawurlencode( BUILDER_RELAY_PRODUCT_ID ), array(), true );
	}

	/**
	 * Reserve a plan slot before an extra local pair.
	 *
	 * @param array<string, mixed> $data Pair payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function reserve_site_pair( array $data ) {
		return $this->request(
			'POST',
			'/api/v1/site-pairs',
			array(
				'product_id'       => BUILDER_RELAY_PRODUCT_ID,
				'site_uuid'        => Installer::ensure_site_uuid(),
				'remote_url'       => isset( $data['remote_url'] ) ? $data['remote_url'] : '',
				'remote_site_uuid' => isset( $data['remote_site_uuid'] ) ? $data['remote_site_uuid'] : '',
				'remote_name'      => isset( $data['remote_name'] ) ? $data['remote_name'] : '',
				'local_pair_count' => isset( $data['local_pair_count'] ) ? (int) $data['local_pair_count'] : 0,
			),
			true
		);
	}

	/**
	 * Release a reserved slot.
	 *
	 * @param string $cloud_id Cloud pair id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function release_site_pair( $cloud_id ) {
		$path = '/api/v1/site-pairs/' . rawurlencode( $cloud_id );
		return $this->request( 'DELETE', $path, array( 'product_id' => BUILDER_RELAY_PRODUCT_ID ), true );
	}

	/**
	 * Push local connections (no tokens) so Cloud can show serve/receive and stats.
	 *
	 * @param array<string, mixed> $payload Snapshot.
	 * @return array<string, mixed>|WP_Error
	 */
	public function sync_store( array $payload ) {
		return $this->request( 'POST', '/api/v1/stores/sync', $payload, true );
	}

	/**
	 * One successful catalog pull from this site (legacy path).
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, mixed>|WP_Error
	 */
	public function report_pull( array $event ) {
		return $this->request( 'POST', '/api/v1/stores/events/pull', $event, true );
	}

	/**
	 * Rich traffic event. Short timeout so local sync is never blocked.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, mixed>|WP_Error
	 */
	public function report_event( array $event ) {
		return $this->request( 'POST', '/api/v1/stores/events', $event, true, 8 );
	}

	/**
	 * Cloud-created pairs for this store. Pro applies receive rows with pull_token.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function list_site_pairs() {
		$path = '/api/v1/site-pairs?product_id=' . rawurlencode( BUILDER_RELAY_PRODUCT_ID );
		return $this->request( 'GET', $path, array(), true );
	}

	/**
	 * Ask Cloud if a privately distributed zip has a newer version.
	 *
	 * @param string $product_id         Cloud product (e.g. builder-relay-pro).
	 * @param string $installed_version Installed plugin version.
	 * @return array<string, mixed>|WP_Error
	 */
	public function plugin_updates( $product_id, $installed_version ) {
		$query = http_build_query(
			array(
				'product_id'        => (string) $product_id,
				'installed_version' => (string) $installed_version,
				'site_uuid'         => Installer::ensure_site_uuid(),
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		return $this->request( 'GET', '/api/v1/plugins/updates?' . $query, array(), true );
	}

	/**
	 * HTTP or mock.
	 *
	 * @param string               $method     Method.
	 * @param string               $path       Path.
	 * @param array<string, mixed> $body       Body.
	 * @param bool                 $need_token Bearer required.
	 * @param int                  $timeout    Seconds.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request( $method, $path, array $body, $need_token, $timeout = 20 ) {
		if ( ! $this->settings->has_consent() ) {
			return new WP_Error( 'consent_required', __( 'Connect to Nexbrin Cloud first. Installing the plugin is not consent.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		if ( $this->uses_mock() ) {
			return $this->mock->handle( $method, $path, $body, $need_token ? $this->settings->token() : '' );
		}

		$base = $this->api_base();
		if ( '' === $base ) {
			return new WP_Error( 'not_connected', __( 'Nexbrin Cloud is not configured on this site.', 'builder-relay' ), array( 'status' => 503 ) );
		}
		if ( 0 !== strpos( $base, 'https://' ) ) {
			return new WP_Error( 'https_required', __( 'Nexbrin Cloud must use HTTPS.', 'builder-relay' ), array( 'status' => 400 ) );
		}

		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);
		if ( $need_token ) {
			$token = $this->settings->token();
			if ( '' === $token ) {
				return new WP_Error( 'not_connected', __( 'Connect this site to Nexbrin Cloud first. Your existing local pair still works.', 'builder-relay' ), array( 'status' => 403 ) );
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$args = array(
			'method'  => $method,
			'timeout' => max( 1, (int) $timeout ),
			'headers' => $headers,
		);
		if ( in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) && $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $base . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'api_error', $response->get_error_message(), array( 'status' => 502 ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$json = json_decode( $raw, true );
		if ( ! is_array( $json ) ) {
			if ( 404 === $code ) {
				return new WP_Error(
					'not_found',
					sprintf(
						/* translators: 1: HTTP path, 2: API base URL. */
						__( 'Nexbrin Cloud returned 404 for %1$s at %2$s. Connect Account works in the free plugin (Pro is not required). Confirm the live API route exists, or share this path with the SaaS team.', 'builder-relay' ),
						(string) $path,
						$base
					),
					array(
						'status' => 404,
						'path'   => (string) $path,
						'base'   => $base,
					)
				);
			}
			return new WP_Error( 'api_error', __( 'Nexbrin Cloud did not return JSON.', 'builder-relay' ), array( 'status' => 502 ) );
		}

		if ( $code >= 400 ) {
			$err = isset( $json['error'] ) ? sanitize_key( $json['error'] ) : 'api_error';
			$msg = isset( $json['message'] ) ? (string) $json['message'] : __( 'Nexbrin Cloud request failed.', 'builder-relay' );
			if ( 404 === $code ) {
				$err = '' !== $err && 'api_error' !== $err ? $err : 'not_found';
				$msg = sprintf(
					/* translators: 1: HTTP path, 2: API base URL. */
					__( 'Nexbrin Cloud returned 404 for %1$s at %2$s. Connect Account works in the free plugin (Pro is not required). Confirm the live API route exists, or share this path with the SaaS team.', 'builder-relay' ),
					(string) $path,
					$base
				);
			}
			return new WP_Error(
				$err,
				$msg,
				array(
					'status' => $code,
					'body'   => $json,
					'path'   => (string) $path,
					'base'   => $base,
				)
			);
		}

		return $json;
	}
}
