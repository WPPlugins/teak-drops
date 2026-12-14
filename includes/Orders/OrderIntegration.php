<?php
/**
 * Order-side integration: "Resend order to Teak Drops" order action, and
 * Teak Drops shipments (written by the backend to _teakdrops_shipments) shown
 * on the admin order screen, the My Account order view and the completed-order email.
 *
 * HPOS-safe: only uses WC_Order APIs and order hooks, never post meta directly.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Orders;

use Teak_Drops\Admin\Notices;
use Teak_Drops\Api\Client;
use Teak_Drops\Connection\Connection;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class OrderIntegration {

	const META_SHIPMENTS = '_teakdrops_shipments';
	const ACTION         = 'teak_drops_resend_order';

	public static function init() {
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'add_action' ), 10, 2 );
		add_action( 'woocommerce_order_action_' . self::ACTION, array( __CLASS__, 'handle_action' ) );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'render_admin' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_customer' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'render_email' ), 20, 4 );
	}

	/* ------------------------------------------------------------ helpers */

	/** True when the order has at least one Teak Drops line (SKU prefix IA-, same rule as the backend). */
	public static function has_teakdrops_items( WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( $product && 0 === strpos( (string) $product->get_sku(), 'IA-' ) ) {
				return true;
			}
		}
		return false;
	}

	public static function shipments( WC_Order $order ): array {
		$value = $order->get_meta( self::META_SHIPMENTS );
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : array();
		}
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	private static function carrier( array $s ): string {
		foreach ( array( 'shipping_provider_display_name', 'tracking_carrier', 'shipping_provider' ) as $key ) {
			if ( ! empty( $s[ $key ] ) ) {
				return (string) $s[ $key ];
			}
		}
		return '';
	}

	private static function link( array $s ): string {
		$url = (string) ( $s['generated_tracking_link'] ?? '' );
		if ( '' === $url ) {
			$url = (string) ( $s['tracking_link'] ?? '' );
		}
		return wp_http_validate_url( $url ) ? $url : '';
	}

	/* ------------------------------------------------------------ resend action */

	public static function add_action( $actions, $order = null ) {
		if ( ! Connection::is_ready() || ! current_user_can( 'manage_woocommerce' ) ) {
			return $actions;
		}
		if ( $order instanceof WC_Order && ! self::has_teakdrops_items( $order ) ) {
			return $actions;
		}
		$actions[ self::ACTION ] = __( 'Resend order to Teak Drops', 'teak-drops' );
		return $actions;
	}

	/** @param WC_Order $order */
	public static function handle_action( $order ) {
		if ( ! $order instanceof WC_Order || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$result = self::resend( $order->get_id() );
		if ( is_wp_error( $result ) ) {
			/* translators: %s: error message */
			$order->add_order_note( sprintf( __( 'Teak Drops resend failed: %s', 'teak-drops' ), $result->get_error_message() ) );
			Notices::flash( $result->get_error_message(), 'error' );
			return;
		}
		$order->add_order_note( self::result_message( $result ) );
		Notices::flash( self::result_message( $result ), ! empty( $result['imported'] ) || ! empty( $result['adminOrderID'] ) ? 'success' : 'warning' );
	}

	/** @return array|\WP_Error */
	public static function resend( int $order_id ) {
		return Client::request( 'POST', 'app/woo/orders/push', array( 'orderId' => $order_id ), array( 'timeout' => 45 ) );
	}

	public static function result_message( array $result ): string {
		if ( ! empty( $result['imported'] ) ) {
			/* translators: %s: Teak Drops order id */
			return sprintf( __( 'Sent to Teak Drops (Teak Drops order #%s).', 'teak-drops' ), $result['adminOrderID'] );
		}
		switch ( $result['reason'] ?? '' ) {
			case 'already_imported':
				/* translators: %s: Teak Drops order id */
				return sprintf( __( 'Already with Teak Drops (Teak Drops order #%s).', 'teak-drops' ), $result['adminOrderID'] ?? '?' );
			case 'in_progress':
				return __( 'Teak Drops is already importing this order. Try again in a couple of minutes if it does not appear.', 'teak-drops' );
			case 'no_teakdrops_products':
				return __( 'This order has no Teak Drops products.', 'teak-drops' );
			default:
				/* translators: %s: reason code */
				return sprintf( __( 'Not sent to Teak Drops (%s). Only paid orders (Processing, On hold or Completed) are sent.', 'teak-drops' ), $result['reason'] ?? 'unknown' );
		}
	}

	/* ------------------------------------------------------------ shipments display */

	/** @param WC_Order $order */
	public static function render_admin( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$shipments = self::shipments( $order );
		if ( ! $shipments ) {
			return;
		}
		echo '<div class="ob-td-shipments"><h3>' . esc_html__( 'Teak Drops shipments', 'teak-drops' ) . '</h3>';
		self::render_list( $shipments );
		echo '</div>';
	}

	/** @param WC_Order $order */
	public static function render_customer( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$shipments = self::shipments( $order );
		if ( ! $shipments ) {
			return;
		}
		echo '<section class="woocommerce-teakdrops-shipments"><h2>' . esc_html__( 'Tracking', 'teak-drops' ) . '</h2>';
		self::render_list( $shipments );
		echo '</section>';
	}

	public static function render_email( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! $order instanceof WC_Order || ! $email || 'customer_completed_order' !== ( $email->id ?? '' ) ) {
			return;
		}
		$shipments = self::shipments( $order );
		if ( ! $shipments ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( strtoupper( __( 'Tracking', 'teak-drops' ) ) ) . "\n";
			foreach ( $shipments as $s ) {
				$line = trim( self::carrier( $s ) . ' ' . (string) ( $s['tracking_number'] ?? '' ) );
				$link = self::link( $s );
				echo esc_html( $line . ( $link ? ' - ' . $link : '' ) ) . "\n";
			}
			return;
		}
		echo '<h2>' . esc_html__( 'Tracking', 'teak-drops' ) . '</h2>';
		self::render_list( $shipments );
	}

	private static function render_list( array $shipments ) {
		echo '<ul>';
		foreach ( $shipments as $s ) {
			$carrier = self::carrier( $s );
			$number  = (string) ( $s['tracking_number'] ?? '' );
			$link    = self::link( $s );
			$label   = trim( $carrier . ' ' . $number );
			if ( '' === $label ) {
				$label = __( 'Shipped', 'teak-drops' );
			}
			echo '<li>';
			echo $link ? '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>' : esc_html( $label );
			if ( ! empty( $s['date_created'] ) ) {
				$ts = strtotime( (string) $s['date_created'] );
				if ( $ts ) {
					echo ' <small>(' . esc_html( wp_date( get_option( 'date_format' ), $ts ) ) . ')</small>';
				}
			}
			echo '</li>';
		}
		echo '</ul>';
	}
}
