<?php
/**
 * Builder adapter contract.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Adapters;

use Nexbrin\BuilderRelay\Sync\Id_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapter interface.
 */
interface Adapter_Interface {

	/**
	 * Adapter id.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Builder is present and enabled.
	 *
	 * @return bool
	 */
	public function is_available();

	/**
	 * Catalog items.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_items();

	/**
	 * Export one item.
	 *
	 * @param int $id Source ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function export_item( $id );

	/**
	 * Import one item.
	 *
	 * @param array<string, mixed> $item Item.
	 * @param Id_Map               $map  ID map.
	 * @return int|\WP_Error Target ID.
	 */
	public function import_item( array $item, Id_Map $map );
}
