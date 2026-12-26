<?php
/**
 * Admin screen: Tools, Rollback Sentinel.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, activity log and backups screen.
 */
class RollSent_Admin {

	const SLUG = 'rollback-sentinel';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_rollsent_restore', array( __CLASS__, 'handle_restore' ) );
		add_action( 'admin_post_rollsent_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_rollsent_clear_log', array( __CLASS__, 'handle_clear_log' ) );
		add_action( 'admin_post_rollsent_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'rollback_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ROLLSENT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the Tools menu item.
	 */
	public static function menu() {
		add_management_page(
			__( 'Rollback Sentinel', 'rollback-sentinel' ),
			__( 'Rollback Sentinel', 'rollback-sentinel' ),
			'update_plugins',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Tell the admin, once, that an update was rolled back.
	 */
	public static function rollback_notice() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$names = get_transient( 'rollsent_rolled_notice' );
		if ( empty( $names ) || ! is_array( $names ) ) {
			return;
		}
		delete_transient( 'rollsent_rolled_notice' );
		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			/* translators: %s: plugin names. */
			esc_html( sprintf( __( 'Rollback Sentinel: an update broke your site, so it was rolled back: %s.', 'rollback-sentinel' ), implode( ', ', array_map( 'sanitize_text_field', $names ) ) ) ),
			esc_url( self::page_url() ),
			esc_html__( 'See details', 'rollback-sentinel' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'rollback-sentinel' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the settings option.
	 */
	public static function register_settings() {
		register_setting(
			'rollsent',
			RollSent_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'RollSent_Settings', 'sanitize' ),
				'default'           => RollSent_Settings::defaults(),
			)
		);
	}

	/**
	 * Load the stylesheet on our screen only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'rollsent-admin', ROLLSENT_URL . 'assets/admin.css', array(), ROLLSENT_VERSION );
	}

	/**
	 * URL of the admin screen.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * Common checks for admin-post handlers.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rollback-sentinel' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Restore a backup.
	 */
	public static function handle_restore() {
		$file = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		self::guard( 'rollsent_restore_' . $file );
		$record = RollSent_Backup::get( $file );
		$result = RollSent_Backup::restore( $file );
		if ( is_wp_error( $result ) ) {
			RollSent_Log::add( 'failed', $record ? $record['name'] : $file, $result->get_error_message() );
			$notice = 'restore_failed';
		} else {
			/* translators: %s: version. */
			RollSent_Log::add( 'restore', $record['name'], sprintf( __( 'Restored version %s by hand.', 'rollback-sentinel' ), $record['version'] ) );
			delete_site_transient( 'update_plugins' );
			$notice = 'restored';
		}
		wp_safe_redirect( self::page_url( array( 'rollsent_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Delete a backup.
	 */
	public static function handle_delete() {
		$file = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		self::guard( 'rollsent_delete_' . $file );
		RollSent_Backup::delete( $file );
		wp_safe_redirect( self::page_url( array( 'rollsent_notice' => 'deleted' ) ) );
		exit;
	}

	/**
	 * Clear the log.
	 */
	public static function handle_clear_log() {
		self::guard( 'rollsent_clear_log' );
		RollSent_Log::clear();
		wp_safe_redirect( self::page_url( array( 'rollsent_notice' => 'cleared' ) ) );
		exit;
	}

	/**
	 * Run the site check now.
	 */
	public static function handle_test() {
		self::guard( 'rollsent_test' );
		$result = RollSent_Health::check();
		if ( true === $result ) {
			RollSent_Log::add( 'ok', __( 'Site', 'rollback-sentinel' ), __( 'Manual site check passed.', 'rollback-sentinel' ) );
			$notice = 'test_ok';
		} else {
			RollSent_Log::add( 'failed', __( 'Site', 'rollback-sentinel' ), $result->get_error_message() );
			$notice = 'test_failed';
		}
		wp_safe_redirect( self::page_url( array( 'rollsent_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$settings = RollSent_Settings::all();
		$notices  = array(
			'restored'       => array( 'success', __( 'Backup restored.', 'rollback-sentinel' ) ),
			'restore_failed' => array( 'error', __( 'The backup could not be restored. See the activity log.', 'rollback-sentinel' ) ),
			'deleted'        => array( 'success', __( 'Backup deleted.', 'rollback-sentinel' ) ),
			'cleared'        => array( 'success', __( 'Activity log cleared.', 'rollback-sentinel' ) ),
			'test_ok'        => array( 'success', __( 'Site check passed: your site loads normally.', 'rollback-sentinel' ) ),
			'test_failed'    => array( 'error', __( 'Site check failed. See the activity log.', 'rollback-sentinel' ) ),
		);
		$notice   = isset( $_GET['rollsent_notice'] ) ? sanitize_key( wp_unslash( $_GET['rollsent_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$labels   = array(
			'backup'   => __( 'Backup', 'rollback-sentinel' ),
			'ok'       => __( 'OK', 'rollback-sentinel' ),
			'rollback' => __( 'Rolled back', 'rollback-sentinel' ),
			'restore'  => __( 'Restored', 'rollback-sentinel' ),
			'failed'   => __( 'Problem', 'rollback-sentinel' ),
			'info'     => __( 'Info', 'rollback-sentinel' ),
		);
		?>
		<div class="wrap rollsent">
			<div class="rollsent-header">
				<div>
					<h1><?php esc_html_e( 'Rollback Sentinel', 'rollback-sentinel' ); ?></h1>
					<p><?php esc_html_e( 'Every plugin is backed up before it updates. Right after the update your site is checked, and if it broke, the old version is put back by itself.', 'rollback-sentinel' ); ?></p>
				</div>
				<span class="rollsent-by"><?php esc_html_e( 'by Automation Nation', 'rollback-sentinel' ); ?></span>
			</div>
			<hr class="wp-header-end" />

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
			<?php endif; ?>

			<div class="rollsent-grid">
				<div class="rollsent-card">
					<h2><?php esc_html_e( 'Settings', 'rollback-sentinel' ); ?></h2>
					<form method="post" action="options.php">
						<?php settings_fields( 'rollsent' ); ?>
						<p><label><input type="checkbox" name="<?php echo esc_attr( RollSent_Settings::OPTION ); ?>[auto_rollback]" value="1" <?php checked( $settings['auto_rollback'] ); ?> /> <?php esc_html_e( 'Roll back automatically when the site check fails', 'rollback-sentinel' ); ?></label></p>
						<p><label><input type="checkbox" name="<?php echo esc_attr( RollSent_Settings::OPTION ); ?>[notify_email]" value="1" <?php checked( $settings['notify_email'] ); ?> /> <?php esc_html_e( 'Email the site admin when an update fails the check', 'rollback-sentinel' ); ?></label></p>
						<p><label><?php esc_html_e( 'Backups to keep per plugin', 'rollback-sentinel' ); ?> <input type="number" min="1" max="10" class="small-text" name="<?php echo esc_attr( RollSent_Settings::OPTION ); ?>[keep_backups]" value="<?php echo esc_attr( $settings['keep_backups'] ); ?>" /></label></p>
						<p><label><?php esc_html_e( 'Also check this page of your site (optional, for example your shop or checkout page)', 'rollback-sentinel' ); ?><br />
						<input type="url" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/shop/' ) ); ?>" name="<?php echo esc_attr( RollSent_Settings::OPTION ); ?>[extra_url]" value="<?php echo esc_attr( $settings['extra_url'] ); ?>" /></label></p>
						<?php submit_button( __( 'Save settings', 'rollback-sentinel' ), 'primary rollsent-btn', 'submit', false ); ?>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rollsent-inline">
						<input type="hidden" name="action" value="rollsent_test" />
						<?php wp_nonce_field( 'rollsent_test' ); ?>
						<?php submit_button( __( 'Run the site check now', 'rollback-sentinel' ), 'secondary', 'submit', false ); ?>
					</form>
				</div>

				<div class="rollsent-card">
					<h2><?php esc_html_e( 'Backups', 'rollback-sentinel' ); ?></h2>
					<?php $backups = RollSent_Backup::all(); ?>
					<?php if ( empty( $backups ) ) : ?>
						<p><?php esc_html_e( 'No backups yet. One is made automatically the next time a plugin updates.', 'rollback-sentinel' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr><th><?php esc_html_e( 'Plugin', 'rollback-sentinel' ); ?></th><th><?php esc_html_e( 'Version', 'rollback-sentinel' ); ?></th><th><?php esc_html_e( 'Saved', 'rollback-sentinel' ); ?></th><th></th></tr></thead>
							<tbody>
							<?php foreach ( $backups as $file => $record ) : ?>
								<tr>
									<td><?php echo esc_html( $record['name'] ); ?></td>
									<td><?php echo esc_html( $record['version'] ); ?></td>
									<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $record['time'] ) ); ?><br /><small><?php echo esc_html( size_format( $record['size'] ) ); ?></small></td>
									<td class="rollsent-actions">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="rollsent_restore" />
											<input type="hidden" name="file" value="<?php echo esc_attr( $file ); ?>" />
											<?php wp_nonce_field( 'rollsent_restore_' . $file ); ?>
											<button type="submit" class="button button-small" onclick="return confirm('<?php echo esc_js( __( 'Replace the current version of this plugin with this backup?', 'rollback-sentinel' ) ); ?>');"><?php esc_html_e( 'Restore', 'rollback-sentinel' ); ?></button>
										</form>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="rollsent_delete" />
											<input type="hidden" name="file" value="<?php echo esc_attr( $file ); ?>" />
											<?php wp_nonce_field( 'rollsent_delete_' . $file ); ?>
											<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'rollback-sentinel' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>

			<div class="rollsent-card">
				<h2><?php esc_html_e( 'Activity', 'rollback-sentinel' ); ?></h2>
				<?php $log = RollSent_Log::all(); ?>
				<?php if ( empty( $log ) ) : ?>
					<p><?php esc_html_e( 'Nothing yet.', 'rollback-sentinel' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'When', 'rollback-sentinel' ); ?></th><th><?php esc_html_e( 'Status', 'rollback-sentinel' ); ?></th><th><?php esc_html_e( 'Plugin', 'rollback-sentinel' ); ?></th><th><?php esc_html_e( 'Details', 'rollback-sentinel' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $entry['time'] ) ); ?></td>
								<td><span class="rollsent-badge rollsent-<?php echo esc_attr( $entry['type'] ); ?>"><?php echo esc_html( isset( $labels[ $entry['type'] ] ) ? $labels[ $entry['type'] ] : $entry['type'] ); ?></span></td>
								<td><?php echo esc_html( $entry['plugin'] ); ?></td>
								<td><?php echo esc_html( $entry['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rollsent-inline">
						<input type="hidden" name="action" value="rollsent_clear_log" />
						<?php wp_nonce_field( 'rollsent_clear_log' ); ?>
						<?php submit_button( __( 'Clear log', 'rollback-sentinel' ), 'secondary small', 'submit', false ); ?>
					</form>
				<?php endif; ?>
			</div>

			<p class="rollsent-footer">
				<?php
				printf(
					/* translators: %s: link to Automation Nation. */
					esc_html__( 'Rollback Sentinel is made by %s.', 'rollback-sentinel' ),
					'<a href="https://automationnation.us/" target="_blank" rel="noopener noreferrer">Automation Nation</a>'
				);
				?>
			</p>
		</div>
		<?php
	}
}
