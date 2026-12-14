<?php
/**
 * Teak Drops → Help.
 *
 * WooCommerce version of the Shopify app's Help & Documentation page.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Storefront\Details;
use Teak_Drops\Connection\Connection;

defined( 'ABSPATH' ) || exit;

final class HelpPage {

	const SLUG = 'teak-drops-help';

	public static function register( string $parent ) {
		add_submenu_page( $parent, __( 'Teak Drops Help', 'teak-drops' ), __( 'Help', 'teak-drops' ), Menu::CAPABILITY, self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap ob-td ob-td-help"><h1>' . esc_html__( 'Help & Documentation', 'teak-drops' ) . '</h1>';

		self::section(
			__( 'Getting started', 'teak-drops' ),
			array(
				sprintf(
					/* translators: %s: link to the Dashboard */
					__( 'Follow the setup guide on the %s. Connect the store, sync categories and tags, choose your product settings, then run the first product sync. The nightly sync only starts after the first product sync finishes.', 'teak-drops' ),
					self::link( Menu::TOP_SLUG, __( 'Dashboard', 'teak-drops' ) )
				),
			)
		);

		self::section(
			__( 'Nightly sync', 'teak-drops' ),
			array(
				__( 'Every night Teak Drops pushes updated stock levels, prices and new catalog products to this store. Products removed from the Teak Drops catalog are set to draft (or moved to the trash, if you chose that on the Products page).', 'teak-drops' ),
				__( 'Images download in the background a few at a time so your server isn\'t overloaded. Products can show without images for a while after a large sync. The Products page shows the queue.', 'teak-drops' ),
				__( 'Background jobs run through WP-Cron, which only fires when the site gets visits. On low-traffic sites, set up a real system cron job that calls wp-cron.php every few minutes.', 'teak-drops' ),
			)
		);

		self::section(
			__( 'Sync settings', 'teak-drops' ),
			array(
				__( 'For products, categories and tags you choose which fields Teak Drops keeps updated. For example, untick Description on the Products page if you want to write your own descriptions, and later syncs won\'t overwrite them.', 'teak-drops' ),
				__( 'These settings only apply to products that already exist in your store. A product created for the first time always gets all of its data.', 'teak-drops' ),
				__( 'Teak Drops collections are synced as WooCommerce product tags.', 'teak-drops' ),
			)
		);

		self::render_blocks();

		self::section(
			__( 'Products are identified by SKU', 'teak-drops' ),
			array(
				__( 'Every Teak Drops product has a SKU starting with IA-. Don\'t change these SKUs: syncing and order forwarding depend on them. Don\'t give your own products SKUs that start with IA- either.', 'teak-drops' ),
				__( 'If your store already has a product with the same SKU, Teak Drops updates that product instead of creating a duplicate.', 'teak-drops' ),
			)
		);

		self::section(
			__( 'Orders and shipping', 'teak-drops' ),
			array(
				__( 'When an order containing Teak Drops products is paid (status Processing), it is sent to Teak Drops automatically. Only the Teak Drops items are sent.', 'teak-drops' ),
				__( 'When Teak Drops ships, the order is marked Completed, a note with the tracking number is added, and the tracking shows in the customer\'s account and the completed-order email.', 'teak-drops' ),
				sprintf(
					/* translators: %s: link to the Orders page */
					__( 'If an order didn\'t go through, use Resend on the %s, or the "Resend order to Teak Drops" action on the order screen. Resending never creates a duplicate order.', 'teak-drops' ),
					self::link( OrdersPage::SLUG, __( 'Orders page', 'teak-drops' ) )
				),
			)
		);

		self::section(
			__( 'Moving or copying your site', 'teak-drops' ),
			array(
				sprintf(
					/* translators: %s: link to the Connection page */
					__( 'If the site address changes, or the site is copied to staging, Teak Drops pauses syncing and order forwarding on that copy so orders aren\'t sent twice. Confirm what happened on the %s to resume.', 'teak-drops' ),
					self::link( Connection::ADMIN_PAGE, __( 'Connection page', 'teak-drops' ) )
				),
			)
		);

		echo '</div>';
	}

	/** Blocks + shortcodes reference, built from the same schema the renderer uses. */
	private static function render_blocks() {
		echo '<div class="ob-td-card" id="ob-td-blocks"><h2>' . esc_html__( 'Product details blocks and shortcodes', 'teak-drops' ) . '</h2>';
		echo '<p>' . wp_kses(
			sprintf(
				/* translators: %s: link to Sync Products */
				__( 'On %s you choose whether specs, materials and features go into the product description or are shown separately. If you show them separately, place them with these blocks or shortcodes. They only show on Teak Drops products, and hide themselves when a product has nothing for that section.', 'teak-drops' ),
				self::link( ProductsPage::SLUG, __( 'Sync Products', 'teak-drops' ) )
			),
			array( 'a' => array( 'href' => array() ) )
		) . '</p>';
		echo '<p>' . esc_html__( 'Block themes: open Appearance > Editor > Templates > Single Product and add the blocks from the Teak Drops category, or insert the "Teak Drops product details" pattern. Classic themes and page builders: use the shortcodes. Every shortcode also takes product_id="123" to show another product.', 'teak-drops' ) . '</p>';
		if ( current_user_can( 'edit_theme_options' ) && wp_is_block_theme() ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'site-editor.php?postType=wp_template&postId=' . rawurlencode( 'woocommerce/woocommerce//single-product' ) . '&canvas=edit' ) ) . '">' . esc_html__( 'Edit the Single Product template', 'teak-drops' ) . '</a></p>';
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Block', 'teak-drops' ) . '</th><th>' . esc_html__( 'Shortcode', 'teak-drops' ) . '</th><th>' . esc_html__( 'Options (default)', 'teak-drops' ) . '</th></tr></thead><tbody>';
		echo '<tr><td>' . esc_html__( 'All sections', 'teak-drops' ) . '</td><td><code>[teakdrops_details]</code></td><td>' . esc_html__( 'Specs, technical, materials, features. Takes any option below.', 'teak-drops' ) . '</td></tr>';
		foreach ( Details::sections() as $name => $section ) {
			$opts = array();
			foreach ( $section['settings'] as $key => list( $type, $default ) ) {
				$opts[] = $key . '="' . ( 'boolean' === $type ? ( $default ? '1' : '0' ) : $default ) . '"';
			}
			printf(
				'<tr><td>%s<br /><span class="description">%s</span></td><td><code>[teakdrops_%s]</code></td><td><code>%s</code></td></tr>',
				esc_html( $section['title'] ),
				esc_html( $section['desc'] ),
				esc_html( $name ),
				esc_html( implode( ' ', $opts ) )
			);
		}
		echo '</tbody></table></div>';
	}

	/** @param string[] $paragraphs Already-escaped-safe text; links are built by self::link(). */
	private static function section( string $heading, array $paragraphs ) {
		echo '<div class="ob-td-card"><h2>' . esc_html( $heading ) . '</h2>';
		foreach ( $paragraphs as $p ) {
			echo '<p>' . wp_kses( $p, array( 'a' => array( 'href' => array() ) ) ) . '</p>';
		}
		echo '</div>';
	}

	private static function link( string $slug, string $label ): string {
		return '<a href="' . esc_url( Menu::page_url( $slug ) ) . '">' . esc_html( $label ) . '</a>';
	}
}
