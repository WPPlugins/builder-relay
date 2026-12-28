<?php
/**
 * Connection storage.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Connections;

use Nexbrin\BuilderRelay\Security\Encryption;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connection store.
 */
class Store {

	/**
	 * Encryption.
	 *
	 * @var Encryption
	 */
	private $encryption;

	/**
	 * Constructor.
	 *
	 * @param Encryption $encryption Encryption.
	 */
	public function __construct( Encryption $encryption ) {
		$this->encryption = $encryption;
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private function table() {
		global $wpdb;
		return $wpdb->prefix . 'builder_relay_connections';
	}

	/**
	 * Optional site-owner cap on local pairs. Zero means no cap (Guideline 5: this zip is fully functional).
	 *
	 * @return int
	 */
	public function max_local_pairs() {
		return (int) apply_filters( 'builder_relay_max_local_pairs', 0 );
	}

	/**
	 * Count local pairs.
	 *
	 * @return int
	 */
	public function count_local_pairs() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE source = %s',
				$this->table(),
				'local_pair'
			)
		);
	}

	/**
	 * All connections.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i ORDER BY id ASC',
				$this->table()
			),
			ARRAY_A
		);
		return is_array( $rows ) ? array_map( array( $this, 'public_row' ), $rows ) : array();
	}

	/**
	 * Get one.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$this->table(),
				(int) $id
			),
			ARRAY_A
		);
		return is_array( $row ) ? $this->public_row( $row ) : null;
	}

	/**
	 * Raw row including token.
	 *
	 * @param int $id ID.
	 * @return array<string, mixed>|null
	 */
	public function get_raw( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$this->table(),
				(int) $id
			),
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Decrypt token.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return string
	 */
	public function token( array $row ) {
		return $this->encryption->decrypt( isset( $row['token_enc'] ) ? (string) $row['token_enc'] : '' );
	}

	/**
	 * Insert.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return int|\WP_Error
	 */
	public function insert( array $data ) {
		$cloud_id = '';
		if ( 'local_pair' === ( $data['source'] ?? 'local_pair' ) ) {
			/**
			 * Gate a new local pair. Return a WP_Error to refuse, a Cloud pair id
			 * string to allow (optional Cloud bookkeeping), or null to use the local insert path.
			 *
			 * @param string|\WP_Error|null $decision Decision.
			 * @param array<string, mixed>  $data     Insert data.
			 * @param Store                 $store    Store.
			 */
			$decision = apply_filters( 'builder_relay_can_add_local_pair', null, $data, $this );
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}
			if ( is_string( $decision ) && '' !== $decision ) {
				$cloud_id = $decision;
			} else {
				$max = $this->max_local_pairs();
				if ( $max > 0 && $this->count_local_pairs() >= $max ) {
					return new \WP_Error(
						'pair_limit',
						__( 'This site has reached the connection limit set by the site owner.', 'builder-relay' )
					);
				}
			}
		}

		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		$ok = $wpdb->insert(
			$this->table(),
			array(
				'source'           => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : 'local_pair',
				'remote_url'       => esc_url_raw( $data['remote_url'] ),
				'remote_site_uuid' => sanitize_text_field( $data['remote_site_uuid'] ),
				'remote_name'      => sanitize_text_field( $data['remote_name'] ),
				'token_enc'        => $this->encryption->encrypt( (string) $data['token'] ),
				'direction'        => isset( $data['direction'] ) ? sanitize_key( $data['direction'] ) : 'receive',
				'enabled'          => isset( $data['enabled'] ) ? (int) (bool) $data['enabled'] : 1,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $ok ) {
			if ( '' !== $cloud_id ) {
				do_action( 'builder_relay_local_pair_insert_failed', $cloud_id, $data );
			}
			return new \WP_Error( 'db_error', __( 'Could not save the connection.', 'builder-relay' ) );
		}

		$id = (int) $wpdb->insert_id;
		if ( '' !== $cloud_id ) {
			do_action( 'builder_relay_local_pair_created', $id, $cloud_id, $data );
		}

		/**
		 * A connection row was saved (local code pair or Cloud-applied).
		 *
		 * @param int                  $id   Local ID.
		 * @param array<string, mixed> $data Insert data.
		 */
		do_action( 'builder_relay_connection_saved', $id, $data );

		return $id;
	}

	/**
	 * Update fields.
	 *
	 * @param int                  $id   ID.
	 * @param array<string, mixed> $data Data.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$fields = array( 'updated_at' => current_time( 'mysql', true ) );
		$format = array( '%s' );

		if ( isset( $data['enabled'] ) ) {
			$fields['enabled'] = (int) (bool) $data['enabled'];
			$format[]          = '%d';
		}
		if ( isset( $data['direction'] ) ) {
			$fields['direction'] = sanitize_key( $data['direction'] );
			$format[]            = '%s';
		}
		if ( isset( $data['last_ok'] ) ) {
			$fields['last_ok'] = $data['last_ok'];
			$format[]          = '%s';
		}
		if ( isset( $data['token'] ) ) {
			$fields['token_enc'] = $this->encryption->encrypt( (string) $data['token'] );
			$format[]            = '%s';
		}
		if ( isset( $data['remote_name'] ) ) {
			$fields['remote_name'] = sanitize_text_field( $data['remote_name'] );
			$format[]              = '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		$ok = false !== $wpdb->update( $this->table(), $fields, array( 'id' => (int) $id ), $format, array( '%d' ) );
		if ( $ok ) {
			/**
			 * A connection row was updated (pause, token rotate, revoke soft-disable, …).
			 *
			 * @param int                  $id   Local ID.
			 * @param array<string, mixed> $data Update data.
			 */
			do_action( 'builder_relay_connection_updated', (int) $id, $data );
		}
		return $ok;
	}

	/**
	 * Delete.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public function delete( $id ) {
		$row = $this->get_raw( (int) $id );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom connections table.
		$ok = (bool) $wpdb->delete( $this->table(), array( 'id' => (int) $id ), array( '%d' ) );
		if ( $ok && is_array( $row ) ) {
			do_action( 'builder_relay_local_pair_deleted', $row );
		}
		return $ok;
	}

	/**
	 * Public row (no token).
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private function public_row( array $row ) {
		return array(
			'id'               => (int) $row['id'],
			'source'           => $row['source'],
			'remote_url'       => $row['remote_url'],
			'remote_site_uuid' => $row['remote_site_uuid'],
			'remote_name'      => $row['remote_name'],
			'direction'        => $row['direction'],
			'enabled'          => (bool) $row['enabled'],
			'last_ok'          => $row['last_ok'],
			'created_at'       => $row['created_at'],
		);
	}
}
