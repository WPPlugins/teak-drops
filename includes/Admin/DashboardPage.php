<?php
/**
 * Teak Drops → Dashboard.
 *
 * Not ready: setup checklist pointing at the Connection page.
 * Ready: connection health, catalog counts, sync + media status, quick links.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;
use Teak_Drops\Connection\Connection;
use Teak_Drops\Media\MediaQueue;
use Teak_Drops\Options;

defined( 'ABSPATH' ) || exit;

final class DashboardPage {

	/** Meta the backend writes on every product it pushes. */
	const SKU_META = '_teakdrops_sku';

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		Connection::maybe_refresh();

		echo '<div class="wrap ob-td"><h1>' . esc_html__( 'Teak Drops', 'teak-drops' ) . '</h1>';

		if ( Connection::is_ready() ) {
			self::render_ready();
		} else {
			self::render_setup();
		}

		echo '</div>';
	}

	/* ---------------------------------------------------------------- setup */

	private static function render_setup() {
		$status = Connection::status();
		$conn   = Options::connection();

		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Finish setting up Teak Drops', 'teak-drops' ) . '</h2>';

		if ( Connection::is_clone() ) {
			echo '<p class="ob-td-bad">' . esc_html__( 'This site\'s URL changed since it was connected. Syncing is paused until you confirm on the Connection page.', 'teak-drops' ) . '</p>';
		} elseif ( Connection::STATUS_DISABLED === $status ) {
			echo '<p class="ob-td-bad">' . esc_html__( 'Teak Drops has disabled this store. Contact Teak Drops support.', 'teak-drops' ) . '</p>';
		} elseif ( Connection::STATUS_DISCONNECTED === $status ) {
			echo '<p>' . esc_html__( 'This store is disconnected. Reconnect to resume syncing.', 'teak-drops' ) . '</p>';
		}

		$registered = Connection::STATUS_NONE !== $status;
		$approved   = in_array( $status, array( Connection::STATUS_APPROVED, Connection::STATUS_ACTIVE ), true );
		$keys       = ! empty( $conn['has_keys'] ) || Connection::STATUS_ACTIVE === $status;

		echo '<ol class="ob-td-steps">';
		self::step( $registered, __( 'Register this store with Teak Drops (API Key)', 'teak-drops' ) );
		self::step( $approved, __( 'Approval by Teak Drops', 'teak-drops' ) );
		self::step( $keys, __( 'Grant WooCommerce API access', 'teak-drops' ) );
		self::step( false, __( 'Sync categories, tags and products', 'teak-drops' ) );
		echo '</ol>';

		if ( ! empty( $conn['last_error'] ) ) {
			echo '<p class="ob-td-bad">' . esc_html( (string) $conn['last_error'] ) . '</p>';
		}

		echo '<p><a class="button button-primary" href="' . esc_url( Menu::page_url() ) . '">' . esc_html__( 'Go to Connection', 'teak-drops' ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'Reports and Help work without a connection. Product, category and order sync pages need a connected Teak Drops API Key.', 'teak-drops' ) . '</p>';
		echo '</div>';
	}

	private static function step( bool $done, string $label ) {
		printf(
			'<li class="%1$s"><span class="ob-td-step-mark" aria-hidden="true">%2$s</span> %3$s%4$s</li>',
			$done ? 'is-done' : '',
			$done ? '&#10003;' : '&#9675;',
			esc_html( $label ),
			$done ? ' <span class="screen-reader-text">' . esc_html__( '(done)', 'teak-drops' ) . '</span>' : ''
		);
	}

	/* ---------------------------------------------------------------- ready */

	private static function render_ready() {
		$conn   = Options::connection();
		$whoami = Client::request( 'GET', 'app/woo/whoami', null, array( 'timeout' => 10 ) );
		$api_ok = ! is_wp_error( $whoami );
		$api_er = $api_ok ? '' : $whoami->get_error_message();
		$whoami = $api_ok && is_array( $whoami ) ? $whoami : array();
		$sync   = isset( $whoami['settings']['syncSettings'] ) && is_array( $whoami['settings']['syncSettings'] ) ? $whoami['settings']['syncSettings'] : array();

		$counts   = self::product_counts();
		$total    = array_sum( $counts );
		$pending  = MediaQueue::pending_count();
		$failures = count( MediaQueue::failures( 50 ) );
		$media    = MediaQueue::settings();
		$push_err = isset( $whoami['lastPushError']['message'] ) ? $whoami['lastPushError'] : ( is_array( $conn['last_push_error'] ?? null ) ? $conn['last_push_error'] : null );

		// Attention items first.
		$issues = array();
		if ( ! $api_ok ) {
			$issues[] = $api_er;
		}
		if ( empty( $conn['has_keys'] ) ) {
			$issues[] = __( 'WooCommerce API keys are missing. Teak Drops cannot push products until access is granted again.', 'teak-drops' );
		}
		if ( ! empty( $conn['license']['status'] ) && 'active' !== $conn['license']['status'] ) {
			$issues[] = sprintf( /* translators: %s: license status */ __( 'API Key is %s.', 'teak-drops' ), (string) $conn['license']['status'] );
		}
		if ( $push_err && ! empty( $push_err['message'] ) ) {
			$issues[] = sprintf( /* translators: 1: date, 2: error */ __( 'Last push failed (%1$s): %2$s', 'teak-drops' ), self::when( $push_err['at'] ?? '' ), (string) $push_err['message'] );
		}
		if ( $failures ) {
			$issues[] = sprintf( /* translators: %d: count */ _n( '%d image failed to download.', '%d images failed to download.', $failures, 'teak-drops' ), $failures );
		}
		if ( $media['paused'] && $pending ) {
			$issues[] = __( 'Media sync is paused while products are waiting for images.', 'teak-drops' );
		}
		$imported = isset( $whoami['settings'] ) && is_array( $whoami['settings'] )
			? false === ( $whoami['settings']['needsOnboarding'] ?? true )
			: empty( $conn['needs_onboarding'] );
		if ( 0 === $total && $imported ) {
			$issues[] = __( 'No Teak Drops products in this store yet. Run a full product sync.', 'teak-drops' );
		}

		if ( $issues ) {
			echo '<div class="notice notice-warning inline ob-td-attention"><p><strong>' . esc_html__( 'Needs attention', 'teak-drops' ) . '</strong></p><ul>';
			foreach ( $issues as $issue ) {
				echo '<li>' . esc_html( $issue ) . '</li>';
			}
			echo '</ul></div>';
		}

		if ( ! $imported ) {
			self::render_guide( $sync, false );
		}

		// Stat tiles.
		echo '<div class="ob-td-stats">';
		self::stat( __( 'Teak Drops products', 'teak-drops' ), number_format_i18n( $total ), admin_url( 'edit.php?post_type=product' ) );
		self::stat( __( 'Published', 'teak-drops' ), number_format_i18n( $counts['publish'] ?? 0 ) );
		self::stat( __( 'Draft / discontinued', 'teak-drops' ), number_format_i18n( ( $counts['draft'] ?? 0 ) + ( $counts['pending'] ?? 0 ) + ( $counts['private'] ?? 0 ) ) );
		self::stat( __( 'Waiting for images', 'teak-drops' ), number_format_i18n( $pending ), Menu::page_url( ProductsPage::SLUG ) );
		echo '</div>';

		// Connection + sync summary.
		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Status', 'teak-drops' ) . '</h2>';
		echo '<table class="widefat striped ob-td-table"><tbody>';
		self::row( __( 'Connection', 'teak-drops' ), '<span class="ob-td-status ob-td-status--active">' . esc_html__( 'Active', 'teak-drops' ) . '</span>' );
		if ( ! empty( $conn['license'] ) && is_array( $conn['license'] ) ) {
			$active = 'active' === ( $conn['license']['status'] ?? '' );
			self::row(
				__( 'API Key', 'teak-drops' ),
				'<code>TDWC-…-' . esc_html( (string) ( $conn['license']['last4'] ?? '' ) ) . '</code> ' .
				( $active ? '<span class="ob-td-ok">' . esc_html__( 'Active', 'teak-drops' ) . '</span>' : '<span class="ob-td-bad">' . esc_html( ucfirst( (string) $conn['license']['status'] ) ) . '</span>' )
			);
		}
		self::row( __( 'Last successful push', 'teak-drops' ), esc_html( self::when( $whoami['lastPushOkAt'] ?? ( $conn['last_push_ok_at'] ?? '' ) ) ) );
		self::row( __( 'Last manual sync', 'teak-drops' ), esc_html( self::when( $sync['lastManualFullProductSync'] ?? '' ) ) );
		self::row( __( 'Last nightly sync', 'teak-drops' ), esc_html( self::when( $sync['lastCronFullProductSync'] ?? '' ) ) );
		$sync_mode = $sync['product']['syncProducts'] ?? 'all';
		$mode      = 'select' === $sync_mode
			? __( 'Only selected products', 'teak-drops' )
			: ( 'category' === $sync_mode ? __( 'Only selected categories', 'teak-drops' ) : __( 'All Teak Drops products', 'teak-drops' ) );
		self::row( __( 'Products synced', 'teak-drops' ), esc_html( $mode ) );
		self::row( __( 'Media sync', 'teak-drops' ), $media['paused'] ? '<span class="ob-td-bad">' . esc_html__( 'Paused', 'teak-drops' ) . '</span>' : esc_html__( 'Running', 'teak-drops' ) );
		echo '</tbody></table></div>';

		// Quick links.
		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Quick links', 'teak-drops' ) . '</h2><div class="ob-td-actions ob-td-quick">';
		$links = array(
			ProductsPage::SLUG                   => __( 'Product settings', 'teak-drops' ),
			ProductsListPage::SLUG               => __( 'Products to Sync', 'teak-drops' ),
			TaxonomySyncPage::CATEGORIES         => __( 'Sync Categories', 'teak-drops' ),
			TaxonomySyncPage::TAGS               => __( 'Sync Tags', 'teak-drops' ),
			OrdersPage::SLUG                     => __( 'Orders', 'teak-drops' ),
			ReportsPage::SLUG                    => __( 'Reports', 'teak-drops' ),
			HelpPage::SLUG                       => __( 'Help', 'teak-drops' ),
			Connection::ADMIN_PAGE               => __( 'Connection', 'teak-drops' ),
		);
		foreach ( $links as $slug => $label ) {
			echo '<a class="button" href="' . esc_url( Menu::page_url( $slug ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</div></div>';
	}

	/**
	 * Post-connect setup guide (Shopify utils/onboarding.ts, Woo map keys).
	 * Steps run in order; the backend flips needsOnboarding after the first full product sync.
	 * Swatches + template steps arrive with the storefront phase.
	 */
	private static function render_guide( array $sync, bool $imported ) {
		$categories = $imported || ! empty( $sync['indoCategory2WooCategoryMap'] );
		$tags       = $imported || ! empty( $sync['indoCollection2WooTagMap'] );
		$details    = $imported || ! empty( $sync['product'] );

		$steps = array(
			array( $categories, __( 'Sync categories', 'teak-drops' ), __( 'Creates the Teak Drops product categories.', 'teak-drops' ), TaxonomySyncPage::CATEGORIES ),
			array( $tags, __( 'Sync tags', 'teak-drops' ), __( 'Teak Drops collections become product tags.', 'teak-drops' ), TaxonomySyncPage::TAGS ),
			array( $details, __( 'Choose product settings', 'teak-drops' ), __( 'Pick which fields stay synced and how product details are shown, then save.', 'teak-drops' ), ProductsPage::SLUG ),
			array( $imported, __( 'Run the first product sync', 'teak-drops' ), __( 'Imports the catalog. The nightly sync starts after this.', 'teak-drops' ), ProductsPage::SLUG ),
		);

		$done = count( array_filter( array_column( $steps, 0 ) ) );
		echo '<div class="ob-td-card ob-td-guide"><h2>' . esc_html__( 'Setup guide', 'teak-drops' ) . '</h2>';
		/* translators: 1: steps done, 2: total steps */
		echo '<p class="description">' . esc_html( sprintf( __( '%1$d of %2$d steps complete', 'teak-drops' ), $done, count( $steps ) ) ) . '</p><ol class="ob-td-steps">';

		$next_found = false;
		foreach ( $steps as list( $is_done, $label, $help, $slug ) ) {
			$is_next = ! $is_done && ! $next_found;
			$locked  = ! $is_done && $next_found;
			if ( $is_next ) {
				$next_found = true;
			}
			printf(
				'<li class="%1$s"><span class="ob-td-step-mark" aria-hidden="true">%2$s</span> <strong>%3$s</strong>%4$s<br /><span class="description">%5$s</span>%6$s</li>',
				esc_attr( $is_done ? 'is-done' : ( $locked ? 'is-locked' : 'is-next' ) ),
				$is_done ? '&#10003;' : '&#9675;',
				esc_html( $label ),
				$is_done ? ' <span class="screen-reader-text">' . esc_html__( '(done)', 'teak-drops' ) . '</span>' : '',
				esc_html( $help ),
				$is_next ? ' <a class="button button-primary button-small" href="' . esc_url( Menu::page_url( $slug ) ) . '">' . esc_html__( 'Start', 'teak-drops' ) . '</a>' : ''
			);
		}
		echo '</ol></div>';
	}

	/** Local Teak Drops product counts keyed by post_status. */
	private static function product_counts(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_status, COUNT(DISTINCT p.ID) AS n
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				 WHERE p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
				 GROUP BY p.post_status",
				self::SKU_META
			)
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->post_status ] = (int) $row->n;
		}
		return $out;
	}

	private static function stat( string $label, string $value, string $url = '' ) {
		echo '<div class="ob-td-stat"><span class="ob-td-stat-value">' . esc_html( $value ) . '</span>';
		echo '<span class="ob-td-stat-label">' . ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) ) . '</span></div>';
	}

	private static function row( string $label, string $html ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . wp_kses_post( $html ) . '</td></tr>';
	}

	private static function when( $value ): string {
		if ( ! $value ) {
			return __( 'Never', 'teak-drops' );
		}
		$ts = is_numeric( $value ) ? (int) $value : strtotime( (string) $value );
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : (string) $value;
	}
}
