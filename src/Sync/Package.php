<?php
/**
 * Intermediate package schema builder-relay/v1.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Package helper.
 */
class Package {

	const SCHEMA = 'builder-relay/v1';

	/**
	 * Wrap items.
	 *
	 * @param string               $adapter Adapter id.
	 * @param array<string, mixed> $source  Source meta.
	 * @param array<int, mixed>    $items   Items.
	 * @return array<string, mixed>
	 */
	public function wrap( $adapter, array $source, array $items ) {
		return array(
			'schema'      => self::SCHEMA,
			'exported_at' => gmdate( 'c' ),
			'adapter'     => $adapter,
			'source'      => $source,
			'items'       => $items,
		);
	}

	/**
	 * Validate a decoded package.
	 *
	 * @param mixed $data Data.
	 * @return true|string
	 */
	public function validate( $data ) {
		if ( ! is_array( $data ) ) {
			return 'invalid_package';
		}
		if ( ! isset( $data['schema'] ) || self::SCHEMA !== $data['schema'] ) {
			return 'unsupported_schema';
		}
		if ( empty( $data['adapter'] ) || empty( $data['items'] ) || ! is_array( $data['items'] ) ) {
			return 'invalid_package';
		}
		return true;
	}

	/**
	 * Stable key.
	 *
	 * @param string $site_uuid UUID.
	 * @param string $adapter   Adapter.
	 * @param string $source_id ID.
	 * @return string
	 */
	public function stable_key( $site_uuid, $adapter, $source_id ) {
		return $site_uuid . '/' . $adapter . '/' . $source_id;
	}
}
