<?php
/**
 * HTTP client for the Teak Drops backend.
 *
 * Every signed request carries a fresh 5-minute JWT signed with the site
 * secret, plus X-TD-Platform / X-TD-Site headers. The secret never leaves PHP.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Api;

use Teak_Drops\Options;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Client {

	const DEFAULT_SERVER = 'https://api.teakdrops.com';

	/**
	 * Backend base URL. Override in wp-config.php for development:
	 *   define( 'OB_TD_SERVER_URL', 'https://…/api' );
	 */
	public static function server_url(): string {
		$url = ( defined( 'OB_TD_SERVER_URL' ) && OB_TD_SERVER_URL ) ? OB_TD_SERVER_URL : self::DEFAULT_SERVER;
		return untrailingslashit( (string) apply_filters( 'teak_drops_server_url', $url ) );
	}

	/**
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under the API base, e.g. 'auth/woo/status'.
	 * @param array|null $body   JSON body.
	 * @param array      $args   signed (bool, default true), timeout (int seconds).
	 * @return array|WP_Error Decoded JSON body.
	 */
	public static function request( string $method, string $path, $body = null, array $args = array() ) {
		$signed  = isset( $args['signed'] ) ? (bool) $args['signed'] : true;
		$timeout = isset( $args['timeout'] ) ? (int) $args['timeout'] : 20;
		$method  = strtoupper( $method );

		$headers = array( 'Accept' => 'application/json' );
		if ( null !== $body ) {
			$headers['Content-Type'] = 'application/json';
		}

		if ( $signed ) {
			$site_id = Options::site_id();
			$secret  = Options::secret();
			if ( '' === $site_id || '' === $secret ) {
				return new WP_Error( 'not_connected', __( 'This site is not connected to Teak Drops.', 'teak-drops' ) );
			}

			$now                      = time();
			$headers['Authorization'] = 'Bearer ' . Jwt::encode(
				array(
					'siteId' => $site_id,
					'iat'    => $now,
					'exp'    => $now + 300,
					'jti'    => wp_generate_uuid4(),
				),
				$secret
			);
			$headers['X-TD-Platform'] = 'woocommerce';
			$headers['X-TD-Site']     = $site_id;
		}

		$url      = self::server_url() . '/' . ltrim( $path, '/' );
		$attempts = 'GET' === $method ? 2 : 1;
		$response = null;

		for ( $i = 0; $i < $attempts; $i++ ) {
			$response = wp_remote_request(
				$url,
				array(
					'method'     => $method,
					'headers'    => $headers,
					'body'       => null !== $body ? wp_json_encode( $body ) : null,
					'timeout'    => $timeout,
					'user-agent' => 'TeakDropsWP/' . TEAK_DROPS_VERSION,
				)
			);

			$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( ! in_array( $code, array( 0, 502, 503, 504 ), true ) ) {
				break;
			}
		}

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'server_unreachable',
				/* translators: %s: error message */
				sprintf( __( 'Could not reach Teak Drops: %s', 'teak-drops' ), $response->get_error_message() )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		if ( $code >= 400 ) {
			$message = isset( $data['message'] )
				? (string) $data['message']
				/* translators: %d: HTTP status code */
				: sprintf( __( 'Teak Drops returned HTTP %d.', 'teak-drops' ), $code );
			if ( ! empty( $data['detail'] ) && is_string( $data['detail'] ) ) {
				$message .= ' (' . $data['detail'] . ')';
			}

			$error = new WP_Error(
				isset( $data['code'] ) ? (string) $data['code'] : 'http_' . $code,
				$message,
				array(
					'status' => $code,
					'body'   => $data,
				)
			);

			if ( $signed && in_array( $code, array( 401, 403 ), true ) ) {
				do_action( 'teak_drops_auth_failed', $error );
			}

			return $error;
		}

		return $data;
	}
}
