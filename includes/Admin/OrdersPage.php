<?php
/**
 * Teak Drops → Orders.
 *
 * Orders this site has sent to Teak Drops (from the backend's order map),
 * with their Teak Drops status, tracking and any import error, plus a
 * "Resend" button per row and a "send by order number" form.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;
use Teak_Drops\Orders\OrderIntegration;

defined( 'ABSPATH' ) || exit;

final class OrdersPage {

	const SLUG = 'teak-drops-orders';

	// BigCommerce order status ids used by the Teak Drops admin store.
	const STATUSES = array(
		0  => 'Incomplete',
		1  => 'Pending',
		2  => 'Shipped',
		3  => 'Partially Shipped',
		4  => 'Refunded',
		5  => 'Cancelled',
		6  => 'Declined',
		7  => 'Awaiting Payment',
		8  => 'Awaiting Pickup',
		9  => 'Awaiting Shipment',
		10 => 'Completed',
		11 => 'Awaiting Fulfillment',
		12 => 'Manual Verification Required',
		13 => 'Disputed',
		14 => 'Partially Refunded',
	);

	public static function init() {
		add_action( 'admin_post_teak_drops_resend_order', array( __CLASS__, 'handle_resend' ) );
	}

	public static function register( string $parent ) {
		add_submenu_page( $parent, __( 'Teak Drops Orders', 'teak-drops' ), __( 'Orders', 'teak-drops' ), Menu::CAPABILITY, self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		echo '<div class="wrap ob-td"><h1>' . esc_html__( 'Orders', 'teak-drops' ) . '</h1>';

		if ( Menu::render_connect_notice() ) {
			echo '</div>';
			return;
		}

		echo '<p class="description">' . esc_html__( 'Paid orders that contain Teak Drops products are sent automatically. Tracking is added to the order and the customer is notified when Teak Drops ships.', 'teak-drops' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ob-td-inline-form">';
		echo '<input type="hidden" name="action" value="teak_drops_resend_order" />';
		wp_nonce_field( 'teak_drops_resend_order' );
		echo '<label for="ob-td-order-id">' . esc_html__( 'Send an order by ID', 'teak-drops' ) . '</label> ';
		echo '<input id="ob-td-order-id" type="number" min="1" name="order_id" class="small-text" required /> ';
		submit_button( __( 'Send', 'teak-drops' ), 'secondary', 'submit', false );
		echo '</form>';

		$data = Client::request( 'GET', 'app/woo/orders?limit=50', null, array( 'timeout' => 30 ) );
		if ( is_wp_error( $data ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $data->get_error_message() ) . '</p></div></div>';
			return;
		}
		$orders = isset( $data['orders'] ) && is_array( $data['orders'] ) ? $data['orders'] : array();

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Order', 'teak-drops' ) . '</th>';
		echo '<th>' . esc_html__( 'Sent', 'teak-drops' ) . '</th>';
		echo '<th>' . esc_html__( 'Teak Drops order', 'teak-drops' ) . '</th>';
		echo '<th>' . esc_html__( 'Teak Drops status', 'teak-drops' ) . '</th>';
		echo '<th>' . esc_html__( 'Tracking', 'teak-drops' ) . '</th>';
		echo '<th style="width:110px"></th>';
		echo '</tr></thead><tbody>';
		if ( ! $orders ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No orders sent yet.', 'teak-drops' ) . '</td></tr>';
		}
		foreach ( $orders as $o ) {
			self::row( $o );
		}
		echo '</tbody></table></div>';
	}

	private static function row( array $o ) {
		$order_id = (int) ( $o['wooOrderId'] ?? 0 );
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		$number   = $order ? $order->get_order_number() : (string) ( $o['wooOrderNumber'] ?? $order_id );

		echo '<tr>';
		echo '<td>' . ( $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $number ) . '</a>' : '#' . esc_html( $number ) ) . '</td>';
		echo '<td>' . esc_html( self::date( $o['importedAt'] ?? '' ) ) . '</td>';
		echo '<td>' . ( ! empty( $o['adminOrderID'] ) ? '#' . esc_html( (string) $o['adminOrderID'] ) : '&ndash;' ) . '</td>';

		echo '<td>';
		if ( ! empty( $o['lastError'] ) ) {
			echo '<span class="ob-td-badge ob-td-badge--error">' . esc_html__( 'Failed', 'teak-drops' ) . '</span> <small>' . esc_html( (string) $o['lastError'] ) . '</small>';
		} elseif ( isset( $o['status'] ) && null !== $o['status'] ) {
			echo esc_html( self::STATUSES[ (int) $o['status'] ] ?? (string) $o['status'] );
		} else {
			echo '&ndash;';
		}
		echo '</td>';

		echo '<td>';
		$shipments = isset( $o['shipments'] ) && is_array( $o['shipments'] ) ? $o['shipments'] : array();
		foreach ( $shipments as $s ) {
			$number_text = (string) ( $s['tracking_number'] ?? '' );
			$link        = (string) ( $s['generated_tracking_link'] ?? ( $s['tracking_link'] ?? '' ) );
			if ( '' === $number_text ) {
				continue;
			}
			echo wp_http_validate_url( $link )
				? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $number_text ) . '</a><br />'
				: esc_html( $number_text ) . '<br />';
		}
		if ( ! $shipments ) {
			echo '&ndash;';
		}
		echo '</td>';

		echo '<td>';
		if ( empty( $o['adminOrderID'] ) && $order_id ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="teak_drops_resend_order" />';
			echo '<input type="hidden" name="order_id" value="' . esc_attr( (string) $order_id ) . '" />';
			wp_nonce_field( 'teak_drops_resend_order' );
			submit_button( __( 'Resend', 'teak-drops' ), 'small', 'submit', false );
			echo '</form>';
		}
		echo '</td>';
		echo '</tr>';
	}

	public static function handle_resend() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( 'teak_drops_resend_order' );
		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : null;

		if ( ! $order ) {
			Notices::flash( __( 'Order not found.', 'teak-drops' ), 'error' );
		} else {
			$result = OrderIntegration::resend( $order_id );
			if ( is_wp_error( $result ) ) {
				Notices::flash( $result->get_error_message(), 'error' );
			} else {
				$message = OrderIntegration::result_message( $result );
				$order->add_order_note( $message );
				Notices::flash( $message, ! empty( $result['imported'] ) || ! empty( $result['adminOrderID'] ) ? 'success' : 'warning' );
			}
		}
		wp_safe_redirect( Menu::page_url( self::SLUG ) );
		exit;
	}

	private static function date( $iso ): string {
		$ts = $iso ? strtotime( (string) $iso ) : false;
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '–';
	}
}
