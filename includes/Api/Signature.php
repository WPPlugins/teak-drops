<?php
/**
 * Verifies signed requests from the Teak Drops backend to this site.
 *
 * Headers: X-TD-Timestamp (unix seconds), X-TD-Signature =
 * base64( HMAC-SHA256( site_secret, "{timestamp}.{raw body}" ) ).
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Api;

use Teak_Drops\Connection\Connection;
use Teak_Drops\Options;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Signature {

	const MAX_SKEW = 300;

	/**
	 * REST permission_callback.
	 *
	 * @return true|WP_Error
	 */
	public static function verify( WP_REST_Request $request ) {
		$secret = Options::secret();
		if ( '' === $secret ) {
			return new WP_Error( 'not_connected', __( 'Not connected.', 'teak-drops' ), array( 'status' => 401 ) );
		}

		$timestamp = (int) $request->get_header( 'x-td-timestamp' );
		$signature = (string) $request->get_header( 'x-td-signature' );

		if ( ! $timestamp || '' === $signature || abs( time() - $timestamp ) > self::MAX_SKEW ) {
			return new WP_Error( 'invalid_signature', __( 'Invalid or expired signature.', 'teak-drops' ), array( 'status' => 401 ) );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- signature encoding.
		$expected = base64_encode( hash_hmac( 'sha256', $timestamp . '.' . $request->get_body(), $secret, true ) );
		if ( ! hash_equals( $expected, $signature ) ) {
			return new WP_Error( 'invalid_signature', __( 'Invalid signature.', 'teak-drops' ), array( 'status' => 401 ) );
		}

		$replay_key = 'teak_drops_sig_' . md5( $signature );
		if ( get_transient( $replay_key ) ) {
			return new WP_Error( 'replayed', __( 'Request already processed.', 'teak-drops' ), array( 'status' => 409 ) );
		}
		set_transient( $replay_key, 1, self::MAX_SKEW * 2 );

		if ( Connection::is_clone() ) {
			return new WP_Error( 'clone_safe_mode', __( 'This site is a copy of a connected store; requests are blocked.', 'teak-drops' ), array( 'status' => 409 ) );
		}

		return true;
	}
}
