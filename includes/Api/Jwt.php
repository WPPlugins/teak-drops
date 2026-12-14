<?php
/**
 * Minimal HS256 JWT encoder for signing requests to the Teak Drops backend.
 * (Kept in-house to avoid version clashes with other plugins bundling php-jwt.)
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Api;

defined( 'ABSPATH' ) || exit;

final class Jwt {

	public static function encode( array $payload, string $secret ): string {
		$segments = array(
			self::base64url( wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) ),
			self::base64url( wp_json_encode( $payload ) ),
		);

		$signature  = hash_hmac( 'sha256', implode( '.', $segments ), $secret, true );
		$segments[] = self::base64url( $signature );

		return implode( '.', $segments );
	}

	private static function base64url( string $data ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- JWT encoding.
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}
}
