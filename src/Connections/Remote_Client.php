<?php
/**
 * HTTP client to a paired source site.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Connections;

use Nexbrin\BuilderRelay\Security\Ssrf_Guard;
use Nexbrin\BuilderRelay\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remote client.
 */
class Remote_Client {

	/**
	 * Guard.
	 *
	 * @var Ssrf_Guard
	 */
	private $guard;

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Ssrf_Guard $guard    Guard.
	 * @param Repository $settings Settings.
	 */
	public function __construct( Ssrf_Guard $guard, Repository $settings ) {
		$this->guard    = $guard;
		$this->settings = $settings;
	}

	/**
	 * GET a remote inbound path.
	 *
	 * @param string               $base  Normalized home URL.
	 * @param string               $path  Path after namespace.
	 * @param string               $token Bearer token.
	 * @param array<string, mixed> $query Query.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get( $base, $path, $token, array $query = array() ) {
		$allow = $this->settings->allow_insecure_http();
		$check = $this->guard->validate( $base, $allow );
		if ( true !== $check ) {
			return new \WP_Error( $check, $this->message_for( $check ) );
		}

		$url = trailingslashit( $base ) . 'wp-json/builder-relay/v1/inbound/' . ltrim( $path, '/' );
		if ( $query ) {
			$url = add_query_arg( $query, $url );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			)
		);

		return $this->decode( $response );
	}

	/**
	 * POST inbound pair.
	 *
	 * @param string               $base Home URL.
	 * @param array<string, mixed> $body Body.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function pair( $base, array $body ) {
		$allow = $this->settings->allow_insecure_http();
		$check = $this->guard->validate( $base, $allow );
		if ( true !== $check ) {
			return new \WP_Error( $check, $this->message_for( $check ) );
		}

		$url      = trailingslashit( $base ) . 'wp-json/builder-relay/v1/inbound/pair';
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);

		return $this->decode( $response );
	}

	/**
	 * Decode a wp_remote_* response.
	 *
	 * @param array<string, mixed>|\WP_Error $response Response.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'api_error', __( 'The remote site did not return JSON.', 'builder-relay' ) );
		}

		if ( $code < 200 || $code >= 300 ) {
			$err = 'api_error';
			if ( isset( $body['code'] ) && '' !== (string) $body['code'] ) {
				$err = (string) $body['code'];
			} elseif ( isset( $body['error'] ) && '' !== (string) $body['error'] ) {
				$err = (string) $body['error'];
			}
			$msg = isset( $body['message'] ) ? (string) $body['message'] : __( 'Remote request failed.', 'builder-relay' );
			return new \WP_Error( sanitize_key( $err ), $msg );
		}

		return $body;
	}

	/**
	 * Human message for guard codes.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private function message_for( $code ) {
		if ( 'https_required' === $code ) {
			return __( 'Remote sites must use HTTPS. HTTP is allowed on local or debug sites.', 'builder-relay' );
		}
		if ( 'blocked_host' === $code ) {
			return __( 'That host is not allowed.', 'builder-relay' );
		}
		return __( 'Enter a valid site URL.', 'builder-relay' );
	}
}
