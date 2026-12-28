<?php
/**
 * In-memory ID map (persisted by Pipeline when WordPress is loaded).
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ID map.
 */
class Id_Map {

	/**
	 * Map.
	 *
	 * @var array<string, string>
	 */
	private $map = array();

	/**
	 * Remember a mapping.
	 *
	 * @param string $type      Entity type.
	 * @param string $source_id Source ID.
	 * @param string $target_id Target ID.
	 * @return void
	 */
	public function set( $type, $source_id, $target_id ) {
		$this->map[ $type . ':' . $source_id ] = (string) $target_id;
	}

	/**
	 * Get a mapping.
	 *
	 * @param string $type      Entity type.
	 * @param string $source_id Source ID.
	 * @return string|null
	 */
	public function get( $type, $source_id ) {
		$key = $type . ':' . $source_id;
		return isset( $this->map[ $key ] ) ? $this->map[ $key ] : null;
	}

	/**
	 * All mappings.
	 *
	 * @return array<string, string>
	 */
	public function all() {
		return $this->map;
	}

	/**
	 * Load persisted mappings for a source site so a later refresh updates the same posts.
	 *
	 * @param string $source_uuid Source site UUID.
	 * @return void
	 */
	public function hydrate( $source_uuid ) {
		$source_uuid = (string) $source_uuid;
		if ( '' === $source_uuid || ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
			return;
		}

		global $wpdb;
		if ( ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom id-map table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT entity_type, source_id, target_id FROM %i WHERE source_site_uuid = %s',
				$wpdb->prefix . 'builder_relay_id_maps',
				$source_uuid
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			if ( empty( $row['entity_type'] ) || ! isset( $row['source_id'] ) ) {
				continue;
			}
			$this->set( (string) $row['entity_type'], (string) $row['source_id'], isset( $row['target_id'] ) ? (string) $row['target_id'] : '' );
		}
	}
}
