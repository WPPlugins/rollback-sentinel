<?php
/**
 * Plugin folder backups (zip) and restores.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, lists, restores and prunes plugin backups.
 */
class RollSent_Backup {

	const DIR_OPTION = 'rollsent_dir_key';

	/**
	 * Absolute path of the backup folder (inside uploads, with a random name).
	 *
	 * @return string
	 */
	public static function dir() {
		$key = get_option( self::DIR_OPTION );
		if ( ! $key ) {
			$key = strtolower( wp_generate_password( 16, false, false ) );
			update_option( self::DIR_OPTION, $key, false );
		}
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'rollsent-backups-' . $key;
	}

	/**
	 * Create the backup folder and block web access to it.
	 *
	 * @return bool
	 */
	public static function ensure_dir() {
		$dir = self::dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Require all denied\nDeny from all\n",
			'web.config' => '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
		);
		foreach ( $files as $name => $content ) {
			$path = trailingslashit( $dir ) . $name;
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return true;
	}

	/**
	 * Folder name of a plugin, or '' for single-file plugins in the root.
	 *
	 * @param string $plugin Plugin basename (folder/file.php).
	 * @return string
	 */
	public static function plugin_folder( $plugin ) {
		$folder = dirname( $plugin );
		return ( '.' === $folder ) ? '' : $folder;
	}

	/**
	 * Zip a plugin folder before it updates.
	 *
	 * @param string $plugin Plugin basename.
	 * @return array|WP_Error Backup record.
	 */
	public static function create( $plugin ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'rollsent_no_zip', __( 'The PHP Zip extension is missing, so no backup could be made.', 'rollback-sentinel' ) );
		}
		$folder = self::plugin_folder( $plugin );
		if ( '' === $folder ) {
			return new WP_Error( 'rollsent_single_file', __( 'Single-file plugins are not backed up.', 'rollback-sentinel' ) );
		}
		$source = trailingslashit( WP_PLUGIN_DIR ) . $folder;
		if ( ! is_dir( $source ) ) {
			return new WP_Error( 'rollsent_missing', __( 'Plugin folder not found.', 'rollback-sentinel' ) );
		}
		if ( ! self::ensure_dir() ) {
			return new WP_Error( 'rollsent_dir', __( 'Could not create the backup folder.', 'rollback-sentinel' ) );
		}

		$data    = get_file_data(
			trailingslashit( WP_PLUGIN_DIR ) . $plugin,
			array(
				'Version' => 'Version',
				'Name'    => 'Plugin Name',
			)
		);
		$version = $data['Version'] ? $data['Version'] : '0';
		$file    = sanitize_file_name( $folder . '__' . $version . '__' . gmdate( 'Ymd-His' ) . '.zip' );
		$target  = trailingslashit( self::dir() ) . $file;

		$zip = new ZipArchive();
		if ( true !== $zip->open( $target, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			return new WP_Error( 'rollsent_zip_open', __( 'Could not write the backup file.', 'rollback-sentinel' ) );
		}
		$base_len = strlen( trailingslashit( WP_PLUGIN_DIR ) );
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::SELF_FIRST
		);
		$zip->addEmptyDir( $folder );
		foreach ( $iterator as $item ) {
			$path     = $item->getPathname();
			$relative = str_replace( '\\', '/', substr( $path, $base_len ) );
			if ( $item->isDir() ) {
				$zip->addEmptyDir( $relative );
			} elseif ( $item->isReadable() ) {
				$zip->addFile( $path, $relative );
			}
		}
		$zip->close();

		if ( ! file_exists( $target ) ) {
			return new WP_Error( 'rollsent_zip_failed', __( 'The backup file was not created.', 'rollback-sentinel' ) );
		}

		$record         = array(
			'plugin'  => $plugin,
			'name'    => $data['Name'] ? $data['Name'] : $folder,
			'version' => $version,
			'file'    => $file,
			'time'    => time(),
			'size'    => filesize( $target ),
		);
		$index          = self::all();
		$index[ $file ] = $record;
		update_option( 'rollsent_backups', $index, false );
		self::prune( $plugin );
		return $record;
	}

	/**
	 * All backup records keyed by file name, newest first.
	 *
	 * @return array
	 */
	public static function all() {
		$index = get_option( 'rollsent_backups', array() );
		if ( ! is_array( $index ) ) {
			return array();
		}
		uasort(
			$index,
			static function ( $a, $b ) {
				return $b['time'] - $a['time'];
			}
		);
		return $index;
	}

	/**
	 * One backup record.
	 *
	 * @param string $file Backup file name.
	 * @return array|null
	 */
	public static function get( $file ) {
		$index = self::all();
		return isset( $index[ $file ] ) ? $index[ $file ] : null;
	}

	/**
	 * Keep only the newest N backups of a plugin.
	 *
	 * @param string $plugin Plugin basename.
	 */
	public static function prune( $plugin ) {
		$keep  = (int) RollSent_Settings::get( 'keep_backups' );
		$count = 0;
		foreach ( self::all() as $file => $record ) {
			if ( $record['plugin'] !== $plugin ) {
				continue;
			}
			++$count;
			if ( $count > $keep ) {
				self::delete( $file );
			}
		}
	}

	/**
	 * Delete one backup.
	 *
	 * @param string $file Backup file name.
	 */
	public static function delete( $file ) {
		$file  = basename( $file );
		$path  = trailingslashit( self::dir() ) . $file;
		$index = get_option( 'rollsent_backups', array() );
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		if ( is_array( $index ) && isset( $index[ $file ] ) ) {
			unset( $index[ $file ] );
			update_option( 'rollsent_backups', $index, false );
		}
	}

	/**
	 * Put a backup back in place of the current plugin folder.
	 *
	 * @param string $file Backup file name.
	 * @return true|WP_Error
	 */
	public static function restore( $file ) {
		global $wp_filesystem;

		$record = self::get( basename( $file ) );
		if ( ! $record ) {
			return new WP_Error( 'rollsent_unknown', __( 'Backup not found.', 'rollback-sentinel' ) );
		}
		$zip_path = trailingslashit( self::dir() ) . $record['file'];
		if ( ! file_exists( $zip_path ) ) {
			return new WP_Error( 'rollsent_gone', __( 'The backup file is missing.', 'rollback-sentinel' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! $wp_filesystem && ! WP_Filesystem() ) {
			return new WP_Error( 'rollsent_fs', __( 'Could not access the file system.', 'rollback-sentinel' ) );
		}

		$folder  = self::plugin_folder( $record['plugin'] );
		$current = trailingslashit( WP_PLUGIN_DIR ) . $folder;

		// Unzip to a temporary folder first, so a bad zip never leaves the site without the plugin.
		$temp = trailingslashit( self::dir() ) . 'tmp-' . wp_generate_password( 8, false, false );
		$res  = unzip_file( $zip_path, $temp );
		if ( is_wp_error( $res ) ) {
			$wp_filesystem->delete( $temp, true );
			return $res;
		}
		if ( ! $wp_filesystem->is_dir( trailingslashit( $temp ) . $folder ) ) {
			$wp_filesystem->delete( $temp, true );
			return new WP_Error( 'rollsent_bad_zip', __( 'The backup does not contain the plugin folder.', 'rollback-sentinel' ) );
		}

		if ( $wp_filesystem->is_dir( $current ) ) {
			$wp_filesystem->delete( $current, true );
		}
		$moved = $wp_filesystem->move( trailingslashit( $temp ) . $folder, $current, true );
		$wp_filesystem->delete( $temp, true );
		if ( ! $moved ) {
			return new WP_Error( 'rollsent_move', __( 'Could not put the backup in place.', 'rollback-sentinel' ) );
		}

		if ( function_exists( 'wp_clean_plugins_cache' ) ) {
			wp_clean_plugins_cache();
		}
		if ( function_exists( 'opcache_reset' ) ) {
			opcache_reset();
		}
		return true;
	}

	/**
	 * Delete every backup and the folder (used on uninstall).
	 */
	public static function delete_all() {
		foreach ( array_keys( self::all() ) as $file ) {
			self::delete( $file );
		}
		$dir = self::dir();
		foreach ( array( 'index.php', '.htaccess', 'web.config' ) as $name ) {
			if ( file_exists( trailingslashit( $dir ) . $name ) ) {
				wp_delete_file( trailingslashit( $dir ) . $name );
			}
		}
		if ( is_dir( $dir ) ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}
}
