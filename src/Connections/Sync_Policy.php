<?php
/**
 * Serve / receive gates.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Connections;

use Nexbrin\BuilderRelay\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sync policy.
 */
class Sync_Policy {

	/**
	 * Settings.
	 *
	 * @var Repository
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Repository $settings Settings.
	 */
	public function __construct( Repository $settings ) {
		$this->settings = $settings;
	}

	/**
	 * This site may serve inbound catalog/items.
	 *
	 * @return bool
	 */
	public function can_serve() {
		$allowed = (bool) $this->settings->get( 'serve_enabled', true );
		return (bool) apply_filters( 'builder_relay_can_serve', $allowed );
	}

	/**
	 * This site may receive remote libraries.
	 *
	 * @param array<string, mixed>|null $connection Connection.
	 * @return bool
	 */
	public function can_receive( $connection = null ) {
		$allowed = (bool) $this->settings->get( 'receive_enabled', true );
		if ( is_array( $connection ) && empty( $connection['enabled'] ) ) {
			$allowed = false;
		}
		return (bool) apply_filters( 'builder_relay_can_receive', $allowed, $connection );
	}
}
