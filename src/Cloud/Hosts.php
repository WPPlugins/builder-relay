<?php
/**
 * Cloud API and merchant-app hosts (same pattern as Catalog Doctor).
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hosts.
 */
class Hosts {

	const PRODUCTION_API_URL = 'https://api.builderrelay.com';
	const PRODUCTION_APP_URL = 'https://app.builderrelay.com';

	const STAGING_API_URL = 'https://staging-api.builderrelay.com';
	const STAGING_APP_URL = 'https://staging-app.builderrelay.com';

	const PRODUCTION_PRIVACY_URL = 'https://nexbrin.com/privacy-policy/';
	const PRODUCTION_TERMS_URL   = 'https://nexbrin.com/terms-of-service/';
	const STAGING_PRIVACY_URL    = 'https://dev.nexbrin.com/privacy-policy/';
	const STAGING_TERMS_URL      = 'https://dev.nexbrin.com/terms-of-service/';

	/**
	 * Resolved product API origin (no trailing slash).
	 *
	 * @return string
	 */
	public static function api_base_url() {
		if ( defined( 'BUILDER_RELAY_API_BASE_URL' ) && BUILDER_RELAY_API_BASE_URL ) {
			$url = untrailingslashit( (string) BUILDER_RELAY_API_BASE_URL );
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_API_URL;
		} else {
			$url = self::PRODUCTION_API_URL;
		}

		/**
		 * Resolved Builder Relay Cloud API origin. Constant wins before this filter.
		 *
		 * @param string $url API base URL without a trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'builder_relay_api_base_url', $url ) );
	}

	/**
	 * Merchant portal origin (pairing / account). No trailing slash.
	 *
	 * @return string
	 */
	public static function app_url() {
		if ( defined( 'BUILDER_RELAY_APP_URL' ) && BUILDER_RELAY_APP_URL ) {
			$url = untrailingslashit( (string) BUILDER_RELAY_APP_URL );
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_APP_URL;
		} else {
			$url = self::PRODUCTION_APP_URL;
		}

		/**
		 * Builder Relay merchant app URL (pairing and My Account).
		 *
		 * @param string $url App origin without a trailing slash.
		 */
		return untrailingslashit( (string) apply_filters( 'builder_relay_app_url', $url ) );
	}

	/**
	 * Privacy Policy URL for consent copy.
	 *
	 * @return string
	 */
	public static function privacy_policy_url() {
		if ( defined( 'BUILDER_RELAY_PRIVACY_POLICY_URL' ) && BUILDER_RELAY_PRIVACY_POLICY_URL ) {
			$url = (string) BUILDER_RELAY_PRIVACY_POLICY_URL;
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_PRIVACY_URL;
		} else {
			$url = self::PRODUCTION_PRIVACY_URL;
		}

		/**
		 * Privacy Policy URL.
		 *
		 * @param string $url Absolute URL.
		 */
		return esc_url_raw( (string) apply_filters( 'builder_relay_privacy_policy_url', $url ) );
	}

	/**
	 * Terms of Service URL for consent copy.
	 *
	 * @return string
	 */
	public static function terms_url() {
		if ( defined( 'BUILDER_RELAY_TERMS_URL' ) && BUILDER_RELAY_TERMS_URL ) {
			$url = (string) BUILDER_RELAY_TERMS_URL;
		} elseif ( self::environment_uses_staging_hosts() ) {
			$url = self::STAGING_TERMS_URL;
		} else {
			$url = self::PRODUCTION_TERMS_URL;
		}

		/**
		 * Terms of Service URL.
		 *
		 * @param string $url Absolute URL.
		 */
		return esc_url_raw( (string) apply_filters( 'builder_relay_terms_url', $url ) );
	}

	/**
	 * WordPress environment type.
	 *
	 * @return string
	 */
	public static function environment_type() {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			return strtolower( (string) wp_get_environment_type() );
		}
		if ( defined( 'WP_ENVIRONMENT_TYPE' ) && WP_ENVIRONMENT_TYPE ) {
			return strtolower( (string) WP_ENVIRONMENT_TYPE );
		}
		return 'production';
	}

	/**
	 * Local / development / staging sites use staging Cloud hosts.
	 *
	 * @return bool
	 */
	public static function environment_uses_staging_hosts() {
		return in_array( self::environment_type(), array( 'local', 'development', 'staging' ), true );
	}
}
