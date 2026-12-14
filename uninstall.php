<?php
/**
 * Uninstall: tell Teak Drops the store is gone (best effort), revoke the
 * WooCommerce API keys granted to Teak Drops, and delete plugin options.
 * Imported products are left in place.
 *
 * @package Teak_Drops
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'TEAK_DROPS_VERSION' ) ) {
	define( 'TEAK_DROPS_VERSION', 'uninstall' );
}

require_once __DIR__ . '/includes/Autoloader.php';
Teak_Drops\Autoloader::register();

use Teak_Drops\Api\Client;
use Teak_Drops\Connection\Connection;
use Teak_Drops\Options;

if ( Connection::is_connected_locally() && ! Connection::is_clone() ) {
	Client::request( 'POST', 'auth/woo/disconnect', array( 'reason' => 'uninstalled' ), array( 'timeout' => 8 ) );
}

Connection::revoke_local_keys();
Options::clear();

// Background media jobs + local media settings. Imported images stay in the Media Library.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'teak_drops_media_run', array(), 'teakdrops' );
	as_unschedule_all_actions( 'teak_drops_media_sweep', array(), 'teakdrops' );
}
delete_option( 'teak_drops_media' );
delete_option( 'teak_drops_media_lock' );
