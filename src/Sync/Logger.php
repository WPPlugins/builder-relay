<?php
/**
 * Structured job logs. Never log tokens.
 *
 * @package Nexbrin\BuilderRelay
 */

namespace Nexbrin\BuilderRelay\Sync;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger.
 */
class Logger {

	/**
	 * Write a log row.
	 *
	 * @param string $job_uuid Job UUID.
	 * @param string $level    Level.
	 * @param string $code     Code.
	 * @param string $message  Message.
	 * @return void
	 */
	public function log( $job_uuid, $level, $code, $message ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom logs table.
		$wpdb->insert(
			$wpdb->prefix . 'builder_relay_logs',
			array(
				'job_uuid'   => sanitize_text_field( $job_uuid ),
				'level'      => sanitize_key( $level ),
				'code'       => sanitize_key( $code ),
				'message'    => $this->redact( (string) $message ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Recent logs.
	 *
	 * @param int $limit Limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function recent( $limit = 50 ) {
		global $wpdb;
		$limit = max( 1, min( 100, (int) $limit ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom logs table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, job_uuid, level, code, message, created_at FROM %i ORDER BY id DESC LIMIT %d',
				$wpdb->prefix . 'builder_relay_logs',
				$limit
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Redact secrets.
	 *
	 * @param string $message Message.
	 * @return string
	 */
	private function redact( $message ) {
		$message = preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [redacted]', $message );
		return is_string( $message ) ? $message : '';
	}
}
