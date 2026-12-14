<?php
/**
 * Teak Drops → Sync Products.
 *
 * Triggers the backend push (all, or one SKU), stores the per-site product
 * toggles in the backend, and holds the local media worker settings.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;
use Teak_Drops\Media\MediaQueue;
use Teak_Drops\Products\Cogs;

defined( 'ABSPATH' ) || exit;

final class ProductsPage {

	const SLUG = 'teak-drops-sync-products';

	/** Toggle key => [label, default]. Same keys as the Shopify/BC apps. */
	private static function toggles(): array {
		return array(
			'name'               => array( __( 'Overwrite name', 'teak-drops' ), true ),
			'description'        => array( __( 'Overwrite description', 'teak-drops' ), true ),
			'weight'             => array( __( 'Overwrite weight', 'teak-drops' ), true ),
			'inventory_level'    => array( __( 'Overwrite stock', 'teak-drops' ), true ),
			'teakdrops_template' => array( __( 'Use the Teak Drops single-product template', 'teak-drops' ), false ),
		);
	}

	/**
	 * Where product details go, stored as syncSettings.product.rich_description. Same wording as
	 * the Shopify app's ProductDetailsChoice. value => [label, help].
	 */
	private static function detail_choices(): array {
		return array(
			'description' => array(
				__( 'Keep them in the product description', 'teak-drops' ),
				__( 'Specs, materials & features are added to each product description. Works with any theme, no setup needed.', 'teak-drops' ),
			),
			'blocks'      => array(
				__( 'Show them as separate blocks on the product page', 'teak-drops' ),
				__( 'The description is just the overview. Add the Teak Drops blocks to your single product template in the Site Editor, or use the [teakdrops_details] shortcode (or one shortcode per section) in classic themes and page builders.', 'teak-drops' ),
			),
		);
	}

	public static function init() {
		foreach ( array( 'sync_all', 'sync_sku', 'product_settings', 'media_settings', 'media_retry' ) as $action ) {
			add_action( 'admin_post_teak_drops_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	public static function register( string $parent ) {
		add_submenu_page( $parent, __( 'Sync Products', 'teak-drops' ), __( 'Sync Products', 'teak-drops' ), Menu::CAPABILITY, self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		echo '<div class="wrap ob-td"><h1>' . esc_html__( 'Sync Products', 'teak-drops' ) . '</h1>';

		if ( Menu::render_connect_notice() ) {
			echo '</div>';
			return;
		}

		$whoami = Client::request( 'GET', 'app/woo/whoami', null, array( 'timeout' => 10 ) );
		if ( is_wp_error( $whoami ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $whoami->get_error_message() ) . '</p></div>';
			$whoami = array();
		}
		$sync    = isset( $whoami['settings']['syncSettings'] ) && is_array( $whoami['settings']['syncSettings'] ) ? $whoami['settings']['syncSettings'] : array();
		$product = isset( $sync['product'] ) && is_array( $sync['product'] ) ? $sync['product'] : array();

		self::render_result();

		// Sync now.
		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Sync now', 'teak-drops' ) . '</h2>';
		echo '<table class="form-table ob-td-table"><tbody>';
		self::row( __( 'Last manual sync', 'teak-drops' ), self::when( $sync['lastManualFullProductSync'] ?? '' ) );
		self::row( __( 'Last nightly sync', 'teak-drops' ), self::when( $sync['lastCronFullProductSync'] ?? '' ) );
		self::row( __( 'Last successful push', 'teak-drops' ), self::when( $whoami['lastPushOkAt'] ?? '' ) );
		if ( ! empty( $whoami['lastPushError']['message'] ) ) {
			self::row( __( 'Last push error', 'teak-drops' ), self::when( $whoami['lastPushError']['at'] ?? '' ) . ': ' . $whoami['lastPushError']['message'] );
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Products are pushed in the background in batches of 10. Unchanged products are skipped, so repeat syncs are cheap.', 'teak-drops' ) . '</p>';
		self::form_open( 'sync_all' );
		submit_button( __( 'Sync all products', 'teak-drops' ), 'primary', 'submit', false );
		echo '</form>';

		echo '<h3>' . esc_html__( 'Sync one product', 'teak-drops' ) . '</h3>';
		self::form_open( 'sync_sku' );
		echo '<input type="text" name="sku" class="regular-text" placeholder="ADR-01" required /> ';
		submit_button( __( 'Sync SKU', 'teak-drops' ), 'secondary', 'submit', false );
		echo '</form></div>';

		// Settings.
		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Product settings', 'teak-drops' ) . '</h2>';
		self::form_open( 'product_settings' );
		$rich = ! isset( $product['rich_description'] ) || ( false !== $product['rich_description'] && 'false' !== $product['rich_description'] );
		echo '<h3>' . esc_html__( 'Where should product details (specs, materials & features) go?', 'teak-drops' ) . '</h3>';
		foreach ( self::detail_choices() as $value => list( $label, $help ) ) {
			printf(
				'<p><label><input type="radio" name="details_placement" value="%1$s" %2$s /> %3$s</label><br /><span class="description">%4$s</span></p>',
				esc_attr( $value ),
				checked( $rich ? 'description' : 'blocks', $value, false ),
				esc_html( $label ),
				esc_html( $help )
			);
		}
		echo '<p><a href="' . esc_url( Menu::page_url( HelpPage::SLUG ) . '#ob-td-blocks' ) . '">' . esc_html__( 'Blocks and shortcodes reference', 'teak-drops' ) . '</a></p>';
		echo '<h3>' . esc_html__( 'Overwrite on existing products', 'teak-drops' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'New products always get every field. These only control what overwrites products already in your store.', 'teak-drops' ) . '</p>';
		foreach ( self::toggles() as $key => list( $label, $default ) ) {
			$on = isset( $product[ $key ] ) ? false !== $product[ $key ] && 'false' !== $product[ $key ] : $default;
			printf(
				'<p><label><input type="checkbox" name="toggles[%1$s]" value="1" %2$s /> %3$s</label></p>',
				esc_attr( $key ),
				checked( $on, true, false ),
				esc_html( $label )
			);
		}
		$mode = isset( $product['syncProducts'] ) && in_array( $product['syncProducts'], array( 'select', 'category' ), true ) ? $product['syncProducts'] : 'all';
		echo '<h3>' . esc_html__( 'Which products', 'teak-drops' ) . '</h3>';
		printf( '<p><label><input type="radio" name="syncProducts" value="all" %s /> %s</label></p>', checked( $mode, 'all', false ), esc_html__( 'All Teak Drops products', 'teak-drops' ) );
		printf(
			'<p><label><input type="radio" name="syncProducts" value="select" %s /> %s</label> <a href="%s">%s</a></p>',
			checked( $mode, 'select', false ),
			esc_html__( 'Only products I pick', 'teak-drops' ),
			esc_url( Menu::page_url( ProductsListPage::SLUG ) ),
			esc_html__( 'Choose products', 'teak-drops' )
		);
		printf(
			'<p><label><input type="radio" name="syncProducts" value="category" %s /> %s</label> <a href="%s">%s</a></p>',
			checked( $mode, 'category', false ),
			esc_html__( 'Only products in selected categories', 'teak-drops' ),
			esc_url( Menu::page_url( ProductsListPage::SLUG ) ),
			esc_html__( 'Choose categories', 'teak-drops' )
		);
		$delete = isset( $product['delete_action'] ) && 'trash' === $product['delete_action'] ? 'trash' : 'draft';
		echo '<h3>' . esc_html__( 'When Teak Drops discontinues a product', 'teak-drops' ) . '</h3>';
		echo '<p><select name="delete_action">';
		printf( '<option value="draft" %s>%s</option>', selected( $delete, 'draft', false ), esc_html__( 'Set it to Draft (default)', 'teak-drops' ) );
		printf( '<option value="trash" %s>%s</option>', selected( $delete, 'trash', false ), esc_html__( 'Move it to the Trash', 'teak-drops' ) );
		echo '</select></p>';
		submit_button( __( 'Save settings', 'teak-drops' ), 'secondary', 'submit', false );
		echo '</form></div>';

		self::render_media();
		echo '</div>';
	}

	private static function render_media() {
		$s        = MediaQueue::settings();
		$pending  = MediaQueue::pending_count();
		$failures = MediaQueue::failures();

		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Media', 'teak-drops' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Images are downloaded into your Media Library in small batches in the background. Images shared by several products are only downloaded once.', 'teak-drops' ) . '</p>';
		echo '<table class="form-table ob-td-table"><tbody>';
		self::row( __( 'Products waiting for images', 'teak-drops' ), (string) $pending );
		self::row( __( 'Status', 'teak-drops' ), $s['paused'] ? __( 'Paused', 'teak-drops' ) : __( 'Running', 'teak-drops' ) );
		self::row( __( 'Cost of Goods', 'teak-drops' ), Cogs::enabled() ? __( 'Wholesale cost is written to Cost of Goods.', 'teak-drops' ) : __( 'Cost of Goods is off in WooCommerce; wholesale cost is kept in product meta.', 'teak-drops' ) );
		echo '</tbody></table>';

		if ( $failures ) {
			echo '<h3>' . esc_html__( 'Failed images', 'teak-drops' ) . '</h3><ul class="ob-td-errors">';
			foreach ( $failures as $f ) {
				printf(
					'<li><a href="%1$s">#%2$d</a> %3$s: %4$s</li>',
					esc_url( get_edit_post_link( $f['product_id'] ) ? get_edit_post_link( $f['product_id'] ) : '#' ),
					(int) $f['product_id'],
					esc_html( $f['url'] ),
					esc_html( $f['message'] )
				);
			}
			echo '</ul>';
			self::form_open( 'media_retry' );
			submit_button( __( 'Retry failed images', 'teak-drops' ), 'secondary', 'submit', false );
			echo '</form>';
		}

		echo '<h3>' . esc_html__( 'Media settings', 'teak-drops' ) . '</h3>';
		self::form_open( 'media_settings' );
		printf( '<p><label><input type="checkbox" name="paused" value="1" %s /> %s</label></p>', checked( $s['paused'], true, false ), esc_html__( 'Pause media sync', 'teak-drops' ) );
		printf( '<p><label><input type="checkbox" name="limit_sizes" value="1" %s /> %s</label></p>', checked( $s['limit_sizes'], true, false ), esc_html__( 'Only generate the thumbnail sizes WooCommerce uses', 'teak-drops' ) );
		printf( '<p><label>%s <input type="number" min="1" max="50" name="batch_size" value="%d" class="small-text" /></label></p>', esc_html__( 'Images per batch', 'teak-drops' ), (int) $s['batch_size'] );
		printf( '<p><label>%s <input type="number" min="15" max="3600" name="interval" value="%d" class="small-text" /></label></p>', esc_html__( 'Seconds between batches', 'teak-drops' ), (int) $s['interval'] );
		printf( '<p><label>%s <input type="number" min="0" step="0.5" name="max_load" value="%s" class="small-text" /></label> <span class="description">%s</span></p>', esc_html__( 'Pause while server load is above', 'teak-drops' ), esc_attr( (string) $s['max_load'] ), esc_html__( '0 = automatic', 'teak-drops' ) );
		submit_button( __( 'Save media settings', 'teak-drops' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}

	private static function render_result() {
		$last = get_transient( 'teak_drops_products_result' );
		if ( ! is_array( $last ) ) {
			return;
		}
		delete_transient( 'teak_drops_products_result' );
		if ( isset( $last['queued'] ) ) {
			/* translators: %d: number of products */
			$msg = sprintf( __( '%d products queued. They will be pushed in the background over the next few minutes.', 'teak-drops' ), (int) $last['queued'] );
			printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html( $msg ) );
			return;
		}
		$msg = sprintf(
			/* translators: 1: created, 2: updated, 3: skipped, 4: failed */
			__( 'Done: %1$d created, %2$d updated, %3$d unchanged, %4$d failed.', 'teak-drops' ),
			(int) ( $last['created'] ?? 0 ),
			(int) ( $last['updated'] ?? 0 ),
			(int) ( $last['skipped'] ?? 0 ),
			(int) ( $last['failed'] ?? 0 )
		);
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( empty( $last['failed'] ) ? 'success' : 'warning' ), esc_html( $msg ) );
		if ( ! empty( $last['errors'] ) ) {
			echo '<ul class="ob-td-errors">';
			foreach ( array_slice( $last['errors'], 0, 20 ) as $err ) {
				echo '<li>' . esc_html( ( $err['sku'] ?? '' ) . ': ' . ( $err['message'] ?? '' ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	/* ---------------------------------------------------------------- handlers */

	public static function handle_sync_all() {
		self::guard( 'sync_all' );
		$result = Client::request( 'GET', 'app/sync/fb2bc', null, array( 'timeout' => 90 ) );
		self::store_result( $result );
	}

	public static function handle_sync_sku() {
		self::guard( 'sync_sku' );
		$sku = isset( $_POST['sku'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['sku'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( ! preg_match( '/^[A-Z0-9][A-Z0-9._-]{0,63}$/', $sku ) ) {
			Notices::flash( __( 'Enter a valid SKU.', 'teak-drops' ), 'error' );
			self::back();
		}
		$result = Client::request( 'GET', 'app/sync/fb2bc/' . rawurlencode( $sku ), null, array( 'timeout' => 180 ) );
		self::store_result( $result );
	}

	public static function handle_product_settings() {
		self::guard( 'product_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$posted = isset( $_POST['toggles'] ) && is_array( $_POST['toggles'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['toggles'] ) ) : array();
		$values = array();
		foreach ( array_keys( self::toggles() ) as $key ) {
			$values[ $key ] = isset( $posted[ $key ] );
		}
		$values['rich_description'] = ! ( isset( $_POST['details_placement'] ) && 'blocks' === $_POST['details_placement'] );
		$values['syncProducts']  = isset( $_POST['syncProducts'] ) && in_array( $_POST['syncProducts'], array( 'select', 'category' ), true ) ? sanitize_key( $_POST['syncProducts'] ) : 'all';
		$values['delete_action'] = isset( $_POST['delete_action'] ) && 'trash' === $_POST['delete_action'] ? 'trash' : 'draft';
		// phpcs:enable

		$result = Client::request( 'POST', 'app/sync/settings', array( 'product' => $values ) );
		Notices::flash( is_wp_error( $result ) ? $result->get_error_message() : __( 'Settings saved. They apply from the next sync.', 'teak-drops' ), is_wp_error( $result ) ? 'error' : 'success' );
		self::back();
	}

	public static function handle_media_settings() {
		self::guard( 'media_settings' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		MediaQueue::update_settings(
			array(
				'paused'      => ! empty( $_POST['paused'] ),
				'limit_sizes' => ! empty( $_POST['limit_sizes'] ),
				'batch_size'  => isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 5,
				'interval'    => isset( $_POST['interval'] ) ? absint( $_POST['interval'] ) : 60,
				'max_load'    => isset( $_POST['max_load'] ) ? (float) $_POST['max_load'] : 0,
			)
		);
		// phpcs:enable
		Notices::flash( __( 'Media settings saved.', 'teak-drops' ) );
		self::back();
	}

	public static function handle_media_retry() {
		self::guard( 'media_retry' );
		$count = MediaQueue::retry_failures();
		/* translators: %d: number of products */
		Notices::flash( sprintf( __( '%d products queued to retry their images.', 'teak-drops' ), $count ) );
		self::back();
	}

	/* ---------------------------------------------------------------- helpers */

	private static function store_result( $result ) {
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		} else {
			set_transient( 'teak_drops_products_result', $result, 5 * MINUTE_IN_SECONDS );
		}
		self::back();
	}

	private static function guard( string $action ) {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( 'teak_drops_' . $action );
	}

	private static function back() {
		wp_safe_redirect( Menu::page_url( self::SLUG ) );
		exit;
	}

	private static function form_open( string $action ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ob-td-inline-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'teak_drops_' . $action ) . '" />';
		wp_nonce_field( 'teak_drops_' . $action );
	}

	private static function row( string $label, string $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}

	private static function when( $value ): string {
		if ( ! $value ) {
			return __( 'Never', 'teak-drops' );
		}
		$ts = strtotime( (string) $value );
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : (string) $value;
	}
}
