<?php
/**
 * Normalize Cloud plan caps. Prefer servers/clients/connections.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entitlements.
 */
class Entitlements {

	/**
	 * Display-safe caps. max_site_pairs maps to max_connections when Cloud
	 * has not sent the newer keys.
	 *
	 * @param array<string, mixed> $raw entitlements object from Cloud.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $raw ) {
		$servers     = self::int_or_null( $raw, 'max_servers' );
		$clients     = self::int_or_null( $raw, 'max_clients' );
		$connections = self::int_or_null( $raw, 'max_connections' );
		$pairs       = self::int_or_null( $raw, 'max_site_pairs' );

		if ( null === $connections && null !== $pairs ) {
			$connections = $pairs;
		}
		if ( null === $pairs && null !== $connections ) {
			$pairs = $connections;
		}

		$out = array();
		if ( null !== $servers ) {
			$out['max_servers'] = $servers;
		}
		if ( null !== $clients ) {
			$out['max_clients'] = $clients;
		}
		if ( null !== $connections ) {
			$out['max_connections'] = $connections;
		}
		if ( null !== $pairs ) {
			$out['max_site_pairs'] = $pairs;
		}
		if ( array_key_exists( 'pro_updates', $raw ) ) {
			$out['pro_updates'] = (bool) $raw['pro_updates'];
		}

		return $out;
	}

	/**
	 * Usage counters with site_pairs compat.
	 *
	 * @param array<string, mixed> $raw usage object.
	 * @return array<string, int>
	 */
	public static function normalize_usage( array $raw ) {
		$out = array();
		foreach ( array( 'servers', 'clients', 'connections', 'site_pairs' ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
				$out[ $key ] = (int) $raw[ $key ];
			}
		}
		if ( ! isset( $out['connections'] ) && isset( $out['site_pairs'] ) ) {
			$out['connections'] = $out['site_pairs'];
		}
		if ( ! isset( $out['site_pairs'] ) && isset( $out['connections'] ) ) {
			$out['site_pairs'] = $out['connections'];
		}
		return $out;
	}

	/**
	 * Optional int.
	 *
	 * @param array<string, mixed> $raw Raw.
	 * @param string               $key Key.
	 * @return int|null
	 */
	private static function int_or_null( array $raw, $key ) {
		if ( ! isset( $raw[ $key ] ) || ! is_numeric( $raw[ $key ] ) ) {
			return null;
		}
		return (int) $raw[ $key ];
	}
}
