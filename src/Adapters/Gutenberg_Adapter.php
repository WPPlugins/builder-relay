<?php
/**
 * Gutenberg patterns and synced/reusable blocks (not pages).
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Adapters;

use Nexbrin\BuilderRelay\Installer;
use Nexbrin\BuilderRelay\Sync\Id_Map;
use Nexbrin\BuilderRelay\Sync\Origin;
use Nexbrin\BuilderRelay\Sync\Package;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gutenberg adapter.
 */
class Gutenberg_Adapter implements Adapter_Interface {

	/**
	 * Block walker.
	 *
	 * @var Gutenberg_Blocks
	 */
	private $blocks;

	/**
	 * Package helper.
	 *
	 * @var Package
	 */
	private $package;

	/**
	 * Constructor.
	 *
	 * @param Gutenberg_Blocks $blocks  Blocks.
	 * @param Package          $package Package.
	 */
	public function __construct( Gutenberg_Blocks $blocks, Package $package ) {
		$this->blocks  = $blocks;
		$this->package = $package;
	}

	/**
	 * {@inheritdoc}
	 */
	public function id() {
		return 'gutenberg';
	}

	/**
	 * {@inheritdoc}
	 */
	public function label() {
		return __( 'Gutenberg patterns and blocks', 'builder-relay' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_available() {
		return function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_items() {
		$query = new \WP_Query(
			array(
				'post_type'              => 'wp_block',
				'post_status'            => 'publish',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Hard cap for one remote library.
				'posts_per_page'         => 200,
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! Origin::should_serve( (int) $post->ID ) ) {
				continue;
			}
			$items[] = array(
				'id'      => (int) $post->ID,
				'title'   => get_the_title( $post ),
				'slug'    => $post->post_name,
				'adapter' => $this->id(),
				'type'    => 'wp_block',
			);
		}

		return $items;
	}

	/**
	 * Export one synced block.
	 *
	 * @param int $id Source post ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function export_item( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'wp_block' !== $post->post_type || 'publish' !== $post->post_status || ! Origin::should_serve( (int) $post->ID ) ) {
			return new \WP_Error(
				'not_found',
				__( 'That Gutenberg block or pattern was not found.', 'builder-relay' )
			);
		}

		$parsed = parse_blocks( $post->post_content );
		$media  = $this->blocks->collect_attachment_ids( $parsed );
		$thumb  = (int) get_post_thumbnail_id( $post );
		if ( $thumb > 0 ) {
			$media[] = $thumb;
		}
		$media = array_values( array_unique( array_map( 'intval', $media ) ) );
		$uuid  = Installer::ensure_site_uuid();

		return array(
			'stable_key'   => $this->package->stable_key( $uuid, $this->id(), (string) $post->ID ),
			'source_id'    => (int) $post->ID,
			'title'        => get_the_title( $post ),
			'slug'         => $post->post_name,
			'post_type'    => 'wp_block',
			'post_content' => $post->post_content,
			'media_ids'    => $media,
			'adapter'      => $this->id(),
		);
	}

	/**
	 * Import one synced block.
	 *
	 * @param array<string, mixed> $item Package item.
	 * @param Id_Map               $map  ID map.
	 * @return int|\WP_Error Target post ID.
	 */
	public function import_item( array $item, Id_Map $map ) {
		if ( empty( $item['post_content'] ) ) {
			return new \WP_Error( 'invalid_package', __( 'The item has no block content.', 'builder-relay' ) );
		}

		$content = (string) $item['post_content'];
		if ( function_exists( 'parse_blocks' ) && function_exists( 'serialize_blocks' ) ) {
			$parsed  = parse_blocks( $content );
			$parsed  = $this->blocks->remap_attachment_ids( $parsed, $map );
			$content = serialize_blocks( $parsed );
		}

		$existing = $map->get( 'post', (string) $item['source_id'] );
		if ( $existing && ! get_post( (int) $existing ) ) {
			$existing = null;
		}
		$postarr = array(
			'post_title'   => isset( $item['title'] ) ? sanitize_text_field( $item['title'] ) : __( 'Untitled', 'builder-relay' ),
			'post_name'    => isset( $item['slug'] ) ? sanitize_title( $item['slug'] ) : '',
			'post_content' => $content,
			'post_status'  => 'publish',
			'post_type'    => 'wp_block',
		);

		if ( $existing ) {
			$postarr['ID'] = (int) $existing;
			$id            = wp_update_post( $postarr, true );
		} else {
			$id = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$map->set( 'post', (string) $item['source_id'], (string) $id );
		return (int) $id;
	}
}
