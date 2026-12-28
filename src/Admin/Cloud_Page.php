<?php
/**
 * Connect submenu. Consent before any Cloud HTTP.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cloud connect screen.
 */
class Cloud_Page {

	/**
	 * Hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 11 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Submenu under Builder Relay.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hook = add_submenu_page(
			'builder-relay',
			__( 'Connect Account', 'builder-relay' ),
			__( 'Connect Account', 'builder-relay' ),
			Capabilities::manage(),
			'builder-relay-connect',
			array( $this, 'render' )
		);
	}

	/**
	 * Assets on this screen only.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function assets( $hook ) {
		Account_Screen::enqueue( $this->hook === $hook );
	}

	/**
	 * Screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		Account_Screen::render();
	}
}
