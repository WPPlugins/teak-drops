<?php
/**
 * Admin notices: per-user flash messages, plus the site-wide clone-safe warning.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Connection\Connection;
use Teak_Drops\Options;

defined( 'ABSPATH' ) || exit;

final class Notices {

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
	}

	/** Queue a one-time notice for the current user (shown after redirect). */
	public static function flash( string $message, string $type = 'success' ) {
		$key      = 'teak_drops_flash_' . get_current_user_id();
		$messages = get_transient( $key );
		$messages = is_array( $messages ) ? $messages : array();

		$messages[] = array(
			'message' => $message,
			'type'    => $type,
		);
		set_transient( $key, $messages, 5 * MINUTE_IN_SECONDS );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		$key      = 'teak_drops_flash_' . get_current_user_id();
		$messages = get_transient( $key );
		if ( is_array( $messages ) && Menu::is_plugin_screen() ) {
			delete_transient( $key );
			foreach ( $messages as $m ) {
				printf(
					'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
					esc_attr( $m['type'] ),
					esc_html( $m['message'] )
				);
			}
		}

		self::render_state();
	}

	/**
	 * Connection-state notices. Read cached state only (no remote calls on
	 * arbitrary admin loads). One notice at a time, most severe first.
	 */
	private static function render_state() {
		// Clone-safe mode is a safety issue (duplicate orders), so it also shows on
		// the Plugins and WooCommerce screens. Everything else stays on our own screens.
		if ( Connection::is_clone() ) {
			if ( ! self::is_state_screen() ) {
				return;
			}
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Teak Drops is paused on this site.', 'teak-drops' ),
				esc_html__( 'This site\'s address changed or it is a copy of a connected store, so syncing and order forwarding are blocked.', 'teak-drops' ),
				esc_url( Menu::page_url() ),
				esc_html__( 'Resolve', 'teak-drops' )
			);
			return;
		}

		if ( ! Menu::is_plugin_screen() ) {
			return;
		}

		$conn   = Options::connection();
		$status = Connection::status();
		$notice = null;

		if ( Connection::STATUS_DISABLED === $status ) {
			$notice = array( 'error', __( 'Teak Drops has disabled this store. Syncing and order forwarding are stopped. Contact Teak Drops support.', 'teak-drops' ), Connection::ADMIN_PAGE, __( 'Details', 'teak-drops' ) );
		} elseif ( Connection::is_ready() && ( empty( $conn['has_keys'] ) || 'invalid' === ( $conn['keys_status'] ?? '' ) ) ) {
			$notice = array( 'error', __( 'Teak Drops lost access to WooCommerce. Products and tracking can\'t be updated until you reconnect.', 'teak-drops' ), Connection::ADMIN_PAGE, __( 'Reconnect', 'teak-drops' ) );
		} elseif ( ! empty( $conn['require_license'] ) && ! empty( $conn['license']['status'] ) && 'active' !== $conn['license']['status'] ) {
			$notice = array( 'error', __( 'Your Teak Drops API Key is not active, so syncing is paused.', 'teak-drops' ), Connection::ADMIN_PAGE, __( 'Details', 'teak-drops' ) );
		} elseif ( Connection::is_ready() && ! empty( $conn['needs_onboarding'] ) && ! self::is_screen( Menu::TOP_SLUG ) ) {
			$notice = array( 'info', __( 'Finish setting up Teak Drops to import the catalog.', 'teak-drops' ), Menu::TOP_SLUG, __( 'Open setup guide', 'teak-drops' ) );
		}

		if ( $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p><strong>%2$s</strong> %3$s <a href="%4$s">%5$s</a></p></div>',
				esc_attr( $notice[0] ),
				esc_html__( 'Teak Drops:', 'teak-drops' ),
				esc_html( $notice[1] ),
				esc_url( Menu::page_url( $notice[2] ) ),
				esc_html( $notice[3] )
			);
		}
	}

	/** Plugins, WooCommerce and Teak Drops screens only (used for the clone-safe warning). */
	private static function is_state_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( 'plugins' === $screen->id || Menu::is_plugin_screen() ) {
			return true;
		}
		return function_exists( 'wc_get_screen_ids' ) && in_array( $screen->id, wc_get_screen_ids(), true );
	}

	private static function is_screen( string $id ): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return $id === $screen->id || 'toplevel_page_' . $id === $screen->id;
	}
}
