<?php
/**
 * Activity log.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the last 100 events in one option.
 */
class RollSent_Log {

	const OPTION = 'rollsent_log';
	const MAX    = 100;

	/**
	 * Add an entry.
	 *
	 * @param string $type    One of: backup, ok, rollback, failed, restore, info.
	 * @param string $plugin  Plugin basename or name.
	 * @param string $message Human readable message.
	 */
	public static function add( $type, $plugin, $message ) {
		$log = self::all();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'type'    => sanitize_key( $type ),
				'plugin'  => sanitize_text_field( $plugin ),
				'message' => sanitize_text_field( $message ),
			)
		);
		$log = array_slice( $log, 0, self::MAX );
		update_option( self::OPTION, $log, false );
	}

	/**
	 * All entries, newest first.
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Remove all entries.
	 */
	public static function clear() {
		update_option( self::OPTION, array(), false );
	}
}
