<?php
/**
 * Encrypt connection tokens at rest.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encryption.
 */
class Encryption {

	/**
	 * Encrypt a string.
	 *
	 * @param string $plain Plain text.
	 * @return string
	 */
	public function encrypt( $plain ) {
		$plain = (string) $plain;
		$key   = $this->key();
		$iv    = random_bytes( 16 );
		$raw   = openssl_encrypt( $plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv );
		if ( false === $raw ) {
			return '';
		}
		return base64_encode( $iv . $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a string.
	 *
	 * @param string $encoded Encoded payload.
	 * @return string
	 */
	public function decrypt( $encoded ) {
		$blob = base64_decode( (string) $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $blob || strlen( $blob ) < 17 ) {
			return '';
		}
		$iv  = substr( $blob, 0, 16 );
		$raw = substr( $blob, 16 );
		$out = openssl_decrypt( $raw, 'AES-256-CBC', $this->key(), OPENSSL_RAW_DATA, $iv );
		return ( false === $out ) ? '' : $out;
	}

	/**
	 * Derive a key from WordPress salts.
	 *
	 * @return string
	 */
	private function key() {
		$material  = defined( 'AUTH_KEY' ) ? AUTH_KEY : '';
		$material .= defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : 'builder-relay';
		return hash( 'sha256', $material, true );
	}
}
