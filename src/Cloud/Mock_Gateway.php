<?php
/**
 * Debug-only Cloud stand-in when WP_DEBUG is on and no API URL is set.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mock gateway.
 */
class Mock_Gateway {

	const MAX_SITE_PAIRS = 3;

	/**
	 * Dispatch a mock path.
	 *
	 * @param string               $method Method.
	 * @param string               $path   Path.
	 * @param array<string, mixed> $body   Body.
	 * @param string               $token  Bearer or empty.
	 * @return array<string, mixed>|WP_Error
	 */
	public function handle( $method, $path, array $body, $token ) {
		if ( 'POST' === $method && '/api/v1/stores/pairing' === $path ) {
			$app = Hosts::app_url();
			return array(
				'ok'           => true,
				'pairing_id'   => 'mock-pairing',
				'pairing_code' => 'MOCK-BR',
				'pairing_url'  => $app . '/pair/MOCK-BR',
				'status'       => 'pending',
			);
		}

		if ( 'GET' === $method && 0 === strpos( $path, '/api/v1/stores/pairing/' ) ) {
			return array(
				'ok'              => true,
				'status'          => 'completed',
				'store_token'     => 'mock_store_token',
				'callback_secret' => 'mock_callback_secret',
				'account_email'   => 'merchant@example.com',
				'store_name'      => 'Mock store',
				'plan_label'      => 'Developer mock',
			);
		}

		if ( '' === $token ) {
			return new WP_Error( 'not_connected', __( 'Connect this site to Nexbrin Cloud first. Your existing local pair still works.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		if ( 'POST' === $method && '/api/v1/stores/disconnect' === $path ) {
			return array( 'ok' => true );
		}

		if ( 'GET' === $method && 0 === strpos( $path, '/api/v1/account/entitlements' ) ) {
			$used = count( $this->pairs() );
			return array(
				'ok'           => true,
				'product_id'   => 'builder-relay',
				'plan'         => 'mock',
				'plan_label'   => 'Developer mock',
				'entitlements' => array(
					'max_servers'     => 1,
					'max_clients'     => 2,
					'max_connections' => self::MAX_SITE_PAIRS,
					'max_site_pairs'  => self::MAX_SITE_PAIRS,
					'pro_updates'     => true,
				),
				'usage'        => array(
					'servers'     => 0,
					'clients'     => $used,
					'connections' => $used,
					'site_pairs'  => $used,
				),
			);
		}

		if ( 'POST' === $method && '/api/v1/stores/sync' === $path ) {
			return array( 'ok' => true );
		}

		if ( 'POST' === $method && '/api/v1/stores/events' === $path ) {
			return array( 'ok' => true );
		}

		if ( 'POST' === $method && '/api/v1/stores/events/pull' === $path ) {
			return array( 'ok' => true );
		}

		if ( 'GET' === $method && ( '/api/v1/site-pairs' === $path || 0 === strpos( $path, '/api/v1/site-pairs?' ) ) ) {
			return array(
				'ok'         => true,
				'product_id' => 'builder-relay',
				'pairs'      => array(),
			);
		}

		if ( 'POST' === $method && '/api/v1/site-pairs' === $path ) {
			return $this->reserve( $body );
		}

		if ( 'DELETE' === $method && 0 === strpos( $path, '/api/v1/site-pairs/' ) ) {
			$id = substr( $path, strlen( '/api/v1/site-pairs/' ) );
			$this->drop( $id );
			return array( 'ok' => true );
		}

		if ( 'GET' === $method && 0 === strpos( $path, '/api/v1/plugins/updates' ) ) {
			return array(
				'ok'         => true,
				'product_id' => 'builder-relay-pro',
				'update'     => null,
			);
		}

		return new WP_Error( 'api_error', __( 'Unknown mock Cloud path.', 'builder-relay' ), array( 'status' => 404 ) );
	}

	/**
	 * Reserve a mock slot. Cloud is the source of the limit, not the plugin.
	 *
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function reserve( array $body ) {
		$pairs = $this->pairs();
		$local = isset( $body['local_pair_count'] ) ? (int) $body['local_pair_count'] : count( $pairs );
		if ( $local + 1 > self::MAX_SITE_PAIRS ) {
			return new WP_Error(
				'quota_exceeded',
				__( 'Your Nexbrin Cloud plan has no remaining site pairs. Existing pairs still work.', 'builder-relay' ),
				array(
					'status' => 403,
					'body'   => array(
						'plan_label'     => 'Developer mock',
						'max_site_pairs' => self::MAX_SITE_PAIRS,
					),
				)
			);
		}

		$id           = 'mock-pair-' . wp_generate_uuid4();
		$pairs[ $id ] = array(
			'remote_url'       => isset( $body['remote_url'] ) ? $body['remote_url'] : '',
			'remote_site_uuid' => isset( $body['remote_site_uuid'] ) ? $body['remote_site_uuid'] : '',
		);
		update_option( Settings::MOCK_PAIRS, $pairs, false );

		return array(
			'ok'         => true,
			'id'         => $id,
			'used'       => count( $pairs ),
			'limit'      => self::MAX_SITE_PAIRS,
			'plan_label' => 'Developer mock',
		);
	}

	/**
	 * Stored mock pairs.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pairs() {
		$rows = get_option( Settings::MOCK_PAIRS, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Drop one.
	 *
	 * @param string $id Cloud id.
	 * @return void
	 */
	private function drop( $id ) {
		$pairs = $this->pairs();
		unset( $pairs[ $id ] );
		update_option( Settings::MOCK_PAIRS, $pairs, false );
	}
}
