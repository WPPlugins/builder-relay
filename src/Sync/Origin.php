<?php
/**
 * Marks posts imported via Builder Relay so catalogs do not re-serve them.
 *
 * Bidirectional pairs otherwise auto-sync copies of copies (Elementor feedback loop).
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Origin meta + id-map target exclusion for inbound catalogs.
 */
class Origin {

	const META_SITE     = '_builder_relay_source_site_uuid';
	const META_ID       = '_builder_relay_source_id';
	const META_ADAPTER  = '_builder_relay_source_adapter';
	const TARGET_CACHE  = 'builder_relay_mapped_targets';

	/**
	 * Remember where a local post came from.
	 *
	 * @param int    $post_id     Local post ID.
	 * @param string $site_uuid   Source site UUID.
	 * @param mixed  $source_id   Source post ID.
	 * @param string $adapter     Adapter id.
	 * @return void
	 */
	public static function stamp( $post_id, $site_uuid, $source_id, $adapter = '' ) {
		$post_id   = (int) $post_id;
		$site_uuid = sanitize_text_field( (string) $site_uuid );
		if ( $post_id < 1 || '' === $site_uuid ) {
			return;
		}

		update_post_meta( $post_id, self::META_SITE, $site_uuid );
		update_post_meta( $post_id, self::META_ID, sanitize_text_field( (string) $source_id ) );
		if ( '' !== (string) $adapter ) {
			update_post_meta( $post_id, self::META_ADAPTER, sanitize_key( (string) $adapter ) );
		}

		self::forget_target_cache();
	}

	/**
	 * Whether this post was imported by Builder Relay (has origin meta).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_relayed( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		$uuid = get_post_meta( $post_id, self::META_SITE, true );
		return is_string( $uuid ) && '' !== $uuid;
	}

	/**
	 * Serve only native library posts (not Relay imports / id-map targets).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function should_serve( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}
		if ( self::is_relayed( $post_id ) ) {
			return false;
		}
		$targets = self::mapped_target_ids();
		return empty( $targets[ $post_id ] );
	}

	/**
	 * Local post IDs that are id-map targets (imported copies), keyed by id => true.
	 *
	 * @return array<int, bool>
	 */
	public static function mapped_target_ids() {
		$cached = wp_cache_get( self::TARGET_CACHE, 'builder_relay' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$out = array();
		if ( ! isset( $GLOBALS['wpdb'] ) || ! is_object( $GLOBALS['wpdb'] ) ) {
			return $out;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom id-map table.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT target_id FROM %i WHERE entity_type = %s',
				$wpdb->prefix . 'builder_relay_id_maps',
				'post'
			)
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					$out[ $id ] = true;
				}
			}
		}

		wp_cache_set( self::TARGET_CACHE, $out, 'builder_relay', 60 );
		return $out;
	}

	/**
	 * Drop the per-request / object-cache set after new imports.
	 *
	 * @return void
	 */
	public static function forget_target_cache() {
		wp_cache_delete( self::TARGET_CACHE, 'builder_relay' );
	}
}
