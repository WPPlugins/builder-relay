<?php
/**
 * Cloud consent and token storage.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Cloud;

use Nexbrin\BuilderRelay\Security\Encryption;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings.
 */
class Settings {

	const CONSENT         = 'builder_relay_cloud_consent';
	const TOKEN           = 'builder_relay_cloud_token';
	const CALLBACK_SECRET = 'builder_relay_cloud_callback_secret';
	const ACCOUNT         = 'builder_relay_cloud_account';
	const PAIR_MAP        = 'builder_relay_cloud_pair_map';
	const MOCK_PAIRS      = 'builder_relay_mock_site_pairs';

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
	 * Consent recorded.
	 *
	 * @return bool
	 */
	public function has_consent() {
		return (bool) get_option( self::CONSENT, false );
	}

	/**
	 * Record consent (no Cloud call).
	 *
	 * @return void
	 */
	public function grant_consent() {
		update_option( self::CONSENT, 1, false );
	}

	/**
	 * Encrypted store token present.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return '' !== $this->token();
	}

	/**
	 * Decrypt store token.
	 *
	 * @return string
	 */
	public function token() {
		return $this->encryption->decrypt( (string) get_option( self::TOKEN, '' ) );
	}

	/**
	 * Decrypt HMAC callback secret (never expose to browsers).
	 *
	 * @return string
	 */
	public function callback_secret() {
		return $this->encryption->decrypt( (string) get_option( self::CALLBACK_SECRET, '' ) );
	}

	/**
	 * Encrypt and store callback_secret. Empty string is ignored (keep current).
	 *
	 * @param string $secret Plain secret from Cloud (once, or rotated).
	 * @return void
	 */
	public function set_callback_secret( $secret ) {
		$secret = (string) $secret;
		if ( '' === $secret ) {
			return;
		}
		update_option( self::CALLBACK_SECRET, $this->encryption->encrypt( $secret ), false );
	}

	/**
	 * Store token + account snapshot. Optionally persist callback_secret.
	 *
	 * @param string               $token           Store token.
	 * @param array<string, mixed> $account         Account fields.
	 * @param string               $callback_secret HMAC secret from Cloud (empty = leave as-is).
	 * @return void
	 */
	public function connect( $token, array $account, $callback_secret = '' ) {
		update_option( self::TOKEN, $this->encryption->encrypt( (string) $token ), false );
		update_option(
			self::ACCOUNT,
			array(
				'account_email' => isset( $account['account_email'] ) ? sanitize_email( $account['account_email'] ) : '',
				'store_name'    => isset( $account['store_name'] ) ? sanitize_text_field( $account['store_name'] ) : '',
				'plan_label'    => isset( $account['plan_label'] ) ? sanitize_text_field( $account['plan_label'] ) : '',
				'pairing_id'    => isset( $account['pairing_id'] ) ? sanitize_text_field( $account['pairing_id'] ) : '',
			),
			false
		);
		$this->set_callback_secret( $callback_secret );

		/**
		 * This WordPress site is Connected (store_token saved).
		 */
		do_action( 'builder_relay_cloud_connected' );
	}

	/**
	 * Clear token, wake secret, and consent. Local site pairs stay. Next Connect must consent again.
	 *
	 * @return void
	 */
	public function disconnect() {
		delete_option( self::CONSENT );
		delete_option( self::TOKEN );
		delete_option( self::CALLBACK_SECRET );
		delete_option( self::ACCOUNT );
		delete_option( self::PAIR_MAP );
		delete_option( Store_Sync::LAST_ERROR );
		delete_option( Traffic_Reporter::LAST_ERROR );
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			delete_option( self::MOCK_PAIRS );
		}
	}

	/**
	 * Cached account row.
	 *
	 * @return array<string, string>
	 */
	public function account() {
		$row = get_option( self::ACCOUNT, array() );
		return is_array( $row ) ? $row : array();
	}

	/**
	 * Map local connection id to Cloud pair id.
	 *
	 * @param int    $local_id Local ID.
	 * @param string $cloud_id Cloud ID.
	 * @return void
	 */
	public function map_pair( $local_id, $cloud_id ) {
		$map                    = $this->pair_map();
		$map[ (int) $local_id ] = sanitize_text_field( $cloud_id );
		update_option( self::PAIR_MAP, $map, false );
	}

	/**
	 * Cloud id for a local connection.
	 *
	 * @param int $local_id Local ID.
	 * @return string
	 */
	public function cloud_pair_id( $local_id ) {
		$map = $this->pair_map();
		return isset( $map[ (int) $local_id ] ) ? (string) $map[ (int) $local_id ] : '';
	}

	/**
	 * Forget a mapped pair.
	 *
	 * @param int $local_id Local ID.
	 * @return string Removed Cloud id.
	 */
	public function unmap_pair( $local_id ) {
		$map = $this->pair_map();
		$id  = isset( $map[ (int) $local_id ] ) ? (string) $map[ (int) $local_id ] : '';
		unset( $map[ (int) $local_id ] );
		update_option( self::PAIR_MAP, $map, false );
		return $id;
	}

	/**
	 * Local → Cloud map.
	 *
	 * @return array<int, string>
	 */
	public function pair_map() {
		$map = get_option( self::PAIR_MAP, array() );
		return is_array( $map ) ? $map : array();
	}
}
