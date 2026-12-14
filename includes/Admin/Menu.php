<?php
/**
 * Teak Drops admin menu + form handlers.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Connection\Connection;

defined( 'ABSPATH' ) || exit;

final class Menu {

	const CAPABILITY = 'manage_woocommerce';
	const TOP_SLUG   = 'teak-drops';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TEAK_DROPS_FILE ), array( __CLASS__, 'action_links' ) );

		TaxonomySyncPage::init();
		ProductsPage::init();
		ProductsListPage::init();
		ProductCategoriesSection::init();
		OrdersPage::init();
		ReportsPage::init();

		foreach ( array( 'connect', 'refresh', 'disconnect', 'rotate', 'forget', 'reset', 'notifications' ) as $action ) {
			add_action( 'admin_post_teak_drops_' . $action, array( ConnectionPage::class, 'handle_' . $action ) );
		}
	}

	public static function register() {
		add_menu_page(
			__( 'Teak Drops', 'teak-drops' ),
			__( 'Teak Drops', 'teak-drops' ),
			self::CAPABILITY,
			self::TOP_SLUG,
			array( DashboardPage::class, 'render' ),
			'dashicons-palmtree',
			56
		);

		add_submenu_page(
			self::TOP_SLUG,
			__( 'Teak Drops Dashboard', 'teak-drops' ),
			__( 'Dashboard', 'teak-drops' ),
			self::CAPABILITY,
			self::TOP_SLUG,
			array( DashboardPage::class, 'render' )
		);

		add_submenu_page(
			self::TOP_SLUG,
			__( 'Teak Drops Connection', 'teak-drops' ),
			__( 'Connection', 'teak-drops' ),
			self::CAPABILITY,
			Connection::ADMIN_PAGE,
			array( ConnectionPage::class, 'render' )
		);

		// Always registered. Pages that need the Teak Drops service show a
		// connect notice instead of their content until the store is connected;
		// Reports and Help work from local data and need no connection.
		TaxonomySyncPage::register( self::TOP_SLUG );
		ProductsPage::register( self::TOP_SLUG );
		ProductsListPage::register( self::TOP_SLUG );
		OrdersPage::register( self::TOP_SLUG );
		ReportsPage::register( self::TOP_SLUG );
		HelpPage::register( self::TOP_SLUG );
	}

	/** "Connection" link on the Plugins screen row (instead of a site-wide notice). */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Connection', 'teak-drops' ) . '</a>' );
		return $links;
	}

	public static function is_plugin_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && false !== strpos( (string) $screen->id, 'teak-drops' );
	}

	public static function enqueue() {
		if ( ! self::is_plugin_screen() ) {
			return;
		}
		wp_enqueue_style( 'teak-drops-admin', TEAK_DROPS_URL . 'assets/css/admin.css', array(), TEAK_DROPS_VERSION );
		wp_enqueue_script( 'teak-drops-admin', TEAK_DROPS_URL . 'assets/js/admin.js', array(), TEAK_DROPS_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * For pages whose content comes from the Teak Drops service. Prints a
	 * connect notice and returns true when the store is not connected yet.
	 */
	public static function render_connect_notice(): bool {
		if ( Connection::is_ready() ) {
			return false;
		}
		echo '<div class="notice notice-info inline"><p>' .
			esc_html__( 'Connect your Teak Drops API Key to use this feature. It loads catalog and order data from the Teak Drops service.', 'teak-drops' ) .
			' <a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Go to Connection', 'teak-drops' ) . '</a></p></div>';
		return true;
	}

	public static function page_url( string $slug = Connection::ADMIN_PAGE, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}
}
