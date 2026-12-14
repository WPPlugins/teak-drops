<?php
/**
 * Plugin Name:          Teak Drops for WooCommerce
 * Description:          Connect your WooCommerce store to Teak Drops to sell the Teak Drops catalog with automatic product, inventory and order fulfillment sync.
 * Version:              0.2.1
 * Requires at least:    7.0
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 11.2
 * WC tested up to:      11.2
 * Author:               oBundle
 * Author URI:           https://obundle.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          teak-drops
 * Domain Path:          /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'TEAK_DROPS_VERSION', '0.2.1' );
define( 'TEAK_DROPS_FILE', __FILE__ );
define( 'TEAK_DROPS_PATH', plugin_dir_path( __FILE__ ) );
define( 'TEAK_DROPS_URL', plugin_dir_url( __FILE__ ) );

require_once TEAK_DROPS_PATH . 'includes/Autoloader.php';
Teak_Drops\Autoloader::register();

// Declare compatibility with WooCommerce HPOS and Cart/Checkout blocks.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TEAK_DROPS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TEAK_DROPS_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'Teak_Drops\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Teak_Drops\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Teak_Drops\\Plugin', 'instance' ) );
