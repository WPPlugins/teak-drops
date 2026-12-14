<?php
/**
 * Teak Drops → Products to Sync.
 *
 * Category mode: category tree (ProductCategoriesSection).
 * Otherwise: paginated Teak Drops catalog with bulk add/remove to this
 * site's productSyncList (used when "Which products" = selected).
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;

defined( 'ABSPATH' ) || exit;

final class ProductsListPage {

	const SLUG = 'teak-drops-products-list';

	public static function init() {
		add_action( 'admin_post_teak_drops_product_list', array( __CLASS__, 'handle_bulk' ) );
	}

	public static function register( string $parent ) {
		add_submenu_page( $parent, __( 'Products to Sync', 'teak-drops' ), __( 'Products to Sync', 'teak-drops' ), Menu::CAPABILITY, self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		echo '<div class="wrap ob-td"><h1>' . esc_html__( 'Products to Sync', 'teak-drops' ) . '</h1>';

		if ( Menu::render_connect_notice() ) {
			echo '</div>';
			return;
		}

		// GET app/categories also reports the current "Which products" mode.
		$cats = Client::request( 'GET', 'app/categories', null, array( 'timeout' => 30 ) );
		if ( ! is_wp_error( $cats ) && 'category' === ( $cats['mode'] ?? '' ) ) {
			ProductCategoriesSection::render( $cats );
			echo '</div>';
			return;
		}

		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data = Client::request( 'GET', 'app/products?page=' . $page, null, array( 'timeout' => 30 ) );
		if ( is_wp_error( $data ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $data->get_error_message() ) . '</p></div></div>';
			return;
		}
		$products = isset( $data['products'] ) && is_array( $data['products'] ) ? $data['products'] : array();
		$has_next = ! empty( $data['hasNextPage'] );

		echo '<p class="description">' . wp_kses(
			sprintf(
				/* translators: %s: link to Sync Products */
				__( 'Selections only apply when <em>Which products</em> is set to "Only products selected" on %s.', 'teak-drops' ),
				'<a href="' . esc_url( Menu::page_url( ProductsPage::SLUG ) ) . '">' . esc_html__( 'Sync Products', 'teak-drops' ) . '</a>'
			),
			array(
				'a'  => array( 'href' => array() ),
				'em' => array(),
			)
		) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="teak_drops_product_list" />';
		echo '<input type="hidden" name="paged" value="' . esc_attr( (string) $page ) . '" />';
		wp_nonce_field( 'teak_drops_product_list' );

		echo '<div class="tablenav top"><div class="alignleft actions bulkactions">';
		echo '<select name="bulk"><option value="add">' . esc_html__( 'Add to sync list', 'teak-drops' ) . '</option><option value="remove">' . esc_html__( 'Remove from sync list', 'teak-drops' ) . '</option></select> ';
		submit_button( __( 'Apply', 'teak-drops' ), 'action', 'submit', false );
		echo '</div>';
		self::pagination( $page, $has_next );
		echo '</div>';

		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		echo '<td class="manage-column check-column"><input type="checkbox" class="ob-td-pick-all" /></td>';
		echo '<th style="width:64px"></th><th>' . esc_html__( 'Product', 'teak-drops' ) . '</th><th>' . esc_html__( 'SKU', 'teak-drops' ) . '</th><th>' . esc_html__( 'Price (MAP)', 'teak-drops' ) . '</th><th>' . esc_html__( 'Wholesale', 'teak-drops' ) . '</th><th>' . esc_html__( 'In sync list', 'teak-drops' ) . '</th>';
		echo '</tr></thead><tbody>';
		if ( ! $products ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No products.', 'teak-drops' ) . '</td></tr>';
		}
		foreach ( $products as $p ) {
			$id = (string) ( $p['id'] ?? '' );
			echo '<tr>';
			echo '<th scope="row" class="check-column"><input class="ob-td-pick" type="checkbox" name="products[]" value="' . esc_attr( $id ) . '" /></th>';
			echo '<td>' . ( ! empty( $p['product_image'] ) ? '<img src="' . esc_url( $p['product_image'] ) . '" alt="" width="48" height="48" style="object-fit:cover" loading="lazy" />' : '' ) . '</td>';
			echo '<td>' . esc_html( (string) ( $p['name'] ?? '' ) ) . '</td>';
			echo '<td><code>' . esc_html( $id ) . '</code></td>';
			echo '<td>' . esc_html( self::money( $p['price'] ?? '' ) ) . '</td>';
			echo '<td>' . esc_html( self::money( $p['cost_price'] ?? '' ) ) . '</td>';
			echo '<td>' . ( ! empty( $p['selected'] ) ? '<span class="dashicons dashicons-yes" aria-label="' . esc_attr__( 'Yes', 'teak-drops' ) . '"></span>' : '&ndash;' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<div class="tablenav bottom">';
		self::pagination( $page, $has_next );
		echo '</div></form></div>';
	}

	public static function handle_bulk() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( 'teak_drops_product_list' );
		$action   = isset( $_POST['bulk'] ) && 'remove' === $_POST['bulk'] ? 'remove' : 'add';
		$products = isset( $_POST['products'] ) && is_array( $_POST['products'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['products'] ) ) : array();
		$products = array_values( array_filter( $products, static fn( $s ) => (bool) preg_match( '/^[A-Za-z0-9._-]{1,64}$/', $s ) ) );
		$page     = isset( $_POST['paged'] ) ? max( 1, absint( $_POST['paged'] ) ) : 1;

		if ( ! $products ) {
			Notices::flash( __( 'Select at least one product.', 'teak-drops' ), 'warning' );
		} else {
			$result = Client::request(
				'POST',
				'app/products',
				array(
					'action'   => $action,
					'products' => implode( ',', $products ),
				)
			);
			if ( is_wp_error( $result ) ) {
				Notices::flash( $result->get_error_message(), 'error' );
			} else {
				/* translators: %d: number of products */
				Notices::flash( sprintf( 'add' === $action ? __( '%d products added to the sync list.', 'teak-drops' ) : __( '%d products removed from the sync list.', 'teak-drops' ), count( $products ) ) );
			}
		}
		wp_safe_redirect( Menu::page_url( self::SLUG, array( 'paged' => $page ) ) );
		exit;
	}

	private static function pagination( int $page, bool $has_next ) {
		echo '<div class="tablenav-pages">';
		if ( $page > 1 ) {
			echo '<a class="button" href="' . esc_url( Menu::page_url( self::SLUG, array( 'paged' => $page - 1 ) ) ) . '">&lsaquo; ' . esc_html__( 'Previous', 'teak-drops' ) . '</a> ';
		}
		/* translators: %d: page number */
		echo '<span class="displaying-num">' . esc_html( sprintf( __( 'Page %d', 'teak-drops' ), $page ) ) . '</span> ';
		if ( $has_next ) {
			echo '<a class="button" href="' . esc_url( Menu::page_url( self::SLUG, array( 'paged' => $page + 1 ) ) ) . '">' . esc_html__( 'Next', 'teak-drops' ) . ' &rsaquo;</a>';
		}
		echo '</div>';
	}

	private static function money( $v ): string {
		return is_numeric( $v ) ? html_entity_decode( wp_strip_all_tags( wc_price( (float) $v ) ) ) : '–';
	}
}
