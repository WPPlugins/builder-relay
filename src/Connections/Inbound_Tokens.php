<?php
/**
 * Tokens that dest sites present when pulling from this source.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Connections;

use Nexbrin\BuilderRelay\Security\Token_Hasher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inbound tokens.
 */
class Inbound_Tokens {

	const OPTION = 'builder_relay_inbound_tokens';

	/**
	 * Hasher.
	 *
	 * @var Token_Hasher
	 */
	private $hasher;

	/**
	 * Constructor.
	 *
	 * @param Token_Hasher $hasher Hasher.
	 */
	public function __construct( Token_Hasher $hasher ) {
		$this->hasher = $hasher;
	}

	/**
	 * Issue a token for a destination.
	 *
	 * @param string $dest_url  Destination home URL.
	 * @param string $dest_uuid Destination site UUID.
	 * @param string $dest_name Destination name.
	 * @return string Plain token (once).
	 */
	public function issue( $dest_url, $dest_uuid, $dest_name ) {
		$plain = wp_generate_password( 48, false, false );
		$this->store( $plain, $dest_url, $dest_uuid, $dest_name );
		return $plain;
	}

	/**
	 * Persist a Cloud-issued inbound token (hashed). Same Bearer the client uses to pull.
	 *
	 * @param string $plain     Plain token (once).
	 * @param string $dest_url  Client home URL.
	 * @param string $dest_uuid Client site UUID.
	 * @param string $dest_name Client name.
	 * @return void
	 */
	public function store( $plain, $dest_url, $dest_uuid, $dest_name ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return;
		}
		$records                                  = $this->all();
		$records[ $this->hasher->hash( $plain ) ] = array(
			'dest_url'  => esc_url_raw( $dest_url ),
			'dest_uuid' => sanitize_text_field( $dest_uuid ),
			'dest_name' => sanitize_text_field( $dest_name ),
			'enabled'   => true,
			'created'   => time(),
		);
		update_option( self::OPTION, $records, false );
	}

	/**
	 * Find a record by bearer token.
	 *
	 * @param string $plain Token.
	 * @return array<string, mixed>|null
	 */
	public function find( $plain ) {
		$hash = $this->hasher->hash( (string) $plain );
		$rows = $this->all();
		if ( ! isset( $rows[ $hash ] ) || empty( $rows[ $hash ]['enabled'] ) ) {
			return null;
		}
		return $rows[ $hash ];
	}

	/**
	 * Disable all tokens for a dest URL (pause serving that client).
	 *
	 * @param string $dest_url URL.
	 * @param bool   $enabled  Enabled.
	 * @return void
	 */
	public function set_enabled_for_url( $dest_url, $enabled ) {
		$rows = $this->all();
		foreach ( $rows as $hash => $row ) {
			if ( isset( $row['dest_url'] ) && untrailingslashit( $row['dest_url'] ) === untrailingslashit( $dest_url ) ) {
				$rows[ $hash ]['enabled'] = (bool) $enabled;
			}
		}
		update_option( self::OPTION, $rows, false );
	}

	/**
	 * All records.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? $rows : array();
	}
}
