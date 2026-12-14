<?php
/**
 * Teak Drops → Reports.
 *
 * CSV of this store's orders that contain Teak Drops products, one row per
 * Teak Drops line item. Built locally from WooCommerce orders (HPOS-safe CRUD
 * only), so no order data leaves the site for this.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Orders\OrderIntegration;
use WC_Order;

defined( 'ABSPATH' ) || exit;

final class ReportsPage {

	const SLUG   = 'teak-drops-reports';
	const ACTION = 'teak_drops_report';
	const BATCH  = 100;

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_download' ) );
	}

	public static function register( string $parent ) {
		add_submenu_page( $parent, __( 'Teak Drops Reports', 'teak-drops' ), __( 'Reports', 'teak-drops' ), Menu::CAPABILITY, self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		$end   = wp_date( 'Y-m-d' );
		$start = wp_date( 'Y-m-d', strtotime( '-30 days' ) );

		echo '<div class="wrap ob-td"><h1>' . esc_html__( 'Reports', 'teak-drops' ) . '</h1>';
		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Teak Drops order report', 'teak-drops' ) . '</h2>';
		echo '<p>' . esc_html__( 'Download a CSV of every order in the date range that contains Teak Drops products. Each Teak Drops line item is one row.', 'teak-drops' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="ob-td-start">' . esc_html__( 'Start date', 'teak-drops' ) . '</label></th>';
		echo '<td><input type="date" id="ob-td-start" name="start_date" value="' . esc_attr( $start ) . '" max="' . esc_attr( $end ) . '" required /></td></tr>';
		echo '<tr><th scope="row"><label for="ob-td-end">' . esc_html__( 'End date', 'teak-drops' ) . '</label></th>';
		echo '<td><input type="date" id="ob-td-end" name="end_date" value="' . esc_attr( $end ) . '" required /></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Download CSV', 'teak-drops' ), 'primary', 'submit', false );
		echo '</form></div></div>';
	}

	public static function handle_download() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$start = self::date_arg( 'start_date' );
		$end   = self::date_arg( 'end_date' );
		if ( ! $start || ! $end ) {
			Notices::flash( __( 'Pick a valid start and end date.', 'teak-drops' ), 'error' );
			wp_safe_redirect( Menu::page_url( self::SLUG ) );
			exit;
		}
		if ( $start > $end ) {
			list( $start, $end ) = array( $end, $start );
		}

		$rows = self::rows( $start, $end );
		if ( ! $rows ) {
			Notices::flash( __( 'No orders with Teak Drops products in that date range.', 'teak-drops' ), 'warning' );
			wp_safe_redirect( Menu::page_url( self::SLUG ) );
			exit;
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="TeakDrops_' . $start . '_to_' . $end . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array_keys( $rows[0] ) );
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/** @return array<int, array<string, scalar>> */
	private static function rows( string $start, string $end ): array {
		$rows = array();
		$page = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => array_keys( wc_get_order_statuses() ),
					'date_created' => $start . '...' . $end,
					'limit'        => self::BATCH,
					'page'         => $page,
					'orderby'      => 'date',
					'order'        => 'ASC',
				)
			);
			foreach ( $orders as $order ) {
				if ( $order instanceof WC_Order && OrderIntegration::has_teakdrops_items( $order ) ) {
					$rows = array_merge( $rows, self::order_rows( $order ) );
				}
			}
			++$page;
		} while ( count( $orders ) === self::BATCH );

		return $rows;
	}

	private static function order_rows( WC_Order $order ): array {
		$created  = $order->get_date_created();
		$tracking = array();
		foreach ( OrderIntegration::shipments( $order ) as $s ) {
			if ( ! empty( $s['tracking_number'] ) ) {
				$tracking[] = (string) $s['tracking_number'];
			}
		}

		$base = array(
			'order_number'   => $order->get_order_number(),
			'date_created'   => $created ? $created->date_i18n( 'Y-m-d H:i:s' ) : '',
			'status'         => wc_get_order_status_name( $order->get_status() ),
			'customer_name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'customer_email' => $order->get_billing_email(),
			'ship_to'        => trim( implode( ', ', array_filter( array( $order->get_shipping_city(), $order->get_shipping_state(), $order->get_shipping_postcode(), $order->get_shipping_country() ) ) ) ),
			'currency'       => $order->get_currency(),
			'order_total'    => $order->get_total(),
			'shipping_total' => $order->get_shipping_total(),
			'tracking'       => implode( ' ', $tracking ),
		);

		$rows = array();
		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			$sku     = $product ? (string) $product->get_sku() : '';
			if ( 0 !== strpos( $sku, 'IA-' ) ) {
				continue;
			}
			$qty    = (int) $item->get_quantity();
			$total  = (float) $item->get_total();
			$rows[] = $base + array(
				'sku'        => $sku,
				'product'    => $item->get_name(),
				'quantity'   => $qty,
				'unit_price' => $qty ? wc_format_decimal( $total / $qty, wc_get_price_decimals() ) : '',
				'line_total' => wc_format_decimal( $total, wc_get_price_decimals() ),
			);
		}
		return $rows;
	}

	private static function date_arg( string $key ): string {
		$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	/** Neutralise spreadsheet formula injection from customer-entered fields. */
	private static function csv_safe( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
