<?php
/**
 * Hash pairing codes and compare.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Token hasher (no WordPress dependency).
 */
class Token_Hasher {

	/**
	 * Hash a secret.
	 *
	 * @param string $plain Plain secret.
	 * @return string
	 */
	public function hash( $plain ) {
		return hash( 'sha256', (string) $plain );
	}

	/**
	 * Timing-safe compare.
	 *
	 * @param string $plain Plain secret.
	 * @param string $hash  Stored hash.
	 * @return bool
	 */
	public function verify( $plain, $hash ) {
		$computed = $this->hash( $plain );
		return hash_equals( (string) $hash, $computed );
	}
}
