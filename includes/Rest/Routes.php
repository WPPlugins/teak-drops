<?php
/**
 * REST routes under teakdrops/v1.
 *
 *   GET  /verify     Public. Answers the backend's ownership challenge during registration.
 *   POST /hook/ping  Signed by the backend. Reachability / health check.
 *   POST /hook/media Signed by the backend. "Products changed, process media now."
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Rest;

use Teak_Drops\Api\Signature;
use Teak_Drops\Media\MediaQueue;
use Teak_Drops\Options;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

final class Routes {

	const NAMESPACE_V1 = 'teakdrops/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/verify',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'verify' ),
				// Public on purpose: returns only an HMAC over the caller's nonce, keyed by a
				// short-lived token that exists only while this site is mid-registration.
				'permission_callback' => '__return_true',
				'args'                => array(
					'nonce' => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^[a-f0-9]{32}$',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/hook/ping',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => array( Signature::class, 'verify' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/hook/media',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'media' ),
				'permission_callback' => array( Signature::class, 'verify' ),
			)
		);
	}

	public static function verify( WP_REST_Request $request ) {
		$token = get_transient( Options::VERIFY_TRANSIENT );
		if ( ! is_string( $token ) || '' === $token ) {
			return new WP_Error( 'no_pending_registration', __( 'No registration in progress.', 'teak-drops' ), array( 'status' => 404 ) );
		}

		$nonce = (string) $request->get_param( 'nonce' );

		return rest_ensure_response(
			array(
				'signature' => hash_hmac( 'sha256', 'teakdrops-verify:' . $nonce, $token ),
			)
		);
	}

	public static function media() {
		MediaQueue::schedule_now();
		return rest_ensure_response(
			array(
				'ok'      => true,
				'pending' => MediaQueue::pending_count(),
				'paused'  => (bool) MediaQueue::settings()['paused'],
			)
		);
	}

	public static function ping() {
		return rest_ensure_response(
			array(
				'ok'      => true,
				'plugin'  => TEAK_DROPS_VERSION,
				'wc'      => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'wp'      => get_bloginfo( 'version' ),
				'siteId'  => Options::site_id(),
				'time'    => time(),
			)
		);
	}
}
