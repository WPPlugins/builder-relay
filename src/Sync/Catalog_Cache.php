<?php
/**
 * Cached remote catalog and pattern bodies.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

use Nexbrin\BuilderRelay\Connections\Remote_Client;
use Nexbrin\BuilderRelay\Connections\Store;
use Nexbrin\BuilderRelay\Connections\Sync_Policy;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalog cache.
 */
class Catalog_Cache {

	const CATALOG        = 'builder_relay_catalog';
	const PATTERNS       = 'builder_relay_patterns';
	const AUTO_SYNC      = 'builder_relay_auto_sync_queue';
	const AUTO_SYNC_HOOK = 'builder_relay_process_auto_sync';
	const BATCH_SIZE     = 5;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Remote.
	 *
	 * @var Remote_Client
	 */
	private $remote;

	/**
	 * Policy.
	 *
	 * @var Sync_Policy
	 */
	private $policy;

	/**
	 * Pipeline.
	 *
	 * @var Pipeline
	 */
	private $pipeline;

	/**
	 * Constructor.
	 *
	 * @param Store         $store    Store.
	 * @param Remote_Client $remote   Remote.
	 * @param Sync_Policy   $policy   Policy.
	 * @param Pipeline      $pipeline Pipeline.
	 */
	public function __construct( Store $store, Remote_Client $remote, Sync_Policy $policy, Pipeline $pipeline ) {
		$this->store    = $store;
		$this->remote   = $remote;
		$this->policy   = $policy;
		$this->pipeline = $pipeline;
	}

	/**
	 * Hook background auto-sync processor.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( self::AUTO_SYNC_HOOK, array( $this, 'process_auto_sync' ) );
	}

	/**
	 * Pages stay behind Import. Templates/blocks sync on Refresh.
	 *
	 * @param array<string, mixed> $item Catalog row or package item.
	 * @return bool
	 */
	public static function needs_manual_import( array $item ) {
		$adapter = isset( $item['adapter'] ) ? strtolower( (string) $item['adapter'] ) : 'gutenberg';
		$type    = self::item_type( $adapter, $item );
		if ( 'pages' === $adapter ) {
			return true;
		}
		return 'beaver' === $adapter && 'beaver_page' === $type;
	}

	/**
	 * Whether Refresh should upsert this item into a local builder library.
	 *
	 * Gutenberg stays cache-only (inserter). Pages stay behind Import.
	 *
	 * @param array<string, mixed> $item Catalog row.
	 * @return bool
	 */
	public static function should_auto_sync( array $item ) {
		if ( self::needs_manual_import( $item ) ) {
			return false;
		}
		$adapter = isset( $item['adapter'] ) ? strtolower( (string) $item['adapter'] ) : 'gutenberg';
		$default = ( 'gutenberg' !== $adapter );
		return (bool) apply_filters( 'builder_relay_auto_sync_item', $default, $item );
	}

	/**
	 * Normalize a catalog or package type.
	 *
	 * @param string               $adapter Adapter id.
	 * @param array<string, mixed> $item    Row.
	 * @return string
	 */
	public static function item_type( $adapter, array $item ) {
		if ( isset( $item['type'] ) && '' !== (string) $item['type'] ) {
			return strtolower( (string) $item['type'] );
		}
		$post_type = isset( $item['post_type'] ) ? strtolower( (string) $item['post_type'] ) : '';
		if ( 'beaver' === $adapter && 'page' === $post_type ) {
			return 'beaver_page';
		}
		return $post_type;
	}

	/**
	 * Cache TTL.
	 *
	 * @return int
	 */
	public function ttl() {
		return (int) apply_filters( 'builder_relay_catalog_ttl', HOUR_IN_SECONDS );
	}

	/**
	 * Cached catalog rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function items() {
		$items = get_transient( self::CATALOG );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Cached pattern bodies for the inserter.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function patterns() {
		$items = get_transient( self::PATTERNS );
		return is_array( $items ) ? $items : array();
	}

	/**
	 * Pending Elementor/Beaver upserts left after the last refresh.
	 *
	 * @return int
	 */
	public function pending_auto_sync() {
		$queue = get_option( self::AUTO_SYNC, array() );
		return is_array( $queue ) ? count( $queue ) : 0;
	}

	/**
	 * Fetch catalogs and Gutenberg bodies. Queue template upserts for background work.
	 *
	 * @param int $connection_id Optional. Refresh only this pair. 0 = every enabled pair.
	 * @return array<string, mixed>|WP_Error
	 */
	public function refresh( $connection_id = 0 ) {
		if ( ! $this->policy->can_receive() ) {
			return new WP_Error( 'sync_disabled', __( 'Receiving is turned off on this site.', 'builder-relay' ) );
		}

		$only            = (int) $connection_id;
		$items           = array();
		$patterns        = array();
		$errors          = array();
		$had_success     = false;
		$auto_sync_jobs  = array();
		$previous_items  = $this->items();
		$previous_patts  = $this->patterns();

		if ( $only > 0 ) {
			$target = $this->store->get( $only );
			if ( ! $target ) {
				return new WP_Error( 'not_found', __( 'Connection not found.', 'builder-relay' ), array( 'status' => 404 ) );
			}
			if ( empty( $target['enabled'] ) || ! $this->policy->can_receive( $target ) ) {
				return new WP_Error( 'sync_disabled', __( 'This connection is paused or receiving is off.', 'builder-relay' ), array( 'status' => 403 ) );
			}
			$items    = $this->without_connection( $previous_items, $only );
			$patterns = $this->without_connection( $previous_patts, $only );
		}

		foreach ( $this->store->all() as $conn ) {
			if ( $only > 0 && (int) $conn['id'] !== $only ) {
				continue;
			}
			if ( empty( $conn['enabled'] ) ) {
				continue;
			}
			if ( ! $this->policy->can_receive( $conn ) ) {
				continue;
			}

			$raw = $this->store->get_raw( (int) $conn['id'] );
			if ( ! $raw ) {
				continue;
			}

			$token      = $this->store->token( $raw );
			$started_ms = (int) round( microtime( true ) * 1000 );
			$catalog    = $this->remote->get( $raw['remote_url'], 'catalog', $token );
			if ( is_wp_error( $catalog ) ) {
				$errors[] = $catalog->get_error_message();
				$code     = (string) $catalog->get_error_code();
				if ( in_array( $code, array( '', 'http_request_failed', 'http_failure' ), true ) ) {
					$code = 'unreachable';
				}
				$duration_ms = (int) round( microtime( true ) * 1000 ) - $started_ms;
				self::remember_health( (int) $conn['id'], $code );
				/**
				 * Catalog pull failed. Do not delete the Cloud-mapped row.
				 *
				 * @param array<string, mixed> $conn    Public connection row.
				 * @param array<string, mixed> $metrics Error + duration.
				 */
				do_action(
					'builder_relay_catalog_pull_failed',
					$conn,
					array(
						'status'        => 'failed',
						'duration_ms'   => max( 0, $duration_ms ),
						'error_code'    => $code,
						'error_message' => $catalog->get_error_message(),
						'item_count'    => 0,
					)
				);
				continue;
			}

			$had_success = true;
			$rows        = ( ! empty( $catalog['items'] ) && is_array( $catalog['items'] ) ) ? $catalog['items'] : array();
			foreach ( $rows as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item['connection_id'] = (int) $conn['id'];
				$items[]               = $item;

				$adapter = isset( $item['adapter'] ) ? sanitize_key( $item['adapter'] ) : 'gutenberg';
				$id      = isset( $item['id'] ) ? (int) $item['id'] : 0;
				$sync    = self::should_auto_sync( $item );
				if ( $id < 1 ) {
					continue;
				}

				// Gutenberg: fetch bodies for the inserter. Templates: queue upserts (do not block Refresh).
				if ( 'gutenberg' === $adapter ) {
					$pkg = $this->remote->get( $raw['remote_url'], 'items/' . $adapter . '/' . $id, $token );
					if ( is_wp_error( $pkg ) || empty( $pkg['items'][0] ) || ! is_array( $pkg['items'][0] ) ) {
						continue;
					}
					$pkg        = $this->ensure_source_uuid( $pkg, $raw );
					$patterns[] = array(
						'connection_id' => (int) $conn['id'],
						'source_id'     => $id,
						'adapter'       => $adapter,
						'title'         => isset( $item['title'] ) ? (string) $item['title'] : '',
						'slug'          => isset( $item['slug'] ) ? (string) $item['slug'] : '',
						'content'       => isset( $pkg['items'][0]['post_content'] ) ? (string) $pkg['items'][0]['post_content'] : '',
						'package'       => $pkg,
					);
					continue;
				}

				if ( $sync ) {
					$auto_sync_jobs[] = array(
						'connection_id' => (int) $conn['id'],
						'adapter'       => $adapter,
						'source_id'     => $id,
					);
				}
			}

			$this->store->update( (int) $conn['id'], array( 'last_ok' => current_time( 'mysql', true ) ) );
			self::remember_health( (int) $conn['id'], '' );
			$duration_ms = (int) round( microtime( true ) * 1000 ) - $started_ms;

			/**
			 * This site pulled a catalog from a remote library.
			 *
			 * @param array<string, mixed> $conn    Public connection row.
			 * @param array<string, mixed> $metrics Item count + duration.
			 */
			do_action(
				'builder_relay_catalog_pulled',
				$conn,
				array(
					'item_count'  => count( $rows ),
					'duration_ms' => max( 0, $duration_ms ),
					'status'      => 'success',
				)
			);
		}

		if ( ! $had_success && $errors ) {
			// Keep the previous Library / inserter cache when every peer failed.
			return new WP_Error( 'api_error', implode( ' ', $errors ) );
		}

		set_transient( self::CATALOG, $items, $this->ttl() );
		set_transient( self::PATTERNS, $patterns, $this->ttl() );

		if ( $only > 0 ) {
			$this->merge_auto_sync_queue( $auto_sync_jobs, $only );
		} else {
			update_option( self::AUTO_SYNC, $auto_sync_jobs, false );
		}

		$pending = $this->pending_auto_sync();
		if ( $pending > 0 ) {
			$this->schedule_auto_sync();
		}

		return array(
			'items'         => $items,
			'patterns'      => $patterns,
			'pending_sync'  => $pending,
		);
	}

	/**
	 * Process a batch of queued template upserts.
	 *
	 * @param int $limit Max jobs this run.
	 * @return array<string, mixed>
	 */
	public function process_auto_sync( $limit = 0 ) {
		$limit = (int) $limit;
		if ( $limit < 1 ) {
			$limit = (int) apply_filters( 'builder_relay_auto_sync_batch', self::BATCH_SIZE );
		}
		$limit = max( 1, min( 25, $limit ) );

		$queue = get_option( self::AUTO_SYNC, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return array(
				'processed' => 0,
				'remaining' => 0,
				'done'      => true,
			);
		}

		$batch     = array_splice( $queue, 0, $limit );
		$processed = 0;

		foreach ( $batch as $job ) {
			if ( ! is_array( $job ) ) {
				continue;
			}
			$connection_id = isset( $job['connection_id'] ) ? (int) $job['connection_id'] : 0;
			$adapter       = isset( $job['adapter'] ) ? sanitize_key( (string) $job['adapter'] ) : '';
			$source_id     = isset( $job['source_id'] ) ? (int) $job['source_id'] : 0;
			if ( $connection_id < 1 || '' === $adapter || $source_id < 1 ) {
				continue;
			}

			$raw = $this->store->get_raw( $connection_id );
			if ( ! $raw || empty( $raw['enabled'] ) ) {
				continue;
			}

			$token = $this->store->token( $raw );
			$pkg   = $this->remote->get( $raw['remote_url'], 'items/' . $adapter . '/' . $source_id, $token );
			if ( is_wp_error( $pkg ) || empty( $pkg['items'][0] ) || ! is_array( $pkg['items'][0] ) ) {
				continue;
			}

			$pkg = $this->ensure_source_uuid( $pkg, $raw );
			$this->pipeline->import( $pkg, $raw['remote_url'], $token );
			++$processed;
		}

		update_option( self::AUTO_SYNC, $queue, false );
		$remaining = count( $queue );
		if ( $remaining > 0 ) {
			$this->schedule_auto_sync();
		}

		return array(
			'processed' => $processed,
			'remaining' => $remaining,
			'done'      => $remaining < 1,
		);
	}

	/**
	 * Persist last_error_code for Cloud snapshots. Empty code clears it.
	 *
	 * @param int    $id   Connection id.
	 * @param string $code Error code.
	 * @return void
	 */
	public static function remember_health( $id, $code ) {
		$id     = (int) $id;
		$health = get_option( 'builder_relay_conn_health', array() );
		if ( ! is_array( $health ) ) {
			$health = array();
		}
		if ( '' === (string) $code ) {
			unset( $health[ $id ] );
		} else {
			$health[ $id ] = array(
				'last_error_code' => sanitize_key( (string) $code ),
			);
		}
		update_option( 'builder_relay_conn_health', $health, false );
	}

	/**
	 * Replace queued jobs for one connection; keep other connections' jobs.
	 *
	 * @param array<int, array<string, mixed>> $jobs Fresh jobs for this connection.
	 * @param int                              $id   Connection ID.
	 * @return void
	 */
	private function merge_auto_sync_queue( array $jobs, $id ) {
		$existing = get_option( self::AUTO_SYNC, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}
		$keep = array();
		foreach ( $existing as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( (int) ( isset( $row['connection_id'] ) ? $row['connection_id'] : 0 ) === (int) $id ) {
				continue;
			}
			$keep[] = $row;
		}
		update_option( self::AUTO_SYNC, array_merge( $keep, $jobs ), false );
	}

	/**
	 * Schedule the next auto-sync batch soon.
	 *
	 * @return void
	 */
	private function schedule_auto_sync() {
		if ( ! wp_next_scheduled( self::AUTO_SYNC_HOOK ) ) {
			wp_schedule_single_event( time() + 1, self::AUTO_SYNC_HOOK );
		}
		spawn_cron( time() );
	}

	/**
	 * Drop cached rows for one pair so a single-site refresh does not wipe the others.
	 *
	 * @param array<int, array<string, mixed>> $rows Cached rows.
	 * @param int                              $id   Connection ID.
	 * @return array<int, array<string, mixed>>
	 */
	private function without_connection( array $rows, $id ) {
		$keep = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( (int) ( isset( $row['connection_id'] ) ? $row['connection_id'] : 0 ) === (int) $id ) {
				continue;
			}
			$keep[] = $row;
		}
		return $keep;
	}

	/**
	 * Keep ID-map upserts stable when a package omits source.site_uuid.
	 *
	 * @param array<string, mixed> $pkg Package.
	 * @param array<string, mixed> $raw Connection row.
	 * @return array<string, mixed>
	 */
	private function ensure_source_uuid( array $pkg, array $raw ) {
		if ( empty( $pkg['source'] ) || ! is_array( $pkg['source'] ) ) {
			$pkg['source'] = array();
		}
		if ( empty( $pkg['source']['site_uuid'] ) && ! empty( $raw['remote_site_uuid'] ) ) {
			$pkg['source']['site_uuid'] = (string) $raw['remote_site_uuid'];
		}
		return $pkg;
	}
}
