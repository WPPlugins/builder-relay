<?php
/**
 * Inbound REST on the source site.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\REST;

use Nexbrin\BuilderRelay\Adapters\Registry;
use Nexbrin\BuilderRelay\Connections\Inbound_Tokens;
use Nexbrin\BuilderRelay\Connections\Pairing;
use Nexbrin\BuilderRelay\Connections\Sync_Policy;
use Nexbrin\BuilderRelay\Installer;
use Nexbrin\BuilderRelay\Sync\Package;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inbound controller.
 */
class Inbound_Controller {

	/**
	 * Pairing.
	 *
	 * @var Pairing
	 */
	private $pairing;

	/**
	 * Tokens.
	 *
	 * @var Inbound_Tokens
	 */
	private $tokens;

	/**
	 * Policy.
	 *
	 * @var Sync_Policy
	 */
	private $policy;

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
	 * Constructor.
	 *
	 * @param Pairing        $pairing  Pairing.
	 * @param Inbound_Tokens $tokens   Tokens.
	 * @param Sync_Policy    $policy   Policy.
	 * @param Registry       $registry Registry.
	 * @param Package        $package  Package.
	 */
	public function __construct( Pairing $pairing, Inbound_Tokens $tokens, Sync_Policy $policy, Registry $registry, Package $package ) {
		$this->pairing  = $pairing;
		$this->tokens   = $tokens;
		$this->policy   = $policy;
		$this->registry = $registry;
		$this->package  = $package;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register() {
		register_rest_route(
			'builder-relay/v1',
			'/inbound/pair',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'pair' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/inbound/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'ping' ),
				'permission_callback' => array( $this, 'auth' ),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/inbound/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'catalog' ),
				'permission_callback' => array( $this, 'auth' ),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/inbound/items/(?P<adapter>[a-z0-9-]+)/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'item' ),
				'permission_callback' => array( $this, 'auth' ),
			)
		);

		register_rest_route(
			'builder-relay/v1',
			'/inbound/media/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'media' ),
				'permission_callback' => array( $this, 'auth' ),
			)
		);
	}

	/**
	 * Bearer auth.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public function auth( WP_REST_Request $request ) {
		$token = $this->bearer( $request );
		if ( '' === $token || ! $this->tokens->find( $token ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Invalid connection token.', 'builder-relay' ), array( 'status' => 401 ) );
		}
		if ( ! $this->policy->can_serve() ) {
			return new WP_Error( 'sync_disabled', __( 'This site is not serving its Gutenberg library right now.', 'builder-relay' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Pair.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pair( WP_REST_Request $request ) {
		$code = strtoupper( preg_replace( '/[^A-Z0-9]/', '', (string) $request->get_param( 'pairing_code' ) ) );
		if ( ! $this->pairing->consume( $code ) ) {
			return new WP_Error( 'invalid_code', __( 'That pairing code is invalid or expired.', 'builder-relay' ), array( 'status' => 400 ) );
		}

		$dest_url  = esc_url_raw( (string) $request->get_param( 'site_url' ) );
		$dest_uuid = sanitize_text_field( (string) $request->get_param( 'site_uuid' ) );
		$dest_name = sanitize_text_field( (string) $request->get_param( 'site_name' ) );
		$token     = $this->tokens->issue( $dest_url, $dest_uuid, $dest_name );

		return new WP_REST_Response(
			array(
				'connection_token' => $token,
				'site_uuid'        => Installer::ensure_site_uuid(),
				'site_name'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'site_url'         => home_url( '/' ),
			),
			200
		);
	}

	/**
	 * Ping.
	 *
	 * @return WP_REST_Response
	 */
	public function ping() {
		return new WP_REST_Response(
			array(
				'ok'        => true,
				'site_uuid' => Installer::ensure_site_uuid(),
				'site_name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			200
		);
	}

	/**
	 * Catalog.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function catalog() {
		$items = array();
		foreach ( $this->registry->available() as $adapter ) {
			foreach ( $adapter->get_items() as $item ) {
				if ( is_array( $item ) ) {
					$items[] = $item;
				}
			}
		}
		return new WP_REST_Response( array( 'items' => $items ), 200 );
	}

	/**
	 * One item.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function item( WP_REST_Request $request ) {
		$adapter_id = sanitize_key( $request['adapter'] );
		$adapter    = $this->registry->get( $adapter_id );
		if ( ! $adapter || ! $adapter->is_available() ) {
			return new WP_Error( 'builder_missing', __( 'That builder is not available on this site.', 'builder-relay' ), array( 'status' => 400 ) );
		}

		$item_id = (int) $request['id'];
		if ( ! $this->catalog_has_item( $adapter, $item_id ) ) {
			return new WP_Error( 'not_found', __( 'That library item is not in the shared catalog.', 'builder-relay' ), array( 'status' => 404 ) );
		}

		$item = $adapter->export_item( $item_id );
		if ( is_wp_error( $item ) ) {
			$item->add_data( array( 'status' => 404 ) );
			return $item;
		}

		$wrapped = $this->package->wrap(
			$adapter_id,
			array(
				'site_uuid' => Installer::ensure_site_uuid(),
				'home'      => home_url( '/' ),
				'name'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
			array( $item )
		);

		return new WP_REST_Response( $wrapped, 200 );
	}

	/**
	 * Media metadata for sideload.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function media( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( $id < 1 || 'attachment' !== get_post_type( $id ) ) {
			return new WP_Error( 'not_found', __( 'Media not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}
		if ( ! $this->catalog_has_media( $id ) ) {
			return new WP_Error( 'not_found', __( 'Media not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}

		$url = wp_get_attachment_url( $id );
		if ( ! $url ) {
			return new WP_Error( 'not_found', __( 'Media not found.', 'builder-relay' ), array( 'status' => 404 ) );
		}

		$file = get_attached_file( $id );
		return new WP_REST_Response(
			array(
				'url'      => $url,
				'filename' => $file ? wp_basename( $file ) : 'media.bin',
				'mime'     => get_post_mime_type( $id ),
			),
			200
		);
	}

	/**
	 * Whether the adapter catalog currently lists this item.
	 *
	 * @param \Nexbrin\BuilderRelay\Adapters\Adapter_Interface $adapter Adapter.
	 * @param int                                              $id      Source ID.
	 * @return bool
	 */
	private function catalog_has_item( $adapter, $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			return false;
		}
		foreach ( $adapter->get_items() as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) && (int) $row['id'] === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an attachment is referenced by a shared catalog item.
	 *
	 * @param int $media_id Attachment ID.
	 * @return bool
	 */
	private function catalog_has_media( $media_id ) {
		$media_id = (int) $media_id;
		if ( $media_id < 1 ) {
			return false;
		}
		foreach ( $this->registry->available() as $adapter ) {
			foreach ( $adapter->get_items() as $row ) {
				if ( ! is_array( $row ) || empty( $row['id'] ) ) {
					continue;
				}
				$item = $adapter->export_item( (int) $row['id'] );
				if ( is_wp_error( $item ) || ! is_array( $item ) ) {
					continue;
				}
				$ids = array();
				if ( ! empty( $item['media_ids'] ) && is_array( $item['media_ids'] ) ) {
					$ids = $item['media_ids'];
				}
				if ( ! empty( $item['thumbnail_id'] ) ) {
					$ids[] = (int) $item['thumbnail_id'];
				}
				foreach ( $ids as $ref ) {
					if ( (int) $ref === $media_id ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Bearer token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	private function bearer( WP_REST_Request $request ) {
		$header = $request->get_header( 'authorization' );
		if ( is_string( $header ) && 0 === stripos( $header, 'Bearer ' ) ) {
			return trim( substr( $header, 7 ) );
		}
		return '';
	}
}
