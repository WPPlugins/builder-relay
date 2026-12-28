<?php
/**
 * Shared admin CSS for Builder Relay screens.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assets.
 */
class Assets {

	/**
	 * Enqueue the admin stylesheet once.
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		$css = BUILDER_RELAY_DIR . 'assets/admin/admin.css';
		wp_enqueue_style(
			'builder-relay-admin',
			BUILDER_RELAY_URL . 'assets/admin/admin.css',
			array(),
			file_exists( $css ) ? (string) filemtime( $css ) : BUILDER_RELAY_VERSION
		);
	}

	/**
	 * Menu pills on every admin screen (scoped to this plugin’s menu).
	 *
	 * @return void
	 */
	public static function enqueue_menu_style() {
		$css = BUILDER_RELAY_DIR . 'assets/admin/menu.css';
		wp_enqueue_style(
			'builder-relay-menu',
			BUILDER_RELAY_URL . 'assets/admin/menu.css',
			array(),
			file_exists( $css ) ? (string) filemtime( $css ) : BUILDER_RELAY_VERSION
		);
	}
}
