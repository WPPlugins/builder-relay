<?php
/**
 * Walk Gutenberg block arrays (no WordPress bootstrap required).
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Adapters;

use Nexbrin\BuilderRelay\Sync\Id_Map;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gutenberg block walker.
 */
class Gutenberg_Blocks {

	/**
	 * Collect attachment IDs from parsed blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @return array<int, int>
	 */
	public function collect_attachment_ids( array $blocks ) {
		$ids = array();
		$this->walk(
			$blocks,
			static function ( $attrs ) use ( &$ids ) {
				foreach ( array( 'id', 'mediaId', 'mediaID' ) as $key ) {
					if ( isset( $attrs[ $key ] ) && is_numeric( $attrs[ $key ] ) ) {
						$ids[] = (int) $attrs[ $key ];
					}
				}
				if ( ! empty( $attrs['ids'] ) && is_array( $attrs['ids'] ) ) {
					foreach ( $attrs['ids'] as $id ) {
						if ( is_numeric( $id ) ) {
							$ids[] = (int) $id;
						}
					}
				}
			}
		);
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Remap attachment IDs.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @param Id_Map                           $map    Map.
	 * @return array<int, array<string, mixed>>
	 */
	public function remap_attachment_ids( array $blocks, Id_Map $map ) {
		foreach ( $blocks as $i => $block ) {
			if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				foreach ( array( 'id', 'mediaId', 'mediaID' ) as $key ) {
					if ( isset( $block['attrs'][ $key ] ) && is_numeric( $block['attrs'][ $key ] ) ) {
						$new = $map->get( 'attachment', (string) $block['attrs'][ $key ] );
						if ( null !== $new ) {
							$blocks[ $i ]['attrs'][ $key ] = (int) $new;
						}
					}
				}
				if ( ! empty( $block['attrs']['ids'] ) && is_array( $block['attrs']['ids'] ) ) {
					$mapped = array();
					foreach ( $block['attrs']['ids'] as $id ) {
						if ( is_numeric( $id ) ) {
							$new      = $map->get( 'attachment', (string) $id );
							$mapped[] = null !== $new ? (int) $new : (int) $id;
						}
					}
					$blocks[ $i ]['attrs']['ids'] = $mapped;
				}
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = $this->remap_attachment_ids( $block['innerBlocks'], $map );
			}
		}
		return $blocks;
	}

	/**
	 * Walk attrs.
	 *
	 * @param array<int, array<string, mixed>> $blocks   Blocks.
	 * @param callable                         $callback Callback.
	 * @return void
	 */
	private function walk( array $blocks, $callback ) {
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
				$callback( $block['attrs'] );
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->walk( $block['innerBlocks'], $callback );
			}
		}
	}
}
