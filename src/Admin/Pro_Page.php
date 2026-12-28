<?php
/**
 * Upgrade submenu. Same account screen as Connect.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upgrade screen.
 */
class Pro_Page {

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
		add_action( 'admin_menu', array( $this, 'menu' ), 12 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Submenu under Builder Relay.
	 *
	 * @return void
	 */
	public function menu() {
		if ( ! apply_filters( 'builder_relay_show_pro_teaser', true ) ) {
			return;
		}

		$this->hook = add_submenu_page(
			'builder-relay',
			__( 'Upgrade', 'builder-relay' ),
			__( 'Upgrade', 'builder-relay' ),
			Capabilities::manage(),
			'builder-relay-get-pro',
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
