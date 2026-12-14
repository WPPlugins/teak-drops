<?php
/**
 * Connection lifecycle with the Teak Drops backend.
 *
 *   register()   → backend verifies ownership via /teakdrops/v1/verify, returns site id + secret
 *   wc_auth_url()→ WooCommerce key-grant screen; WC posts keys straight to the backend
 *   refresh()    → pull current status
 *   disconnect() → pause on the backend (settings kept)
 *   rotate()     → new site secret
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Connection;

use Teak_Drops\Api\Client;
use Teak_Drops\Options;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Connection {

	const STATUS_NONE         = 'none';
	const STATUS_PENDING      = 'pending';
	const STATUS_APPROVED     = 'approved';
	const STATUS_ACTIVE       = 'active';
	const STATUS_DISCONNECTED = 'disconnected';
	const STATUS_DISABLED     = 'disabled';

	/** Description WooCommerce gives keys created through wc-auth for our app name. */
	const WC_KEY_DESCRIPTION_PREFIX = 'Teak Drops - API (';

	const ADMIN_PAGE = 'teak-drops-connection';

	public static function is_connected_locally(): bool {
		return '' !== Options::site_id() && '' !== Options::secret();
	}

	public static function status(): string {
		return self::is_connected_locally() ? (string) Options::get( 'status', self::STATUS_NONE ) : self::STATUS_NONE;
	}

	/** Active on the backend and not a cloned/migrated copy: sync pages are usable. */
	public static function is_ready(): bool {
		return self::STATUS_ACTIVE === self::status() && ! self::is_clone();
	}

	public static function current_home(): string {
		return untrailingslashit( home_url() );
	}

	private static function url_key( string $url ): string {
		return strtolower( (string) preg_replace( '#^https?://#i', '', untrailingslashit( $url ) ) );
	}

	/**
	 * True when this database was connected under a different URL (staging copy,
	 * migration, domain change). In that state we block all sync traffic until
	 * an admin decides whether this is the same store or a new one.
	 */
	public static function is_clone(): bool {
		$connected = (string) Options::get( 'connected_home_url', '' );
		return self::is_connected_locally()
			&& '' !== $connected
			&& self::url_key( $connected ) !== self::url_key( self::current_home() );
	}

	/**
	 * @param string $license_key   Optional API key (licensing).
	 * @param bool   $keep_identity Sign the request so the backend reuses this site's
	 *                              existing record (reconnect / "same store, new URL").
	 * @return array|WP_Error
	 */
	public static function register( string $license_key = '', bool $keep_identity = true ) {
		$token = wp_generate_password( 48, false, false );
		set_transient( Options::VERIFY_TRANSIENT, $token, 10 * MINUTE_IN_SECONDS );

		$body = array(
			'homeUrl'     => home_url(),
			'siteUrl'     => site_url(),
			'restUrl'     => get_rest_url(),
			'adminEmail'  => get_option( 'admin_email' ),
			'storeName'   => get_bloginfo( 'name' ),
			'currency'    => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'versions'    => array(
				'wp'     => get_bloginfo( 'version' ),
				'wc'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'plugin' => TEAK_DROPS_VERSION,
			),
			'verifyToken' => $token,
		);
		if ( '' !== $license_key ) {
			$body['licenseKey'] = $license_key;
		}

		$signed = $keep_identity && self::is_connected_locally();
		$result = Client::request( 'POST', 'auth/woo/register', $body, array( 'signed' => $signed, 'timeout' => 45 ) );

		// Stale local identity (record deleted / secret mismatch): fall back to a fresh registration.
		if ( $signed && is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'invalid_site', 'invalid_token' ), true ) ) {
			$result = Client::request( 'POST', 'auth/woo/register', $body, array( 'signed' => false, 'timeout' => 45 ) );
		}

		delete_transient( Options::VERIFY_TRANSIENT );

		if ( is_wp_error( $result ) ) {
			self::record_error( $result );
			return $result;
		}

		if ( empty( $result['siteId'] ) || empty( $result['siteSecret'] ) ) {
			$error = new WP_Error( 'bad_response', __( 'Unexpected response from Teak Drops.', 'teak-drops' ) );
			self::record_error( $error );
			return $error;
		}

		// Keys from a previous connection are dead on the backend; remove them here too.
		self::revoke_local_keys();

		Options::set_secret( (string) $result['siteSecret'] );
		Options::update_connection(
			array(
				'site_id'            => (string) $result['siteId'],
				'status'             => (string) $result['status'],
				'wc_auth'            => isset( $result['wcAuth'] ) ? $result['wcAuth'] : null,
				'has_keys'           => false,
				'connected_home_url' => self::current_home(),
				'registered_at'      => time(),
				'checked_at'         => time(),
				'auth_failed_at'     => 0,
				'last_error'         => '',
				'last_error_code'    => '',
			)
		);

		return $result;
	}

	/**
	 * Refresh status from the backend.
	 *
	 * @return array|WP_Error
	 */
	public static function refresh() {
		if ( ! self::is_connected_locally() ) {
			return new WP_Error( 'not_connected', __( 'Not connected.', 'teak-drops' ) );
		}

		$result = Client::request( 'GET', 'auth/woo/status', null, array( 'timeout' => 15 ) );

		if ( is_wp_error( $result ) ) {
			$changes = array(
				'checked_at'      => time(),
				'last_error'      => $result->get_error_message(),
				'last_error_code' => $result->get_error_code(),
			);
			if ( 'site_disabled' === $result->get_error_code() ) {
				$changes['status'] = self::STATUS_DISABLED;
			}
			Options::update_connection( $changes );
			return $result;
		}

		Options::update_connection(
			array(
				'status'           => (string) $result['status'],
				'wc_auth'          => isset( $result['wcAuth'] ) ? $result['wcAuth'] : null,
				'has_keys'         => ! empty( $result['hasKeys'] ),
				'keys_status'      => isset( $result['keysStatus'] ) ? $result['keysStatus'] : null,
				'needs_onboarding' => ! empty( $result['needsOnboarding'] ),
				'require_license'  => ! empty( $result['requireLicense'] ),
				'purchase_url'     => isset( $result['purchaseUrl'] ) ? $result['purchaseUrl'] : null,
				'license'          => isset( $result['license'] ) && is_array( $result['license'] ) ? $result['license'] : null,
				'last_push_ok_at'  => isset( $result['lastPushOkAt'] ) ? $result['lastPushOkAt'] : null,
				'last_push_error'  => isset( $result['lastPushError'] ) ? $result['lastPushError'] : null,
				'checked_at'       => time(),
				'auth_failed_at'   => 0,
				'last_error'       => '',
				'last_error_code'  => '',
			)
		);

		return $result;
	}

	/** Refresh at most once per $max_age seconds (admin page loads). */
	public static function maybe_refresh( int $max_age = 60 ) {
		if ( self::is_connected_locally() && ! self::is_clone() && time() - (int) Options::get( 'checked_at', 0 ) > $max_age ) {
			self::refresh();
		}
	}

	/**
	 * Tell the backend to pause this site. Best effort: the local state is
	 * updated even if the backend can't be reached.
	 */
	public static function disconnect( string $reason = 'manual' ) {
		$result = null;
		if ( self::is_connected_locally() && ! self::is_clone() ) {
			$result = Client::request( 'POST', 'auth/woo/disconnect', array( 'reason' => $reason ), array( 'timeout' => 8 ) );
		}

		self::revoke_local_keys();
		Options::update_connection(
			array(
				'status'   => self::STATUS_DISCONNECTED,
				'has_keys' => false,
				'wc_auth'  => null,
			)
		);

		return $result;
	}

	/** @return array|WP_Error */
	public static function rotate() {
		$result = Client::request( 'POST', 'auth/woo/rotate', array(), array( 'timeout' => 15 ) );
		if ( ! is_wp_error( $result ) && ! empty( $result['siteSecret'] ) ) {
			Options::set_secret( (string) $result['siteSecret'] );
		}
		return $result;
	}

	/** Drop the local identity entirely (used for "register as a new store"). */
	public static function forget() {
		self::revoke_local_keys();
		Options::clear();
	}

	/**
	 * Full local reset ("start over"). Best-effort tells Teak Drops to pause this
	 * site first so the backend isn't left thinking it's active, then wipes all
	 * local connection state. Backend settings for this URL are kept, so a fresh
	 * connect from the same URL picks them back up.
	 */
	public static function reset() {
		if ( self::is_connected_locally() && ! self::is_clone() && self::STATUS_DISCONNECTED !== self::status() ) {
			Client::request( 'POST', 'auth/woo/disconnect', array( 'reason' => 'reset' ), array( 'timeout' => 8 ) );
		}

		self::forget();

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- clear our replay-protection transients.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_teak_drops_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_teak_drops_' ) . '%'
			)
		);
	}

	/** URL of WooCommerce's built-in "authorize app" screen, or '' if not applicable. */
	public static function wc_auth_url(): string {
		$auth = Options::get( 'wc_auth' );
		if ( self::STATUS_APPROVED !== self::status() || ! is_array( $auth ) || empty( $auth['userId'] ) ) {
			return '';
		}

		$params = array(
			'app_name'     => isset( $auth['appName'] ) ? $auth['appName'] : 'Teak Drops',
			'scope'        => isset( $auth['scope'] ) ? $auth['scope'] : 'read_write',
			'user_id'      => $auth['userId'],
			'return_url'   => admin_url( 'admin.php?page=' . self::ADMIN_PAGE . '&td_wc_auth=1' ),
			'callback_url' => $auth['callbackUrl'],
		);

		if ( get_option( 'permalink_structure' ) ) {
			$base = home_url( '/wc-auth/v1/authorize' );
		} else {
			$base   = home_url( '/' );
			$params = array_merge(
				array(
					'wc-auth-version' => 1,
					'wc-auth-route'   => 'authorize',
				),
				$params
			);
		}

		return add_query_arg( array_map( 'rawurlencode', $params ), $base );
	}

	/** Delete WooCommerce REST keys previously granted to Teak Drops on this site. */
	public static function revoke_local_keys() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WC has no API for deleting keys by description.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE description LIKE %s',
				$wpdb->prefix . 'woocommerce_api_keys',
				$wpdb->esc_like( self::WC_KEY_DESCRIPTION_PREFIX ) . '%'
			)
		);
	}

	/** Hooked to teak_drops_auth_failed (backend returned 401/403 to a signed call). */
	public static function mark_auth_failed( $error = null ) {
		$changes = array( 'auth_failed_at' => time() );
		if ( $error instanceof WP_Error ) {
			$changes['last_error']      = $error->get_error_message();
			$changes['last_error_code'] = $error->get_error_code();
			if ( 'site_disabled' === $error->get_error_code() ) {
				$changes['status'] = self::STATUS_DISABLED;
			}
		}
		Options::update_connection( $changes );
	}

	private static function record_error( WP_Error $error ) {
		$changes = array(
			'last_error'      => $error->get_error_message(),
			'last_error_code' => $error->get_error_code(),
		);

		$data = $error->get_error_data();
		if ( is_array( $data ) && ! empty( $data['body']['purchaseUrl'] ) ) {
			$changes['purchase_url'] = esc_url_raw( (string) $data['body']['purchaseUrl'] );
		}

		Options::update_connection( $changes );
	}

	/** Where merchants buy an API Key. Backend-provided URL wins once known. */
	public static function purchase_url(): string {
		$url = (string) Options::get( 'purchase_url', '' );
		if ( '' === $url ) {
			$url = 'https://teakdrops.com/teakdrops-woocommerce-plugin-license/';
		}
		return (string) apply_filters( 'teak_drops_purchase_url', $url );
	}
}
