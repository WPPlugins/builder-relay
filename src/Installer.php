<?php
/**
 * Activation, schema, and site UUID.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installer.
 */
class Installer {

	const SCHEMA_VERSION = 1;

	/**
	 * Activate.
	 *
	 * @return void
	 */
	public static function activate() {
		self::maybe_install();
		if ( ! wp_next_scheduled( 'builder_relay_refresh_catalog' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'builder_relay_refresh_catalog' );
		}
	}

	/**
	 * Deactivate. Does not delete data.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'builder_relay_refresh_catalog' );
		wp_clear_scheduled_hook( 'builder_relay_process_auto_sync' );
		wp_clear_scheduled_hook( 'builder_relay_cloud_heartbeat' );
	}

	/**
	 * Create tables and defaults.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		$installed = (int) get_option( 'builder_relay_schema_version', 0 );
		if ( $installed >= self::SCHEMA_VERSION ) {
			self::ensure_site_uuid();
			return;
		}

		self::create_tables();
		self::ensure_site_uuid();

		if ( false === get_option( 'builder_relay_settings', false ) ) {
			add_option(
				'builder_relay_settings',
				array(
					'serve_enabled'        => true,
					'receive_enabled'      => true,
					'auto_refresh_enabled' => true,
				),
				'',
				false
			);
		}

		update_option( 'builder_relay_schema_version', self::SCHEMA_VERSION, false );
	}

	/**
	 * Ensure a per-site UUID exists.
	 *
	 * @return string
	 */
	public static function ensure_site_uuid() {
		$uuid = get_option( 'builder_relay_site_uuid', '' );
		if ( ! is_string( $uuid ) || '' === $uuid ) {
			$uuid = wp_generate_uuid4();
			add_option( 'builder_relay_site_uuid', $uuid, '', false );
		}
		return $uuid;
	}

	/**
	 * Create custom tables.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$prefix  = $wpdb->prefix;

		$connections = "CREATE TABLE {$prefix}builder_relay_connections (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(32) NOT NULL DEFAULT 'local_pair',
			remote_url varchar(255) NOT NULL DEFAULT '',
			remote_site_uuid varchar(36) NOT NULL DEFAULT '',
			remote_name varchar(191) NOT NULL DEFAULT '',
			token_enc longtext NOT NULL,
			direction varchar(16) NOT NULL DEFAULT 'receive',
			enabled tinyint(1) NOT NULL DEFAULT 1,
			last_ok datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source (source)
		) {$charset};";

		$jobs = "CREATE TABLE {$prefix}builder_relay_jobs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_uuid varchar(36) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'queued',
			adapter varchar(32) NOT NULL DEFAULT 'gutenberg',
			item_count int NOT NULL DEFAULT 0,
			success_count int NOT NULL DEFAULT 0,
			failed_count int NOT NULL DEFAULT 0,
			message text NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY job_uuid (job_uuid)
		) {$charset};";

		$maps = "CREATE TABLE {$prefix}builder_relay_id_maps (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source_site_uuid varchar(36) NOT NULL,
			entity_type varchar(32) NOT NULL,
			source_id varchar(64) NOT NULL,
			target_id varchar(64) NOT NULL,
			stable_key varchar(191) NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY stable_key (stable_key),
			KEY lookup (source_site_uuid, entity_type, source_id)
		) {$charset};";

		$logs = "CREATE TABLE {$prefix}builder_relay_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_uuid varchar(36) NOT NULL DEFAULT '',
			level varchar(16) NOT NULL DEFAULT 'info',
			code varchar(64) NOT NULL DEFAULT '',
			message text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY job_uuid (job_uuid)
		) {$charset};";

		dbDelta( $connections );
		dbDelta( $jobs );
		dbDelta( $maps );
		dbDelta( $logs );
	}
}
