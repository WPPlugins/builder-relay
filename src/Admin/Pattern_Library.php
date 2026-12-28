<?php
/**
 * Register remote Gutenberg patterns in the inserter.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Admin;

use Nexbrin\BuilderRelay\Connections\Sync_Policy;
use Nexbrin\BuilderRelay\Sync\Catalog_Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pattern library.
 */
class Pattern_Library {

	/**
	 * Policy.
	 *
	 * @var Sync_Policy
	 */
	private $policy;

	/**
	 * Cache.
	 *
	 * @var Catalog_Cache
	 */
	private $catalog;

	/**
	 * Constructor.
	 *
	 * @param Sync_Policy   $policy  Policy.
	 * @param Catalog_Cache $catalog Catalog.
	 */
	public function __construct( Sync_Policy $policy, Catalog_Cache $catalog ) {
		$this->policy  = $policy;
		$this->catalog = $catalog;
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register category and cached remote patterns.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'register_block_pattern' ) || ! function_exists( 'register_block_pattern_category' ) ) {
			return;
		}
		if ( ! $this->policy->can_receive() ) {
			return;
		}

		register_block_pattern_category(
			'builder-relay',
			array(
				'label' => __( 'Builder Relay', 'builder-relay' ),
			)
		);

		foreach ( $this->catalog->patterns() as $row ) {
			$adapter = isset( $row['adapter'] ) ? sanitize_key( $row['adapter'] ) : 'gutenberg';
			if ( 'gutenberg' !== $adapter || empty( $row['content'] ) ) {
				continue;
			}
			$name = sprintf(
				'builder-relay/c%d-%s-%d',
				isset( $row['connection_id'] ) ? (int) $row['connection_id'] : 0,
				isset( $row['adapter'] ) ? sanitize_key( $row['adapter'] ) : 'gutenberg',
				isset( $row['source_id'] ) ? (int) $row['source_id'] : 0
			);
			register_block_pattern(
				$name,
				array(
					'title'      => isset( $row['title'] ) && '' !== $row['title'] ? $row['title'] : __( 'Remote pattern', 'builder-relay' ),
					'categories' => array( 'builder-relay' ),
					'content'    => $row['content'],
					'inserter'   => true,
				)
			);
		}
	}
}
