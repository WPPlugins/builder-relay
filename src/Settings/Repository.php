<?php
/**
 * Plugin settings.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings repository.
 */
class Repository {

	const OPTION = 'builder_relay_settings';

	/**
	 * Get all settings.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args(
			$stored,
			array(
				'serve_enabled'        => true,
				'receive_enabled'      => true,
				'auto_refresh_enabled' => true,
			)
		);
	}

	/**
	 * Get one key.
	 *
	 * @param string $key     Key.
	 * @param mixed  $fallback Fallback when the key is missing.
	 * @return mixed
	 */
	public function get( $key, $fallback = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Update settings.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public function update( array $input ) {
		$current = $this->all();
		if ( array_key_exists( 'serve_enabled', $input ) ) {
			$current['serve_enabled'] = (bool) $input['serve_enabled'];
		}
		if ( array_key_exists( 'receive_enabled', $input ) ) {
			$current['receive_enabled'] = (bool) $input['receive_enabled'];
		}
		if ( array_key_exists( 'auto_refresh_enabled', $input ) ) {
			$current['auto_refresh_enabled'] = (bool) $input['auto_refresh_enabled'];
		}
		update_option( self::OPTION, $current, false );
		return $current;
	}

	/**
	 * Allow HTTP for local/dev remote URLs.
	 *
	 * @return bool
	 */
	public function allow_insecure_http() {
		$debug = ( defined( 'WP_DEBUG' ) && WP_DEBUG )
			|| ( defined( 'WP_ENVIRONMENT_TYPE' ) && 'local' === WP_ENVIRONMENT_TYPE );
		return (bool) apply_filters( 'builder_relay_allow_insecure_api', $debug );
	}
}
