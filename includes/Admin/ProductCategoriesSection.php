<?php
/**
 * Products to Sync → category tree (shown instead of the product table in category mode).
 *
 * Teak Drops category tree from the backend. Checked categories are this
 * site's productSyncCategories, used when "Which products" = selected
 * categories. Checking a category checks its subcategories; unchecking a
 * subcategory leaves the parent checked. A product syncs when one of its most
 * specific categories is checked (resolved on the backend).
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;

defined( 'ABSPATH' ) || exit;

final class ProductCategoriesSection {

	const ANCHOR = 'ob-td-categories';

	public static function init() {
		add_action( 'admin_post_teak_drops_category_list', array( __CLASS__, 'handle_save' ) );
	}

	/** @param array $data Response of GET app/categories. */
	public static function render( array $data ) {
		echo '<div class="ob-td-card" id="' . esc_attr( self::ANCHOR ) . '">';
		$categories = isset( $data['categories'] ) && is_array( $data['categories'] ) ? $data['categories'] : array();

		echo '<p class="description">' . esc_html__( 'Only products in the checked categories sync. Checking a category also checks its subcategories; uncheck any subcategory you want to leave out. Unchecking a category does not remove products already in your store.', 'teak-drops' ) . '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="teak_drops_category_list" />';
		wp_nonce_field( 'teak_drops_category_list' );
		if ( ! $categories ) {
			echo '<p>' . esc_html__( 'No categories found.', 'teak-drops' ) . '</p>';
		} else {
			echo '<div class="ob-td-cat-tree">';
			self::render_tree( $categories );
			echo '</div>';
		}
		submit_button( __( 'Save categories', 'teak-drops' ), 'secondary', 'submit', false );
		echo '</form>';
		// Cascade-down checkbox behavior lives in assets/js/admin.js.
		echo '</div>';
	}

	private static function render_tree( array $nodes, int $depth = 0 ) {
		echo '<ul style="margin:0 0 0 ' . ( $depth ? '24px' : '0' ) . '">';
		foreach ( $nodes as $node ) {
			$id = (string) ( $node['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			printf(
				'<li><label><input type="checkbox" name="categories[]" value="%1$s" %2$s /> %3$s</label>',
				esc_attr( $id ),
				checked( ! empty( $node['selected'] ), true, false ),
				esc_html( (string) ( $node['name'] ?? $id ) )
			);
			if ( ! empty( $node['children'] ) && is_array( $node['children'] ) ) {
				self::render_tree( $node['children'], $depth + 1 );
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	public static function handle_save() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( 'teak_drops_category_list' );
		$categories = isset( $_POST['categories'] ) && is_array( $_POST['categories'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['categories'] ) ) : array();
		$categories = array_values( array_filter( $categories, static fn( $s ) => (bool) preg_match( '/^[A-Za-z0-9._-]{1,64}$/', $s ) ) );

		$result = Client::request( 'POST', 'app/categories', array( 'categories' => implode( ',', $categories ) ) );
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		} else {
			/* translators: %d: number of categories */
			Notices::flash( sprintf( __( '%d categories selected for sync.', 'teak-drops' ), count( $categories ) ) );
		}
		wp_safe_redirect( Menu::page_url( ProductsListPage::SLUG ) );
		exit;
	}
}
