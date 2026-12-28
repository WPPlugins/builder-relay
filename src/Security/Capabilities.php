<?php
/**
 * Capability helpers.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capabilities.
 */
class Capabilities {

	/**
	 * Manage capability.
	 *
	 * @return string
	 */
	public static function manage() {
		return (string) apply_filters( 'builder_relay_manage_capability', 'manage_options' );
	}

	/**
	 * Current user can manage.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::manage() );
	}

	/**
	 * REST permission callback.
	 *
	 * @return bool
	 */
	public static function rest_manage() {
		return self::current_user_can_manage();
	}
}
