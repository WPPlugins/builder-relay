<?php
/**
 * Adapter registry. Free zip registers Gutenberg only.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registry.
 */
class Registry {

	/**
	 * Adapters.
	 *
	 * @var array<string, Adapter_Interface>
	 */
	private $adapters = array();

	/**
	 * Register.
	 *
	 * @param Adapter_Interface $adapter Adapter.
	 * @return void
	 */
	public function register( Adapter_Interface $adapter ) {
		$this->adapters[ $adapter->id() ] = $adapter;
	}

	/**
	 * Get one.
	 *
	 * @param string $id ID.
	 * @return Adapter_Interface|null
	 */
	public function get( $id ) {
		return isset( $this->adapters[ $id ] ) ? $this->adapters[ $id ] : null;
	}

	/**
	 * Available adapters.
	 *
	 * @return array<string, Adapter_Interface>
	 */
	public function available() {
		$out = array();
		foreach ( $this->adapters as $id => $adapter ) {
			if ( $adapter->is_available() ) {
				$out[ $id ] = $adapter;
			}
		}
		return $out;
	}

	/**
	 * Summaries for admin.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function summaries() {
		$out = array();
		foreach ( $this->adapters as $adapter ) {
			$out[] = array(
				'id'        => $adapter->id(),
				'label'     => $adapter->label(),
				'available' => $adapter->is_available(),
			);
		}
		return $out;
	}
}
