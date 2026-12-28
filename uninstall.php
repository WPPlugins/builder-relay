<?php
/**
 * Uninstall. Deletes this site's plugin data. No phone-home.
 *
 * @package Nexbrin\BuilderRelay
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$builder_relay_tables = array(
	$wpdb->prefix . 'builder_relay_connections',
	$wpdb->prefix . 'builder_relay_jobs',
	$wpdb->prefix . 'builder_relay_id_maps',
	$wpdb->prefix . 'builder_relay_logs',
);

foreach ( $builder_relay_tables as $builder_relay_table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall drops this plugin's custom tables only.
	$wpdb->query( "DROP TABLE IF EXISTS {$builder_relay_table}" );
}

$builder_relay_options = array(
	'builder_relay_settings',
	'builder_relay_site_uuid',
	'builder_relay_schema_version',
	'builder_relay_pairing_codes',
	'builder_relay_inbound_tokens',
	'builder_relay_cloud_consent',
	'builder_relay_cloud_token',
	'builder_relay_cloud_callback_secret',
	'builder_relay_cloud_account',
	'builder_relay_cloud_pair_map',
	'builder_relay_cloud_sync_last_error',
	'builder_relay_event_last_error',
	'builder_relay_mock_site_pairs',
	'builder_relay_event_queue',
	'builder_relay_auto_sync_queue',
	'builder_relay_wake_nonces',
	'builder_relay_conn_health',
	'builder_relay_cron_interval',
);

foreach ( $builder_relay_options as $builder_relay_option ) {
	delete_option( $builder_relay_option );
}

delete_transient( 'builder_relay_catalog' );
delete_transient( 'builder_relay_patterns' );
wp_clear_scheduled_hook( 'builder_relay_refresh_catalog' );
wp_clear_scheduled_hook( 'builder_relay_process_auto_sync' );
wp_clear_scheduled_hook( 'builder_relay_cloud_heartbeat' );
