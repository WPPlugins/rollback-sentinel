<?php
/**
 * Remove all plugin data on uninstall.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-rollsent-settings.php';
require_once __DIR__ . '/includes/class-rollsent-backup.php';

RollSent_Backup::delete_all();

delete_option( 'rollsent_settings' );
delete_option( 'rollsent_log' );
delete_option( 'rollsent_backups' );
delete_option( 'rollsent_dir_key' );
delete_transient( 'rollsent_ping_token' );
