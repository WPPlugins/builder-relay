<?php
/**
 * Import a package onto this site.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

use Nexbrin\BuilderRelay\Adapters\Registry;
use Nexbrin\BuilderRelay\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pipeline.
 */
class Pipeline {

	/**
	 * Registry.
	 *
	 * @var Registry
	 */
	private $registry;

	/**
	 * Package.
	 *
	 * @var Package
	 */
	private $package;

	/**
	 * Media.
	 *
	 * @var Media_Service
	 */
	private $media;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Registry      $registry Registry.
	 * @param Package       $package  Package.
	 * @param Media_Service $media    Media.
	 * @param Logger        $logger   Logger.
	 */
	public function __construct( Registry $registry, Package $package, Media_Service $media, Logger $logger ) {
		$this->registry = $registry;
		$this->package  = $package;
		$this->media    = $media;
		$this->logger   = $logger;
	}

	/**
	 * Import package items.
	 *
	 * @param array<string, mixed> $package Package.
	 * @param string               $base    Optional source URL for media.
	 * @param string               $token   Optional token.
	 * @return array<string, mixed>
	 */
	public function import( array $package, $base = '', $token = '' ) {
		$valid = $this->package->validate( $package );
		if ( true !== $valid ) {
			return array(
				'ok'      => false,
				'code'    => $valid,
				'message' => __( 'That file is not a Builder Relay package.', 'builder-relay' ),
			);
		}

		$uuid = isset( $package['source']['site_uuid'] ) ? (string) $package['source']['site_uuid'] : '';
		if ( '' !== $uuid && hash_equals( Installer::ensure_site_uuid(), $uuid ) ) {
			return array(
				'ok'      => false,
				'code'    => 'echo_package',
				'message' => __( 'Skipped a package that originated on this site.', 'builder-relay' ),
			);
		}

		$adapter = $this->registry->get( (string) $package['adapter'] );
		if ( ! $adapter || ! $adapter->is_available() ) {
			return array(
				'ok'      => false,
				'code'    => 'builder_missing',
				'message' => __( 'This package needs a builder that is not active on this site.', 'builder-relay' ),
			);
		}

		$job = wp_generate_uuid4();
		$map = new Id_Map();
		$map->hydrate( $uuid );
		$ok  = 0;
		$bad = 0;

		foreach ( $package['items'] as $item ) {
			if ( ! is_array( $item ) ) {
				++$bad;
				continue;
			}
			if ( $base && $token && ! empty( $item['media_ids'] ) && is_array( $item['media_ids'] ) ) {
				$this->media->import_ids( $item['media_ids'], $base, $token, $map );
			}

			$result = $adapter->import_item( $item, $map );
			if ( is_wp_error( $result ) ) {
				++$bad;
				$this->logger->log( $job, 'error', $result->get_error_code(), $result->get_error_message() );
				continue;
			}
			++$ok;
			$this->persist_map( $map, $uuid );
			if ( is_numeric( $result ) ) {
				$source_id = isset( $item['source_id'] ) ? $item['source_id'] : ( isset( $item['id'] ) ? $item['id'] : '' );
				Origin::stamp( (int) $result, $uuid, $source_id, (string) $package['adapter'] );
			}
		}

		$this->logger->log(
			$job,
			$bad ? 'warning' : 'info',
			'import_done',
			sprintf(
				/* translators: 1: success count, 2: fail count */
				__( 'Imported %1$d item(s), %2$d failed.', 'builder-relay' ),
				$ok,
				$bad
			)
		);

		return array(
			'ok'      => $bad < 1,
			'job'     => $job,
			'success' => $ok,
			'failed'  => $bad,
		);
	}

	/**
	 * Persist ID map rows.
	 *
	 * @param Id_Map $map  Map.
	 * @param string $uuid Source UUID.
	 * @return void
	 */
	private function persist_map( Id_Map $map, $uuid ) {
		if ( '' === $uuid ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'builder_relay_id_maps';
		$now   = current_time( 'mysql', true );
		foreach ( $map->all() as $key => $target ) {
			$parts = explode( ':', $key, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom id-map table.
			$wpdb->replace(
				$table,
				array(
					'source_site_uuid' => $uuid,
					'entity_type'      => $parts[0],
					'source_id'        => $parts[1],
					'target_id'        => $target,
					'stable_key'       => $uuid . '/' . $key,
					'updated_at'       => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s', '%s' )
			);
		}
	}
}
