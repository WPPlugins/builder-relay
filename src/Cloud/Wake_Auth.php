<?php
/**
 * HMAC auth for Cloud → plugin wake commands.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wake auth.
 */
class Wake_Auth {

	const HEADER_PRODUCT   = 'X-Nexbrin-Product';
	const HEADER_TIMESTAMP = 'X-Nexbrin-Timestamp';
	const HEADER_NONCE     = 'X-Nexbrin-Nonce';
	const HEADER_SIGNATURE = 'X-Nexbrin-Signature';
	const PRODUCT          = 'builder-relay';
	const SKEW_SECONDS     = 300;
	const NONCE_TTL        = 600;
	const NONCES           = 'builder_relay_wake_nonces';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * HMAC-SHA256 hex of the wake base string.
	 *
	 * @param string $secret           Callback secret.
	 * @param string $timestamp        Unix timestamp.
	 * @param string $nonce            Unique nonce.
	 * @param string $method           HTTP method.
	 * @param string $path_with_query  Path including /wp-json and query.
	 * @param string $raw_body         Raw body.
	 * @return string
	 */
	public static function sign( $secret, $timestamp, $nonce, $method, $path_with_query, $raw_body ) {
		$base = self::base_string( $timestamp, $nonce, $method, $path_with_query, $raw_body );
		return hash_hmac( 'sha256', $base, (string) $secret );
	}

	/**
	 * Canonical base string.
	 *
	 * @param string $timestamp       Unix timestamp.
	 * @param string $nonce           Nonce.
	 * @param string $method          HTTP method.
	 * @param string $path_with_query Path + query.
	 * @param string $raw_body        Raw body.
	 * @return string
	 */
	public static function base_string( $timestamp, $nonce, $method, $path_with_query, $raw_body ) {
		return implode(
			'.',
			array(
				(string) $timestamp,
				(string) $nonce,
				strtoupper( (string) $method ),
				(string) $path_with_query,
				hash( 'sha256', (string) $raw_body ),
			)
		);
	}

	/**
	 * Path Cloud must sign: HTTP path including /wp-json and query string.
	 *
	 * @param string $request_uri REQUEST_URI.
	 * @return string
	 */
	public static function path_from_uri( $request_uri ) {
		$uri   = (string) $request_uri;
		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$query = wp_parse_url( $uri, PHP_URL_QUERY );
		if ( is_string( $query ) && '' !== $query ) {
			return $path . '?' . $query;
		}
		return $path;
	}

	/**
	 * Verify a REST request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function verify( WP_REST_Request $request ) {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return $this->check(
			array(
				'product'   => (string) $request->get_header( self::HEADER_PRODUCT ),
				'timestamp' => (string) $request->get_header( self::HEADER_TIMESTAMP ),
				'nonce'     => (string) $request->get_header( self::HEADER_NONCE ),
				'signature' => (string) $request->get_header( self::HEADER_SIGNATURE ),
			),
			(string) $request->get_method(),
			self::path_from_uri( $uri ),
			(string) $request->get_body(),
			(string) $request->get_param( 'site_uuid' )
		);
	}

	/**
	 * Verify headers + body (unit-testable).
	 *
	 * @param array<string, string> $headers         product, timestamp, nonce, signature.
	 * @param string                $method          HTTP method.
	 * @param string                $path_with_query Signed path.
	 * @param string                $raw_body        Raw body.
	 * @param string                $site_uuid       Optional body site_uuid.
	 * @return true|WP_Error
	 */
	public function check( array $headers, $method, $path_with_query, $raw_body, $site_uuid = '' ) {
		if ( ! $this->settings->has_consent() ) {
			return new WP_Error( 'consent_required', __( 'Connect to Nexbrin Cloud first. Installing the plugin is not consent.', 'builder-relay' ), array( 'status' => 403 ) );
		}
		if ( ! $this->settings->is_connected() ) {
			return new WP_Error( 'not_connected', __( 'Connect this site to Nexbrin Cloud first. Your existing local pair still works.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		$secret = $this->settings->callback_secret();
		if ( '' === $secret ) {
			return new WP_Error( 'wake_invalid', __( 'This site has no Cloud wake secret. Disconnect and Connect again, or wait for the poll fallback.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		$product = isset( $headers['product'] ) ? (string) $headers['product'] : '';
		if ( self::PRODUCT !== $product ) {
			return new WP_Error( 'product_mismatch', __( 'Cloud wake product header is not builder-relay.', 'builder-relay' ), array( 'status' => 403 ) );
		}

		$timestamp = isset( $headers['timestamp'] ) ? (string) $headers['timestamp'] : '';
		if ( ! preg_match( '/^\d+$/', $timestamp ) ) {
			return new WP_Error( 'wake_expired', __( 'Cloud wake timestamp is missing or invalid.', 'builder-relay' ), array( 'status' => 401 ) );
		}
		if ( abs( time() - (int) $timestamp ) > self::SKEW_SECONDS ) {
			return new WP_Error( 'wake_expired', __( 'Cloud wake timestamp is outside the allowed window.', 'builder-relay' ), array( 'status' => 401 ) );
		}

		$nonce = isset( $headers['nonce'] ) ? (string) $headers['nonce'] : '';
		if ( '' === $nonce ) {
			return new WP_Error( 'wake_replay', __( 'Cloud wake nonce is missing.', 'builder-relay' ), array( 'status' => 401 ) );
		}
		if ( ! $this->consume_nonce( $nonce ) ) {
			return new WP_Error( 'wake_replay', __( 'Cloud wake nonce was already used.', 'builder-relay' ), array( 'status' => 401 ) );
		}

		$expected = self::sign( $secret, $timestamp, $nonce, $method, $path_with_query, $raw_body );
		$given    = isset( $headers['signature'] ) ? (string) $headers['signature'] : '';
		if ( '' === $given || ! hash_equals( $expected, $given ) ) {
			return new WP_Error( 'wake_invalid', __( 'Cloud wake signature is invalid.', 'builder-relay' ), array( 'status' => 401 ) );
		}

		$site_uuid = (string) $site_uuid;
		if ( '' !== $site_uuid ) {
			$local = (string) get_option( 'builder_relay_site_uuid', '' );
			if ( '' !== $local && ! hash_equals( $local, $site_uuid ) ) {
				return new WP_Error( 'site_mismatch', __( 'Cloud wake site_uuid does not match this WordPress site.', 'builder-relay' ), array( 'status' => 403 ) );
			}
		}

		return true;
	}

	/**
	 * Store nonce for ~10 minutes. False if already seen.
	 *
	 * @param string $nonce Nonce.
	 * @return bool
	 */
	public function consume_nonce( $nonce ) {
		$nonce = (string) $nonce;
		if ( '' === $nonce ) {
			return false;
		}

		$now  = time();
		$rows = get_option( self::NONCES, array() );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}

		foreach ( $rows as $key => $expires ) {
			if ( (int) $expires < $now ) {
				unset( $rows[ $key ] );
			}
		}

		if ( isset( $rows[ $nonce ] ) ) {
			update_option( self::NONCES, $rows, false );
			return false;
		}

		$rows[ $nonce ] = $now + self::NONCE_TTL;
		update_option( self::NONCES, $rows, false );
		return true;
	}
}
