<?php
/**
 * One-time pairing codes on the source site.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Connections;

use Nexbrin\BuilderRelay\Installer;
use Nexbrin\BuilderRelay\Security\Token_Hasher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pairing codes.
 */
class Pairing {

	const OPTION = 'builder_relay_pairing_codes';
	const TTL    = 1800;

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
	 * Create a pairing code (plain returned once).
	 *
	 * @return array<string, mixed>
	 */
	public function create() {
		$code      = strtoupper( wp_generate_password( 8, false, false ) );
		$records   = $this->records();
		$records[] = array(
			'hash'       => $this->hasher->hash( $code ),
			'expires'    => time() + self::TTL,
			'created_by' => get_current_user_id(),
		);
		update_option( self::OPTION, $records, false );

		return array(
			'code'       => $code,
			'expires_in' => self::TTL,
			'site_uuid'  => Installer::ensure_site_uuid(),
			'site_name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'site_url'   => home_url( '/' ),
		);
	}

	/**
	 * Consume a code. Returns true if valid.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public function consume( $code ) {
		$code    = strtoupper( preg_replace( '/[^A-Z0-9]/', '', (string) $code ) );
		$records = $this->records();
		$now     = time();
		$keep    = array();
		$found   = false;

		foreach ( $records as $row ) {
			if ( (int) $row['expires'] < $now ) {
				continue;
			}
			if ( ! $found && $this->hasher->verify( $code, $row['hash'] ) ) {
				$found = true;
				continue;
			}
			$keep[] = $row;
		}

		update_option( self::OPTION, $keep, false );
		return $found;
	}

	/**
	 * Stored records.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function records() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? $rows : array();
	}
}
