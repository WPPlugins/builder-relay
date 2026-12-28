<?php
/**
 * HMAC-authenticated Cloud command routes. Free returns pro_required for apply.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Commands.
 */
class Commands_Controller {

	/**
	 * Wake auth.
	 *
	 * @var Wake_Auth
	 */
	private $auth;

	/**
	 * Constructor.
	 *
	 * @param Wake_Auth $auth Auth.
	 */
	public function __construct( Wake_Auth $auth ) {
		$this->auth = $auth;
	}

	/**
	 * Register public machine routes.
	 *
	 * @return void
	 */
	public function register() {
		$cap = array( $this, 'permissions' );
		$map = array(
			'/cloud/commands/apply-pair'  => 'apply_pair',
			'/cloud/commands/resync-pair' => 'resync_pair',
			'/cloud/commands/revoke-pair' => 'revoke_pair',
			'/cloud/commands/ping'        => 'ping',
			'/cloud/commands/ack'         => 'ack',
		);

		foreach ( $map as $route => $callback ) {
			register_rest_route(
				'builder-relay/v1',
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, $callback ),
					'permission_callback' => $cap,
				)
			);
		}
	}

	/**
	 * HMAC only. Not manage_options.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function permissions( WP_REST_Request $request ) {
		return $this->auth->verify( $request );
	}

	/**
	 * Apply Cloud pair.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply_pair( WP_REST_Request $request ) {
		return $this->dispatch( 'apply-pair', $request );
	}

	/**
	 * Re-apply credentials.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resync_pair( WP_REST_Request $request ) {
		return $this->dispatch( 'resync-pair', $request );
	}

	/**
	 * Disable local projection.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function revoke_pair( WP_REST_Request $request ) {
		return $this->dispatch( 'revoke-pair', $request );
	}

	/**
	 * Optional peer ping (handled by Pro or a filter).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function ping( WP_REST_Request $request ) {
		return $this->dispatch( 'ping', $request );
	}

	/**
	 * Optional job ack.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function ack( WP_REST_Request $request ) {
		$job = sanitize_text_field( (string) $request->get_param( 'job_id' ) );
		return new WP_REST_Response(
			array(
				'ok'     => true,
				'job_id' => $job,
			),
			200
		);
	}

	/**
	 * Pro fills the filter. Free apply/resync/revoke is pro_required.
	 *
	 * @param string          $command Command.
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private function dispatch( $command, WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = $request->get_params();
		}
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		/**
		 * Handle a signed Cloud command. Return WP_REST_Response, WP_Error, or null.
		 *
		 * @param mixed                $result  Handler result.
		 * @param string               $command Command id.
		 * @param array<string, mixed> $body    JSON body.
		 */
		$result = apply_filters( 'builder_relay_cloud_command', null, $command, $body );
		if ( $result instanceof WP_REST_Response || is_wp_error( $result ) ) {
			return $result;
		}
		if ( is_array( $result ) ) {
			return new WP_REST_Response( $result, 200 );
		}

		return new WP_Error(
			'pro_required',
			__( 'Applying Cloud pairs needs Builder Relay Pro. Local pairing codes still work in this zip.', 'builder-relay' ),
			array( 'status' => 403 )
		);
	}
}
