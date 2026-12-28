<?php
/**
 * Validate remote URLs before the site fetches them.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SSRF guard.
 */
class Ssrf_Guard {

	/**
	 * Validate a remote site URL.
	 *
	 * @param string $url        URL.
	 * @param bool   $allow_http Allow http (local/dev).
	 * @return true|string True or error code.
	 */
	public function validate( $url, $allow_http = false ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return 'invalid_url';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return 'invalid_url';
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'https' !== $scheme ) {
			if ( ! ( 'http' === $scheme && $allow_http ) ) {
				return 'https_required';
			}
		}

		$host = strtolower( (string) $parts['host'] );
		if ( $this->is_blocked_host( $host ) && ! $allow_http ) {
			return 'blocked_host';
		}

		return true;
	}

	/**
	 * Normalize a home URL (scheme + host + path, no query).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function normalize( $url ) {
		$parts = wp_parse_url( trim( (string) $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
		$host   = strtolower( $parts['host'] );
		$path   = isset( $parts['path'] ) ? untrailingslashit( $parts['path'] ) : '';
		$out    = $scheme . '://' . $host;
		if ( isset( $parts['port'] ) ) {
			$out .= ':' . (int) $parts['port'];
		}
		$out .= $path;
		return trailingslashit( $out );
	}

	/**
	 * Host from a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function host( $url ) {
		$parts = wp_parse_url( (string) $url );
		return ( is_array( $parts ) && ! empty( $parts['host'] ) ) ? strtolower( (string) $parts['host'] ) : '';
	}

	/**
	 * Block loopback/private hosts unless allowed.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private function is_blocked_host( $host ) {
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return true;
		}
		if ( 0 === strpos( $host, '10.' ) || 0 === strpos( $host, '192.168.' ) || 0 === strpos( $host, '169.254.' ) ) {
			return true;
		}
		return false;
	}
}
