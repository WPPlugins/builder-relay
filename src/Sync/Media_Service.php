<?php
/**
 * Import referenced media from a paired source only.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

use Nexbrin\BuilderRelay\Connections\Remote_Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media service.
 */
class Media_Service {

	/**
	 * Remote client.
	 *
	 * @var Remote_Client
	 */
	private $remote;

	/**
	 * Constructor.
	 *
	 * @param Remote_Client $remote Remote.
	 */
	public function __construct( Remote_Client $remote ) {
		$this->remote = $remote;
	}

	/**
	 * Ensure attachments exist on this site.
	 *
	 * @param array<int, int> $source_ids Source attachment IDs.
	 * @param string          $base       Source home URL.
	 * @param string          $token      Token.
	 * @param Id_Map          $map        Map.
	 * @return void
	 */
	public function import_ids( array $source_ids, $base, $token, Id_Map $map ) {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		foreach ( $source_ids as $source_id ) {
			$source_id = (int) $source_id;
			if ( $source_id < 1 || $map->get( 'attachment', (string) $source_id ) ) {
				continue;
			}

			$payload = $this->remote->get( $base, 'media/' . $source_id, $token );
			if ( is_wp_error( $payload ) || empty( $payload['url'] ) ) {
				continue;
			}

			$media_host = wp_parse_url( (string) $payload['url'], PHP_URL_HOST );
			$base_host  = wp_parse_url( $base, PHP_URL_HOST );
			if ( ! $media_host || ! $base_host || strtolower( (string) $media_host ) !== strtolower( (string) $base_host ) ) {
				continue;
			}

			$tmp = download_url( esc_url_raw( $payload['url'] ), 20 );
			if ( is_wp_error( $tmp ) ) {
				continue;
			}

			$file_array = array(
				'name'     => isset( $payload['filename'] ) ? sanitize_file_name( $payload['filename'] ) : 'media.bin',
				'tmp_name' => $tmp,
			);
			$id         = media_handle_sideload( $file_array, 0 );
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $tmp );
				continue;
			}
			$map->set( 'attachment', (string) $source_id, (string) $id );
		}
	}
}
