<?php
/**
 * Best-effort Cloud traffic events. Failures never block local sync.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use Nexbrin\BuilderRelay\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Traffic reporter.
 */
class Traffic_Reporter {

	const QUEUE      = 'builder_relay_event_queue';
	const QUEUE_CAP  = 50;
	const LAST_ERROR = 'builder_relay_event_last_error';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Client   $client   Client.
	 */
	public function __construct( Settings $settings, Client $client ) {
		$this->settings = $settings;
		$this->client   = $client;
	}

	/**
	 * Hook catalog + flush.
	 *
	 * @return void
	 */
	public function hook() {
		add_action( 'builder_relay_catalog_pulled', array( $this, 'on_catalog_pulled' ), 10, 2 );
		add_action( 'builder_relay_catalog_pull_failed', array( $this, 'on_catalog_failed' ), 10, 2 );
		add_action( 'builder_relay_connection_tested', array( $this, 'on_connection_tested' ), 10, 2 );
		add_action( 'builder_relay_pair_lifecycle', array( $this, 'on_pair_lifecycle' ), 10, 1 );
		add_action( 'builder_relay_cloud_heartbeat', array( $this, 'flush' ) );
		add_action( 'builder_relay_cloud_connected', array( $this, 'flush' ) );
	}

	/**
	 * Successful catalog pull.
	 *
	 * @param array<string, mixed> $conn    Connection.
	 * @param array<string, mixed> $metrics Optional metrics.
	 * @return void
	 */
	public function on_catalog_pulled( array $conn, $metrics = array() ) {
		if ( ! is_array( $metrics ) ) {
			$metrics = array();
		}
		$this->emit(
			array_merge(
				$this->from_connection( $conn, 'catalog_pull', 'success' ),
				array(
					'item_count'  => isset( $metrics['item_count'] ) ? (int) $metrics['item_count'] : 0,
					'duration_ms' => isset( $metrics['duration_ms'] ) ? (int) $metrics['duration_ms'] : 0,
				)
			)
		);
	}

	/**
	 * Failed catalog pull. Connection row is left in place.
	 *
	 * @param array<string, mixed> $conn    Connection.
	 * @param array<string, mixed> $metrics Metrics + error.
	 * @return void
	 */
	public function on_catalog_failed( array $conn, $metrics = array() ) {
		if ( ! is_array( $metrics ) ) {
			$metrics = array();
		}
		$this->emit(
			array_merge(
				$this->from_connection( $conn, 'catalog_pull', 'failed' ),
				array(
					'item_count'    => 0,
					'duration_ms'   => isset( $metrics['duration_ms'] ) ? (int) $metrics['duration_ms'] : 0,
					'error_code'    => isset( $metrics['error_code'] ) ? sanitize_key( (string) $metrics['error_code'] ) : 'unreachable',
					'error_message' => isset( $metrics['error_message'] ) ? sanitize_text_field( (string) $metrics['error_message'] ) : '',
				)
			)
		);
	}

	/**
	 * Connection test / ping.
	 *
	 * @param array<string, mixed> $conn    Connection.
	 * @param array<string, mixed> $metrics Status + optional error.
	 * @return void
	 */
	public function on_connection_tested( array $conn, $metrics = array() ) {
		if ( ! is_array( $metrics ) ) {
			$metrics = array();
		}
		$status = isset( $metrics['status'] ) ? sanitize_key( (string) $metrics['status'] ) : 'success';
		$this->emit(
			array_merge(
				$this->from_connection( $conn, 'ping', $status ),
				array(
					'duration_ms'   => isset( $metrics['duration_ms'] ) ? (int) $metrics['duration_ms'] : 0,
					'error_code'    => isset( $metrics['error_code'] ) ? sanitize_key( (string) $metrics['error_code'] ) : '',
					'error_message' => isset( $metrics['error_message'] ) ? sanitize_text_field( (string) $metrics['error_message'] ) : '',
				)
			)
		);
	}

	/**
	 * Apply / resync / revoke lifecycle (wake or poll).
	 *
	 * @param array<string, mixed> $event Event.
	 * @return void
	 */
	public function on_pair_lifecycle( array $event ) {
		$this->emit( $event );
	}

	/**
	 * Public emit used by Pro commands too.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return void
	 */
	public function emit( array $event ) {
		$payload = self::sanitize( $event );
		if ( ! $this->settings->has_consent() || ! $this->settings->is_connected() ) {
			return;
		}

		$result = $this->client->report_event( $payload );
		if ( is_wp_error( $result ) ) {
			self::remember_error( $result );
			$this->enqueue( $payload );
			return;
		}
		self::clear_error();
		// Successful POST: also drain any queued failures so meters catch up.
		$this->flush();
	}

	/**
	 * Retry queued events.
	 *
	 * @return void
	 */
	public function flush() {
		if ( ! $this->settings->has_consent() || ! $this->settings->is_connected() ) {
			return;
		}

		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}

		$keep         = array();
		$last_failure = null;
		foreach ( $queue as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$event['retry_count'] = isset( $event['retry_count'] ) ? ( (int) $event['retry_count'] ) + 1 : 1;
			$result               = $this->client->report_event( $event );
			if ( is_wp_error( $result ) ) {
				$last_failure = $result;
				$keep[]       = $event;
				continue;
			}
		}

		update_option( self::QUEUE, array_slice( $keep, 0, self::QUEUE_CAP ), false );
		if ( $last_failure instanceof \WP_Error ) {
			self::remember_error( $last_failure );
		} elseif ( ! $keep ) {
			self::clear_error();
		}
	}

	/**
	 * Last /stores/events failure (empty when OK or never sent).
	 *
	 * @return array<string, string>
	 */
	public static function last_error() {
		$row = get_option( self::LAST_ERROR, array() );
		return is_array( $row ) ? $row : array();
	}

	/**
	 * Persist Cloud event POST failure for Connect status.
	 *
	 * @param \WP_Error $error Error.
	 * @return void
	 */
	public static function remember_error( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return;
		}
		$data = $error->get_error_data();
		$status = 0;
		$path   = '/api/v1/stores/events';
		if ( is_array( $data ) ) {
			$status = isset( $data['status'] ) ? (int) $data['status'] : 0;
			if ( ! empty( $data['path'] ) ) {
				$path = (string) $data['path'];
			}
		}
		update_option(
			self::LAST_ERROR,
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
				'status'  => (string) $status,
				'path'    => $path,
				'at'      => self::now(),
			),
			false
		);
	}

	/**
	 * Clear last event error.
	 *
	 * @return void
	 */
	public static function clear_error() {
		delete_option( self::LAST_ERROR );
	}

	/**
	 * Shape Cloud persists. Never includes tokens or package bodies.
	 *
	 * @param array<string, mixed> $event Raw.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $event ) {
		$product = defined( 'BUILDER_RELAY_PRODUCT_ID' ) ? BUILDER_RELAY_PRODUCT_ID : 'builder-relay';
		$status  = isset( $event['status'] ) ? sanitize_key( (string) $event['status'] ) : 'success';
		if ( in_array( $status, array( 'fail', 'failure', 'error', 'failed' ), true ) ) {
			$status = 'failed';
		} elseif ( 'success' !== $status ) {
			$status = ! empty( $event['error_code'] ) ? 'failed' : 'success';
		}

		$error_code = isset( $event['error_code'] ) ? sanitize_key( (string) $event['error_code'] ) : '';
		if ( 'failed' === $status && '' === $error_code ) {
			$error_code = 'unreachable';
		}
		if ( in_array( $error_code, array( 'http_request_failed', 'http_failure' ), true ) ) {
			$error_code = 'unreachable';
		}

		$fields = array(
			'product_id'       => $product,
			'site_uuid'        => isset( $event['site_uuid'] ) ? sanitize_text_field( (string) $event['site_uuid'] ) : Installer::ensure_site_uuid(),
			'connection_id'    => isset( $event['connection_id'] ) ? (int) $event['connection_id'] : 0,
			'cloud_pair_id'    => isset( $event['cloud_pair_id'] ) ? sanitize_text_field( (string) $event['cloud_pair_id'] ) : '',
			'type'             => isset( $event['type'] ) ? sanitize_key( (string) $event['type'] ) : 'catalog_pull',
			'status'           => $status,
			'ok'               => 'success' === $status,
			'direction'        => isset( $event['direction'] ) ? sanitize_key( (string) $event['direction'] ) : '',
			'remote_site_uuid' => isset( $event['remote_site_uuid'] ) ? sanitize_text_field( (string) $event['remote_site_uuid'] ) : '',
			'remote_url'       => isset( $event['remote_url'] ) ? esc_url_raw( (string) $event['remote_url'] ) : '',
			'item_count'       => isset( $event['item_count'] ) ? (int) $event['item_count'] : 0,
			'duration_ms'      => isset( $event['duration_ms'] ) ? (int) $event['duration_ms'] : 0,
			'error_code'       => $error_code,
			'error_message'    => isset( $event['error_message'] ) ? sanitize_text_field( (string) $event['error_message'] ) : '',
			'retry_count'      => isset( $event['retry_count'] ) ? (int) $event['retry_count'] : 0,
			'occurred_at'      => isset( $event['occurred_at'] ) ? sanitize_text_field( (string) $event['occurred_at'] ) : self::now(),
		);

		unset( $fields['token'], $fields['pull_token'], $fields['store_token'], $fields['callback_secret'], $fields['pairing_code'], $fields['post_content'] );

		return $fields;
	}

	/**
	 * Connection defaults.
	 *
	 * @param array<string, mixed> $conn   Connection.
	 * @param string               $type   Event type.
	 * @param string               $status success|failed.
	 * @return array<string, mixed>
	 */
	private function from_connection( array $conn, $type, $status ) {
		$id = isset( $conn['id'] ) ? (int) $conn['id'] : 0;
		return array(
			'type'             => $type,
			'status'           => $status,
			'connection_id'    => $id,
			'cloud_pair_id'    => $this->settings->cloud_pair_id( $id ),
			'direction'        => isset( $conn['direction'] ) ? (string) $conn['direction'] : 'receive',
			'remote_site_uuid' => isset( $conn['remote_site_uuid'] ) ? (string) $conn['remote_site_uuid'] : '',
			'remote_url'       => isset( $conn['remote_url'] ) ? (string) $conn['remote_url'] : '',
		);
	}

	/**
	 * Cap the retry queue.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return void
	 */
	private function enqueue( array $event ) {
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue[] = $event;
		update_option( self::QUEUE, array_slice( $queue, -1 * self::QUEUE_CAP ), false );
	}

	/**
	 * UTC mysql-ish stamp.
	 *
	 * @return string
	 */
	private static function now() {
		if ( function_exists( 'current_time' ) ) {
			return current_time( 'mysql', true );
		}
		return gmdate( 'Y-m-d H:i:s' );
	}
}
