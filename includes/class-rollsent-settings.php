<?php
/**
 * Settings storage.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and sanitizes the plugin settings.
 */
class RollSent_Settings {

	const OPTION = 'rollsent_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'auto_rollback' => 1,
			'notify_email'  => 1,
			'keep_backups'  => 3,
			'extra_url'     => '',
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize callback for register_setting.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = array(
			'auto_rollback' => empty( $input['auto_rollback'] ) ? 0 : 1,
			'notify_email'  => empty( $input['notify_email'] ) ? 0 : 1,
			'keep_backups'  => isset( $input['keep_backups'] ) ? min( 10, max( 1, absint( $input['keep_backups'] ) ) ) : 3,
			'extra_url'     => '',
		);
		if ( ! empty( $input['extra_url'] ) ) {
			$url = esc_url_raw( trim( (string) $input['extra_url'] ) );
			// Only pages of this site may be checked.
			if ( $url && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
				$out['extra_url'] = $url;
			}
		}
		return $out;
	}
}
