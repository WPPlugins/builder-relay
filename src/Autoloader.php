<?php
/**
 * PSR-4 autoloader for Nexbrin\BuilderRelay.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Autoloader.
 */
class Autoloader {

	/**
	 * Register spl_autoload.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Load a class file.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		$prefix = 'Nexbrin\\BuilderRelay\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
		$path     = BUILDER_RELAY_DIR . 'src/' . $relative . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
