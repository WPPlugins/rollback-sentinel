<?php
/**
 * Hooks into plugin updates: backup before, check after, roll back on failure.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The update guard.
 */
class RollSent_Guard {

	/**
	 * Backups made in this request, keyed by plugin basename.
	 *
	 * @var array
	 */
	private static $pending = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'before_update' ), 9, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_update' ), 20, 2 );
	}

	/**
	 * Back up a plugin right before its new version is installed.
	 *
	 * @param bool|WP_Error $response   Installation response.
	 * @param array         $hook_extra Extra arguments passed to hooked filters.
	 * @return bool|WP_Error Unchanged response.
	 */
	public static function before_update( $response, $hook_extra ) {
		if ( is_wp_error( $response ) || empty( $hook_extra['plugin'] ) ) {
			return $response;
		}
		$plugin = (string) $hook_extra['plugin'];
		if ( 'rollback-sentinel/rollback-sentinel.php' === $plugin ) {
			return $response;
		}
		$record = RollSent_Backup::create( $plugin );
		if ( is_wp_error( $record ) ) {
			RollSent_Log::add( 'info', $plugin, $record->get_error_message() );
			return $response;
		}
		self::$pending[ $plugin ] = $record;
		/* translators: %s: plugin version. */
		RollSent_Log::add( 'backup', $record['name'], sprintf( __( 'Backed up version %s before updating.', 'rollback-sentinel' ), $record['version'] ) );
		return $response;
	}

	/**
	 * After updates finish, check the site and roll back if it broke.
	 *
	 * @param WP_Upgrader $upgrader   Upgrader instance.
	 * @param array       $hook_extra Details of the update.
	 */
	public static function after_update( $upgrader, $hook_extra ) {
		if ( empty( self::$pending ) || ! is_array( $hook_extra ) ) {
			return;
		}
		if ( ( isset( $hook_extra['type'] ) && 'plugin' !== $hook_extra['type'] ) || ( isset( $hook_extra['action'] ) && 'update' !== $hook_extra['action'] ) ) {
			return;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$updated       = self::$pending;
		self::$pending = array();

		// Only active plugins can break the site.
		$active = array();
		foreach ( $updated as $plugin => $record ) {
			if ( is_plugin_active( $plugin ) || ( is_multisite() && is_plugin_active_for_network( $plugin ) ) ) {
				$active[ $plugin ] = $record;
			}
		}
		if ( empty( $active ) ) {
			foreach ( $updated as $record ) {
				RollSent_Log::add( 'ok', $record['name'], __( 'Updated. The plugin is not active, so no site check was needed.', 'rollback-sentinel' ) );
			}
			return;
		}

		$health = RollSent_Health::check();
		if ( true === $health ) {
			foreach ( $updated as $record ) {
				RollSent_Log::add( 'ok', $record['name'], __( 'Updated and the site check passed.', 'rollback-sentinel' ) );
			}
			return;
		}

		$reason = $health->get_error_message();
		if ( ! RollSent_Settings::get( 'auto_rollback' ) ) {
			foreach ( $active as $record ) {
				/* translators: %s: what failed. */
				RollSent_Log::add( 'failed', $record['name'], sprintf( __( 'Site check failed after the update (%s). Automatic rollback is off; restore the backup from Tools, Rollback Sentinel.', 'rollback-sentinel' ), $reason ) );
			}
			self::notify( $active, $reason, array() );
			return;
		}

		// Roll back the updated active plugins one at a time, newest update first, until the site works again.
		$rolled = array();
		foreach ( array_reverse( $active, true ) as $plugin => $record ) {
			$restored = RollSent_Backup::restore( $record['file'] );
			if ( is_wp_error( $restored ) ) {
				/* translators: %s: error message. */
				RollSent_Log::add( 'failed', $record['name'], sprintf( __( 'Rollback failed: %s', 'rollback-sentinel' ), $restored->get_error_message() ) );
				continue;
			}
			$rolled[ $plugin ] = $record;
			/* translators: 1: version restored, 2: what failed. */
			RollSent_Log::add( 'rollback', $record['name'], sprintf( __( 'Rolled back to version %1$s because the site check failed (%2$s).', 'rollback-sentinel' ), $record['version'], $reason ) );
			if ( true === RollSent_Health::check() ) {
				break;
			}
		}

		if ( ! empty( $rolled ) && true !== RollSent_Health::check() ) {
			RollSent_Log::add( 'failed', __( 'Site', 'rollback-sentinel' ), __( 'The site check still fails after rolling back. The problem may not come from these updates.', 'rollback-sentinel' ) );
		}

		// Clear the update cache so WordPress offers the update again later.
		delete_site_transient( 'update_plugins' );
		if ( ! empty( $rolled ) ) {
			set_transient( 'rollsent_rolled_notice', array_values( wp_list_pluck( $rolled, 'name' ) ), DAY_IN_SECONDS );
		}
		self::notify( $active, $reason, $rolled );
	}

	/**
	 * Email the site admin.
	 *
	 * @param array  $active Plugins that were checked.
	 * @param string $reason What failed.
	 * @param array  $rolled Plugins rolled back.
	 */
	private static function notify( $active, $reason, $rolled ) {
		if ( ! RollSent_Settings::get( 'notify_email' ) ) {
			return;
		}
		$names = wp_list_pluck( $active, 'name' );
		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] A plugin update broke the site check', 'rollback-sentinel' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$lines   = array(
			/* translators: %s: list of plugins. */
			sprintf( __( 'Updated plugins: %s', 'rollback-sentinel' ), implode( ', ', $names ) ),
			/* translators: %s: what failed. */
			sprintf( __( 'Problem: %s', 'rollback-sentinel' ), $reason ),
		);
		if ( $rolled ) {
			/* translators: %s: list of plugins. */
			$lines[] = sprintf( __( 'Rolled back: %s', 'rollback-sentinel' ), implode( ', ', wp_list_pluck( $rolled, 'name' ) ) );
		} else {
			$lines[] = __( 'Nothing was rolled back.', 'rollback-sentinel' );
		}
		/* translators: %s: admin page URL. */
		$lines[] = sprintf( __( 'Details and backups: %s', 'rollback-sentinel' ), admin_url( 'tools.php?page=rollback-sentinel' ) );
		wp_mail( get_option( 'admin_email' ), $subject, implode( "\n", $lines ) );
	}
}
