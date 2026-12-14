<?php
/**
 * Plugin bootstrap.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops;

use Teak_Drops\Connection\Connection;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** @var Plugin|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		Rest\Routes::init();
		Admin\Notices::init();
		Media\MediaQueue::init();
		Products\Cogs::init();
		Orders\OrderIntegration::init();
		Storefront\Details::init();
		Storefront\Blocks::init();
		Storefront\Shortcodes::init();
		Admin\TaxonomySyncPage::register_worker();

		if ( is_admin() ) {
			Admin\Menu::init();
		}

		add_action( 'teak_drops_auth_failed', array( Connection::class, 'mark_auth_failed' ) );
	}

	public function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' .
			esc_html__( 'Teak Drops requires WooCommerce to be installed and active.', 'teak-drops' ) .
			'</p></div>';
	}

	public static function activate() {
		// Nothing to set up yet. Connection happens from Teak Drops → Connection.
	}

	public static function deactivate() {
		// Tell Teak Drops to pause syncing. Settings are kept on both sides so
		// reactivating and reconnecting picks up where the store left off.
		if ( Connection::is_connected_locally() ) {
			Connection::disconnect( 'deactivated' );
		}
		Media\MediaQueue::unschedule_all();
	}
}
