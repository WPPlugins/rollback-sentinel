<?php
/**
 * Plugin Name:       Rollback Sentinel
 * Description:       Backs up each plugin before it updates, checks your site right after, and rolls the update back by itself if the site breaks.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Automation Nation
 * Author URI:        https://automationnation.us/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rollback-sentinel
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ROLLSENT_VERSION', '1.0.0' );
define( 'ROLLSENT_FILE', __FILE__ );
define( 'ROLLSENT_DIR', plugin_dir_path( __FILE__ ) );
define( 'ROLLSENT_URL', plugin_dir_url( __FILE__ ) );

require_once ROLLSENT_DIR . 'includes/class-rollsent-settings.php';
require_once ROLLSENT_DIR . 'includes/class-rollsent-log.php';
require_once ROLLSENT_DIR . 'includes/class-rollsent-backup.php';
require_once ROLLSENT_DIR . 'includes/class-rollsent-health.php';
require_once ROLLSENT_DIR . 'includes/class-rollsent-guard.php';

if ( is_admin() ) {
	require_once ROLLSENT_DIR . 'includes/class-rollsent-admin.php';
	RollSent_Admin::init();
}

RollSent_Health::init();
RollSent_Guard::init();

register_activation_hook( __FILE__, array( 'RollSent_Backup', 'ensure_dir' ) );
