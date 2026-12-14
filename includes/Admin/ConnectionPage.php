<?php
/**
 * Teak Drops → Connection screen.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;
use Teak_Drops\Connection\Connection;
use Teak_Drops\Options;

defined( 'ABSPATH' ) || exit;

final class ConnectionPage {

	/* ---------------------------------------------------------------------
	 * Render
	 * ------------------------------------------------------------------- */

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		// Returning from WooCommerce's key-grant screen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect flag from WooCommerce.
		if ( isset( $_GET['td_wc_auth'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$success = isset( $_GET['success'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['success'] ) );
			Connection::refresh();
			if ( $success && Connection::STATUS_ACTIVE === Connection::status() ) {
				self::inline_notice( __( 'Connected! WooCommerce access was granted to Teak Drops.', 'teak-drops' ), 'success' );
			} elseif ( ! $success ) {
				self::inline_notice( __( 'WooCommerce access was not granted. Click "Authorize WooCommerce access" to try again.', 'teak-drops' ), 'warning' );
			} else {
				self::inline_notice( __( 'Access was granted but Teak Drops has not confirmed the keys yet. Refresh in a moment.', 'teak-drops' ), 'warning' );
			}
		} else {
			Connection::maybe_refresh();
		}

		$status = Connection::status();
		$conn   = Options::connection();

		echo '<div class="wrap ob-td">';
		echo '<h1>' . esc_html__( 'Teak Drops Connection', 'teak-drops' ) . '</h1>';

		if ( Connection::is_clone() ) {
			self::render_clone( $conn );
		} else {
			switch ( $status ) {
				case Connection::STATUS_PENDING:
					self::render_pending();
					break;
				case Connection::STATUS_APPROVED:
					self::render_approved();
					break;
				case Connection::STATUS_ACTIVE:
					self::render_active( $conn );
					break;
				case Connection::STATUS_DISCONNECTED:
					self::render_disconnected();
					break;
				case Connection::STATUS_DISABLED:
					self::render_disabled();
					break;
				default:
					self::render_not_connected();
			}
		}

		if ( ! empty( $conn['last_error'] ) && Connection::STATUS_ACTIVE !== $status ) {
			echo '<div class="ob-td-error"><strong>' . esc_html__( 'Last error:', 'teak-drops' ) . '</strong> ' . esc_html( $conn['last_error'] );
			if ( ! empty( $conn['last_error_code'] ) ) {
				echo ' <code>' . esc_html( $conn['last_error_code'] ) . '</code>';
			}
			echo '</div>';

			if ( ! Connection::is_clone() ) {
				self::render_reset();
			}
		}

		self::render_disclosure();
		self::render_debug( $conn );
		echo '</div>';
	}

	private static function render_not_connected() {
		self::card_open( __( 'Connect your store', 'teak-drops' ) );
		echo '<p>' . esc_html__( 'Connect this WooCommerce store to Teak Drops to import the Teak Drops catalog, keep pricing and inventory in sync, and have Teak Drops fulfill your orders.', 'teak-drops' ) . '</p>';
		self::form_open( 'connect' );
		echo '<p><label for="ob-td-license"><strong>' . esc_html__( 'API Key', 'teak-drops' ) . '</strong></label><br />';
		echo '<input type="text" class="regular-text code" id="ob-td-license" name="license_key" autocomplete="off" placeholder="TDWC-XXXX-XXXX-XXXX-XXXX" /></p>';
		echo '<p class="description">' . esc_html__( 'Paste the API Key from your Teak Drops purchase email.', 'teak-drops' ) . ' ';
		echo '<a href="' . esc_url( Connection::purchase_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Don\'t have an API Key? Get one from Teak Drops.', 'teak-drops' ) . '</a></p>';
		submit_button( __( 'Connect to Teak Drops', 'teak-drops' ), 'primary', 'submit', false );
		echo '</form>';
		self::card_close();
	}

	private static function render_pending() {
		self::card_open( __( 'Awaiting approval', 'teak-drops' ) );
		echo '<p>' . esc_html__( 'Your store is registered with Teak Drops and is waiting for approval. You will be able to finish connecting once it is approved.', 'teak-drops' ) . '</p>';
		self::status_line();
		self::action_button( 'refresh', __( 'Check again', 'teak-drops' ) );
		self::card_close();
	}

	private static function render_approved() {
		$url = Connection::wc_auth_url();

		self::card_open( __( 'Authorize WooCommerce access', 'teak-drops' ) );
		echo '<p>' . esc_html__( 'Last step: allow Teak Drops to create and update products and to read orders in this store. WooCommerce will ask you to approve read/write API access.', 'teak-drops' ) . '</p>';
		self::status_line();
		if ( $url ) {
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Authorize WooCommerce access', 'teak-drops' ) . '</a></p>';
		} else {
			self::action_button( 'refresh', __( 'Refresh status', 'teak-drops' ) );
		}
		self::card_close();
	}

	private static function render_active( array $conn ) {
		$whoami = Client::request( 'GET', 'app/woo/whoami', null, array( 'timeout' => 10 ) );

		self::card_open( __( 'Connected', 'teak-drops' ) );
		self::status_line();

		echo '<table class="widefat striped ob-td-table"><tbody>';
		self::row( __( 'Site ID', 'teak-drops' ), '<code>' . esc_html( Options::site_id() ) . '</code>' );
		self::row( __( 'Connected URL', 'teak-drops' ), esc_html( (string) Options::get( 'connected_home_url', '' ) ) );
		self::row(
			__( 'API session', 'teak-drops' ),
			is_wp_error( $whoami )
				? '<span class="ob-td-bad">' . esc_html( $whoami->get_error_message() ) . '</span>'
				: '<span class="ob-td-ok">' . esc_html__( 'OK', 'teak-drops' ) . '</span>'
		);
		self::row( __( 'WooCommerce keys', 'teak-drops' ), ! empty( $conn['has_keys'] ) ? esc_html__( 'Granted', 'teak-drops' ) : esc_html__( 'Missing', 'teak-drops' ) );
		if ( ! empty( $conn['license'] ) && is_array( $conn['license'] ) ) {
			$license = $conn['license'];
			$active  = isset( $license['status'] ) && 'active' === $license['status'];
			self::row(
				__( 'API Key', 'teak-drops' ),
				'<code>TDWC-…-' . esc_html( isset( $license['last4'] ) ? $license['last4'] : '' ) . '</code> ' .
				( $active
					? '<span class="ob-td-ok">' . esc_html__( 'Active', 'teak-drops' ) . '</span>'
					: '<span class="ob-td-bad">' . esc_html( ucfirst( (string) $license['status'] ) ) . '</span>' )
			);
		}
		self::row( __( 'Last checked', 'teak-drops' ), self::ago( (int) Options::get( 'checked_at', 0 ) ) );
		echo '</tbody></table>';

		echo '<p class="ob-td-actions">';
		self::action_button( 'refresh', __( 'Refresh status', 'teak-drops' ), 'secondary', false );
		self::action_button( 'rotate', __( 'Rotate secret', 'teak-drops' ), 'secondary', false );
		self::action_button(
			'disconnect',
			__( 'Disconnect', 'teak-drops' ),
			'delete',
			false,
			__( 'Disconnect this store from Teak Drops? Syncing and order forwarding will stop until you reconnect.', 'teak-drops' )
		);
		echo '</p>';
		self::card_close();

		self::render_notifications();
	}

	/**
	 * Where Teak Drops emails "order received" confirmations for this store.
	 * Empty means the email on the API Key purchase.
	 */
	private static function render_notifications() {
		$settings = Client::request( 'GET', 'app/woo/settings/notifications', null, array( 'timeout' => 10 ) );

		self::card_open( __( 'Order notifications', 'teak-drops' ) );
		if ( is_wp_error( $settings ) ) {
			self::inline_notice( $settings->get_error_message(), 'error' );
			self::card_close();
			return;
		}

		$current = isset( $settings['orderEmail'] ) ? (string) $settings['orderEmail'] : '';
		$default = isset( $settings['defaultOrderEmail'] ) ? (string) $settings['defaultOrderEmail'] : '';

		echo '<p>' . esc_html__( 'When Teak Drops receives an order from this store, a confirmation is sent to this address.', 'teak-drops' ) . '</p>';
		self::form_open( 'notifications' );
		echo '<table class="form-table" role="presentation"><tbody><tr>';
		echo '<th scope="row"><label for="ob-td-order-email">' . esc_html__( 'Notification email', 'teak-drops' ) . '</label></th>';
		echo '<td><input type="email" class="regular-text" id="ob-td-order-email" name="order_email" value="' . esc_attr( $current ) . '" placeholder="' . esc_attr( $default ) . '" />';
		echo '<p class="description">' . ( $default
			/* translators: %s: email address */
			? esc_html( sprintf( __( 'Leave blank to use %s (the email on your API Key purchase).', 'teak-drops' ), $default ) )
			: esc_html__( 'Leave blank to use the email on your API Key purchase.', 'teak-drops' ) ) . '</p></td>';
		echo '</tr></tbody></table>';
		submit_button( __( 'Save notification email', 'teak-drops' ), 'secondary' );
		echo '</form>';
		self::card_close();
	}

	private static function render_disconnected() {
		self::card_open( __( 'Disconnected', 'teak-drops' ) );
		echo '<p>' . esc_html__( 'This store is disconnected from Teak Drops. Your Teak Drops settings were kept, so reconnecting picks up where you left off.', 'teak-drops' ) . '</p>';
		self::action_button( 'connect', __( 'Reconnect', 'teak-drops' ), 'primary' );
		self::card_close();
	}

	private static function render_disabled() {
		self::card_open( __( 'Connection disabled', 'teak-drops' ) );
		echo '<p>' . esc_html__( 'Teak Drops has disabled the connection for this store. Please contact Teak Drops support.', 'teak-drops' ) . '</p>';
		self::action_button( 'refresh', __( 'Check again', 'teak-drops' ) );
		self::card_close();
	}

	private static function render_clone( array $conn ) {
		self::card_open( __( 'This site\'s address changed', 'teak-drops' ) );
		echo '<p>' . sprintf(
			/* translators: 1: original URL, 2: current URL */
			esc_html__( 'This store was connected to Teak Drops as %1$s but is now running at %2$s. Syncing and order forwarding are paused to avoid duplicate orders from staging or copied sites.', 'teak-drops' ),
			'<code>' . esc_html( (string) ( isset( $conn['connected_home_url'] ) ? $conn['connected_home_url'] : '' ) ) . '</code>',
			'<code>' . esc_html( Connection::current_home() ) . '</code>'
		) . '</p>';

		echo '<h3>' . esc_html__( 'Same store, new address', 'teak-drops' ) . '</h3>';
		echo '<p>' . esc_html__( 'The live store moved to this URL. The existing Teak Drops connection, settings and API key move with it.', 'teak-drops' ) . '</p>';
		self::action_button( 'connect', __( 'Move connection to this URL', 'teak-drops' ), 'primary', true, __( 'Only do this on the LIVE store. Continue?', 'teak-drops' ) );

		echo '<h3>' . esc_html__( 'This is a staging copy or a different store', 'teak-drops' ) . '</h3>';
		echo '<p>' . esc_html__( 'Remove the copied connection from this site. You can then connect it as a separate store, or leave it disconnected.', 'teak-drops' ) . '</p>';
		self::action_button( 'forget', __( 'Remove copied connection', 'teak-drops' ), 'secondary', true, __( 'Remove the Teak Drops connection from this copy? The live store is not affected.', 'teak-drops' ) );
		self::card_close();
	}

	private static function render_disclosure() {
		echo '<details class="ob-td-disclosure"><summary>' . esc_html__( 'What this plugin shares with Teak Drops', 'teak-drops' ) . '</summary>';
		echo '<p>' . esc_html__( 'Nothing is sent until you click Connect. When connected, this plugin sends your store URL, store name, admin email, currency and WordPress/WooCommerce/plugin versions to the Teak Drops service. WooCommerce API keys you approve let Teak Drops create and update Teak Drops products and read orders that contain Teak Drops products so they can be fulfilled, including the customer shipping details on those orders.', 'teak-drops' ) . '</p>';
		echo '</details>';
	}

	private static function render_debug( array $conn ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		unset( $conn['wc_auth'] );
		echo '<details class="ob-td-disclosure"><summary>Debug</summary><pre>';
		echo esc_html( 'server: ' . Client::server_url() . "\n" . wp_json_encode( $conn, JSON_PRETTY_PRINT ) );
		echo '</pre></details>';
	}

	/* ---------------------------------------------------------------------
	 * Form handlers (admin-post.php)
	 * ------------------------------------------------------------------- */

	public static function handle_connect() {
		self::guard( 'connect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$license = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( $_POST['license_key'] ) ) : '';

		$result = Connection::register( $license );
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		} elseif ( Connection::STATUS_PENDING === $result['status'] ) {
			Notices::flash( __( 'Registered. Your store is awaiting approval from Teak Drops.', 'teak-drops' ), 'info' );
		} else {
			Notices::flash( __( 'Registered. Now authorize WooCommerce access to finish connecting.', 'teak-drops' ) );
		}
		self::back();
	}

	public static function handle_notifications() {
		self::guard( 'notifications' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$raw   = isset( $_POST['order_email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['order_email'] ) ) ) : '';
		$email = sanitize_email( $raw );

		if ( '' !== $raw && ! is_email( $email ) ) {
			Notices::flash( __( 'Enter a valid email address, or leave it blank to use the default.', 'teak-drops' ), 'error' );
			self::back();
		}

		$result = Client::request( 'POST', 'app/woo/settings/notifications', array( 'orderEmail' => $email ), array( 'timeout' => 10 ) );
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		} else {
			Notices::flash( '' === $email
				? __( 'Order notifications will go to the default email.', 'teak-drops' )
				: __( 'Notification email saved.', 'teak-drops' ) );
		}
		self::back();
	}

	public static function handle_refresh() {
		self::guard( 'refresh' );
		$result = Connection::refresh();
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		}
		self::back();
	}

	public static function handle_disconnect() {
		self::guard( 'disconnect' );
		$result = Connection::disconnect( 'manual' );
		if ( is_wp_error( $result ) ) {
			/* translators: %s: error message */
			Notices::flash( sprintf( __( 'Disconnected locally, but Teak Drops could not be notified: %s', 'teak-drops' ), $result->get_error_message() ), 'warning' );
		} else {
			Notices::flash( __( 'Disconnected from Teak Drops.', 'teak-drops' ) );
		}
		self::back();
	}

	public static function handle_rotate() {
		self::guard( 'rotate' );
		$result = Connection::rotate();
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		} else {
			Notices::flash( __( 'Secret rotated.', 'teak-drops' ) );
		}
		self::back();
	}

	public static function handle_forget() {
		self::guard( 'forget' );
		Connection::forget();
		Notices::flash( __( 'Copied connection removed. This site is not connected to Teak Drops.', 'teak-drops' ) );
		self::back();
	}

	public static function handle_reset() {
		self::guard( 'reset' );
		Connection::reset();
		Notices::flash( __( 'Teak Drops settings were cleared on this site. You can connect again from scratch.', 'teak-drops' ) );
		self::back();
	}

	/** "Start over" escape hatch, shown when not connected and something went wrong. */
	private static function render_reset() {
		self::card_open( __( 'Start over', 'teak-drops' ) );
		echo '<p>' . esc_html__( 'Stuck? Clear all Teak Drops connection settings on this site and connect again from scratch. This removes the stored connection, secret and the WooCommerce API keys granted to Teak Drops. Imported products are not touched.', 'teak-drops' ) . '</p>';
		self::action_button(
			'reset',
			__( 'Reset Teak Drops settings', 'teak-drops' ),
			'delete',
			true,
			__( 'Delete all Teak Drops connection settings on this site and start fresh? You will need your API Key to connect again.', 'teak-drops' )
		);
		self::card_close();
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	private static function guard( string $action ) {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( 'teak_drops_' . $action );
	}

	private static function back() {
		wp_safe_redirect( Menu::page_url() );
		exit;
	}

	private static function form_open( string $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'teak_drops_' . $action ) . '" />';
		wp_nonce_field( 'teak_drops_' . $action );
	}

	private static function action_button( string $action, string $label, string $type = 'secondary', bool $wrap = true, string $confirm = '' ) {
		$confirm_attr = $confirm ? ' data-ob-td-confirm="' . esc_attr( $confirm ) . '"' : '';
		echo '<form method="post" class="ob-td-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $confirm_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		echo '<input type="hidden" name="action" value="' . esc_attr( 'teak_drops_' . $action ) . '" />';
		wp_nonce_field( 'teak_drops_' . $action );
		submit_button( $label, $type, 'submit', $wrap );
		echo '</form>';
	}

	private static function status_line() {
		echo '<p><strong>' . esc_html__( 'Status:', 'teak-drops' ) . '</strong> <span class="ob-td-status ob-td-status--' . esc_attr( Connection::status() ) . '">' . esc_html( ucfirst( Connection::status() ) ) . '</span></p>';
	}

	private static function row( string $label, string $html ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- callers escape.
	}

	private static function ago( int $time ): string {
		if ( ! $time ) {
			return esc_html__( 'Never', 'teak-drops' );
		}
		/* translators: %s: human time diff */
		return esc_html( sprintf( __( '%s ago', 'teak-drops' ), human_time_diff( $time ) ) );
	}

	private static function card_open( string $title ) {
		echo '<div class="ob-td-card"><h2>' . esc_html( $title ) . '</h2>';
	}

	private static function card_close() {
		echo '</div>';
	}

	private static function inline_notice( string $message, string $type ) {
		printf( '<div class="notice notice-%1$s"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}
}
