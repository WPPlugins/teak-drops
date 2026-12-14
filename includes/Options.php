<?php
/**
 * Stored plugin state.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops;

defined( 'ABSPATH' ) || exit;

final class Options {

	/** Connection state array (site id, status, connected URL, last error…). */
	const CONNECTION = 'teak_drops_connection';

	/** Per-site secret shared with the Teak Drops backend. Never sent to the browser. */
	const SECRET = 'teak_drops_site_secret';

	/** One-time token used while the backend verifies site ownership. */
	const VERIFY_TRANSIENT = 'teak_drops_verify_token';

	public static function connection(): array {
		$value = get_option( self::CONNECTION, array() );
		return is_array( $value ) ? $value : array();
	}

	public static function update_connection( array $changes ): array {
		$value = array_merge( self::connection(), $changes );
		update_option( self::CONNECTION, $value, false );
		return $value;
	}

	public static function get( string $key, $fallback = null ) {
		$connection = self::connection();
		return array_key_exists( $key, $connection ) ? $connection[ $key ] : $fallback;
	}

	public static function site_id(): string {
		return (string) self::get( 'site_id', '' );
	}

	public static function secret(): string {
		return (string) get_option( self::SECRET, '' );
	}

	public static function set_secret( string $secret ) {
		update_option( self::SECRET, $secret, false );
	}

	public static function clear() {
		delete_option( self::CONNECTION );
		delete_option( self::SECRET );
		delete_transient( self::VERIFY_TRANSIENT );
	}
}
