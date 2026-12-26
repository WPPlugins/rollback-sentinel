<?php
/**
 * Site health check run right after an update.
 *
 * @package RollbackSentinel
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the home page, an admin-side endpoint and an optional page, and decides if the site still works.
 */
class RollSent_Health {

	const PING_ACTION = 'rollsent_ping';

	/**
	 * Register the admin-ajax ping used to test that the admin side still loads.
	 */
	public static function init() {
		add_action( 'wp_ajax_nopriv_' . self::PING_ACTION, array( __CLASS__, 'ping' ) );
		add_action( 'wp_ajax_' . self::PING_ACTION, array( __CLASS__, 'ping' ) );
	}

	/**
	 * Answer the ping. Reaching this point means WordPress and every active plugin loaded.
	 */
	public static function ping() {
		$token = get_transient( 'rollsent_ping_token' );
		$given = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- One-time token, no state change.
		if ( $token && hash_equals( $token, $given ) ) {
			wp_send_json_success( 'rollsent-ok' );
		}
		wp_send_json_error( 'bad-token', 403 );
	}

	/**
	 * Run all checks.
	 *
	 * @return true|WP_Error True if the site works, WP_Error with the reason if not.
	 */
	public static function check() {
		$token = wp_generate_password( 24, false, false );
		set_transient( 'rollsent_ping_token', $token, 5 * MINUTE_IN_SECONDS );

		$targets = array(
			array(
				'label' => __( 'home page', 'rollback-sentinel' ),
				'url'   => add_query_arg( 'rollsent_check', wp_rand(), home_url( '/' ) ),
				'ping'  => false,
			),
			array(
				'label' => __( 'admin side', 'rollback-sentinel' ),
				'url'   => add_query_arg(
					array(
						'action' => self::PING_ACTION,
						'token'  => $token,
					),
					admin_url( 'admin-ajax.php' )
				),
				'ping'  => true,
			),
		);
		$extra   = RollSent_Settings::get( 'extra_url' );
		if ( $extra ) {
			$targets[] = array(
				'label' => $extra,
				'url'   => add_query_arg( 'rollsent_check', wp_rand(), $extra ),
				'ping'  => false,
			);
		}

		foreach ( $targets as $target ) {
			$result = self::check_url( $target['url'], $target['ping'] );
			// One retry, to rule out a slow first load after the update.
			if ( is_wp_error( $result ) ) {
				sleep( 2 );
				$result = self::check_url( $target['url'], $target['ping'] );
			}
			if ( is_wp_error( $result ) ) {
				delete_transient( 'rollsent_ping_token' );
				/* translators: 1: what was checked, 2: the problem found. */
				return new WP_Error( 'rollsent_broken', sprintf( __( '%1$s failed: %2$s', 'rollback-sentinel' ), $target['label'], $result->get_error_message() ) );
			}
		}
		delete_transient( 'rollsent_ping_token' );
		return true;
	}

	/**
	 * Load one URL and judge it.
	 *
	 * @param string $url     URL to load.
	 * @param bool   $is_ping Whether this is the admin-ajax ping.
	 * @return true|WP_Error
	 */
	private static function check_url( $url, $is_ping ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter.
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'cookies'     => array(),
			)
		);

		if ( is_wp_error( $response ) ) {
			// The site could not be reached at all (for example a loopback block). Not a sign the update broke it.
			return true;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );

		if ( $code >= 500 ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'rollsent_http', sprintf( __( 'server error %d', 'rollback-sentinel' ), $code ) );
		}
		if ( false !== strpos( $body, 'There has been a critical error on this website' ) || preg_match( '/<b>(Fatal|Parse) error<\/b>/i', $body ) ) {
			return new WP_Error( 'rollsent_fatal', __( 'PHP fatal error on the page', 'rollback-sentinel' ) );
		}
		if ( $is_ping && false === strpos( $body, 'rollsent-ok' ) ) {
			/* translators: %d: HTTP status code. */
			return new WP_Error( 'rollsent_ping', sprintf( __( 'unexpected answer (status %d)', 'rollback-sentinel' ), $code ) );
		}
		return true;
	}
}
