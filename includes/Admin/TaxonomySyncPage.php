<?php
/**
 * Teak Drops → Sync Categories / Sync Tags.
 *
 * The backend pushes Indo categories to product_cat and Indo collections to
 * product_tag; this page only stores field toggles and triggers the push.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Admin;

use Teak_Drops\Api\Client;

defined( 'ABSPATH' ) || exit;

final class TaxonomySyncPage {

	const CATEGORIES = 'teak-drops-sync-categories';
	const TAGS       = 'teak-drops-sync-tags';

	/** Action Scheduler hook/group for background syncs. */
	const JOB_HOOK  = 'teak_drops_tax_sync_run';
	const JOB_GROUP = 'teakdrops';
	/** A job marked running longer than this is treated as dead. */
	const JOB_STALE = 15 * MINUTE_IN_SECONDS;

	/** Page config keyed by slug. */
	private static function types(): array {
		return array(
			self::CATEGORIES => array(
				'title'    => __( 'Sync Categories', 'teak-drops' ),
				'group'    => 'category',
				'endpoint' => 'app/sync/categories',
				'map'      => 'indoCategory2WooCategoryMap',
				'fields'   => array(
					'name'        => __( 'Name', 'teak-drops' ),
					'description' => __( 'Description', 'teak-drops' ),
					'image_url'   => __( 'Image (on create only)', 'teak-drops' ),
				),
			),
			self::TAGS       => array(
				'title'    => __( 'Sync Tags', 'teak-drops' ),
				'group'    => 'collection',
				'endpoint' => 'app/sync/collections',
				'map'      => 'indoCollection2WooTagMap',
				'fields'   => array(
					'name'        => __( 'Name', 'teak-drops' ),
					'description' => __( 'Description', 'teak-drops' ),
				),
			),
		);
	}

	public static function init() {
		add_action( 'admin_post_teak_drops_tax_sync', array( __CLASS__, 'handle_sync' ) );
		add_action( 'admin_post_teak_drops_tax_settings', array( __CLASS__, 'handle_settings' ) );
	}

	/**
	 * Registered on every request (not just admin): Action Scheduler may run
	 * the job from WP-Cron, where is_admin() is false.
	 */
	public static function register_worker() {
		add_action( self::JOB_HOOK, array( __CLASS__, 'run_job' ), 10, 1 );
	}

	private static function job_key( string $slug ): string {
		return 'teak_drops_tax_job_' . $slug;
	}

	/** Start time of a running job, or 0. */
	private static function running_since( string $slug ): int {
		$started = (int) get_transient( self::job_key( $slug ) );
		return ( $started && time() - $started < self::JOB_STALE ) ? $started : 0;
	}

	/** Background worker: the slow backend call, off the admin request. */
	public static function run_job( $slug ) {
		$slug  = sanitize_key( (string) $slug );
		$types = self::types();
		if ( ! isset( $types[ $slug ] ) ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$result = Client::request( 'GET', $types[ $slug ]['endpoint'], null, array( 'timeout' => 540 ) );
		if ( is_wp_error( $result ) ) {
			$result = array( 'error' => $result->get_error_message() );
		}
		set_transient( 'teak_drops_tax_result_' . $slug, $result, DAY_IN_SECONDS );
		delete_transient( self::job_key( $slug ) );
	}

	public static function register( string $parent ) {
		foreach ( self::types() as $slug => $type ) {
			add_submenu_page( $parent, $type['title'], $type['title'], Menu::CAPABILITY, $slug, array( __CLASS__, 'render' ) );
		}
	}

	private static function current(): array {
		$slug  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$types = self::types();
		return isset( $types[ $slug ] ) ? array( $slug, $types[ $slug ] ) : array( self::CATEGORIES, $types[ self::CATEGORIES ] );
	}

	public static function render() {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}
		list( $slug, $type ) = self::current();

		echo '<div class="wrap ob-td"><h1>' . esc_html( $type['title'] ) . '</h1>';

		if ( Menu::render_connect_notice() ) {
			echo '</div>';
			return;
		}

		$whoami   = Client::request( 'GET', 'app/woo/whoami', null, array( 'timeout' => 10 ) );
		$settings = ( ! is_wp_error( $whoami ) && isset( $whoami['settings']['syncSettings'] ) ) ? $whoami['settings']['syncSettings'] : array();
		$toggles  = isset( $settings[ $type['group'] ] ) && is_array( $settings[ $type['group'] ] ) ? $settings[ $type['group'] ] : array();
		$mapped   = isset( $settings[ $type['map'] ] ) && is_array( $settings[ $type['map'] ] ) ? count( $settings[ $type['map'] ] ) : 0;

		$running = self::running_since( $slug );
		$last    = $running ? false : get_transient( 'teak_drops_tax_result_' . $slug );
		if ( $running ) {
			printf(
				'<div class="notice notice-info" data-ob-td-reload="10000"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: human time diff */
						__( 'Sync running in the background (started %s ago). This page refreshes until it finishes.', 'teak-drops' ),
						human_time_diff( $running )
					)
				)
			);
		} elseif ( is_array( $last ) && isset( $last['error'] ) ) {
			delete_transient( 'teak_drops_tax_result_' . $slug );
			echo '<div class="notice notice-error"><p>' . esc_html( (string) $last['error'] ) . '</p></div>';
		} elseif ( is_array( $last ) ) {
			delete_transient( 'teak_drops_tax_result_' . $slug );
			printf(
				'<div class="notice notice-%1$s"><p>%2$s</p></div>',
				esc_attr( empty( $last['failed'] ) ? 'success' : 'warning' ),
				esc_html(
					sprintf(
						/* translators: 1: created, 2: updated, 3: failed, 4: total */
						__( 'Sync finished: %1$d created, %2$d updated, %3$d failed (%4$d total).', 'teak-drops' ),
						(int) ( $last['created'] ?? 0 ),
						(int) ( $last['updated'] ?? 0 ),
						(int) ( $last['failed'] ?? 0 ),
						(int) ( $last['total'] ?? 0 )
					)
				)
			);
			if ( ! empty( $last['errors'] ) ) {
				echo '<ul class="ob-td-errors">';
				foreach ( array_slice( $last['errors'], 0, 20 ) as $err ) {
					echo '<li>' . esc_html( ( $err['name'] ?? '' ) . ': ' . ( $err['message'] ?? '' ) ) . '</li>';
				}
				echo '</ul>';
			}
		}

		if ( is_wp_error( $whoami ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $whoami->get_error_message() ) . '</p></div>';
		}

		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Sync now', 'teak-drops' ) . '</h2>';
		/* translators: %d: number of mapped terms */
		echo '<p>' . esc_html( sprintf( __( '%d terms linked to Teak Drops.', 'teak-drops' ), $mapped ) ) . '</p>';
		self::form_open( 'tax_sync', $slug );
		submit_button( __( 'Sync all', 'teak-drops' ), 'primary', 'submit', false, $running ? array( 'disabled' => 'disabled' ) : null );
		echo '</form></div>';

		echo '<div class="ob-td-card"><h2>' . esc_html__( 'Fields to sync', 'teak-drops' ) . '</h2>';
		self::form_open( 'tax_settings', $slug );
		foreach ( $type['fields'] as $key => $label ) {
			$on = ! isset( $toggles[ $key ] ) || false !== $toggles[ $key ];
			printf(
				'<p><label><input type="checkbox" name="fields[%1$s]" value="1" %2$s /> %3$s</label></p>',
				esc_attr( $key ),
				checked( $on, true, false ),
				esc_html( $label )
			);
		}
		submit_button( __( 'Save', 'teak-drops' ), 'secondary', 'submit', false );
		echo '</form></div></div>';
	}

	public static function handle_sync() {
		list( $slug ) = self::guard( 'tax_sync' );

		if ( self::running_since( $slug ) ) {
			Notices::flash( __( 'A sync is already running.', 'teak-drops' ), 'warning' );
			self::back( $slug );
		}

		delete_transient( 'teak_drops_tax_result_' . $slug );
		set_transient( self::job_key( $slug ), time(), self::JOB_STALE );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::JOB_HOOK, array( $slug ), self::JOB_GROUP, true );
			Notices::flash( __( 'Sync started in the background.', 'teak-drops' ) );
			self::back( $slug );
		}

		// No Action Scheduler: release the browser first, then keep working.
		ignore_user_abort( true );
		wp_safe_redirect( Menu::page_url( $slug ) );
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		self::run_job( $slug );
		exit;
	}

	public static function handle_settings() {
		list( $slug, $type ) = self::guard( 'tax_settings' );
		$posted              = isset( $_POST['fields'] ) && is_array( $_POST['fields'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['fields'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$values              = array();
		foreach ( array_keys( $type['fields'] ) as $key ) {
			$values[ $key ] = isset( $posted[ $key ] );
		}
		$result = Client::request( 'POST', 'app/sync/settings', array( $type['group'] => $values ) );
		if ( is_wp_error( $result ) ) {
			Notices::flash( $result->get_error_message(), 'error' );
		} else {
			Notices::flash( __( 'Settings saved.', 'teak-drops' ) );
		}
		self::back( $slug );
	}

	private static function guard( string $action ): array {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'teak-drops' ), 403 );
		}
		check_admin_referer( 'teak_drops_' . $action );
		$slug  = isset( $_POST['td_page'] ) ? sanitize_key( wp_unslash( $_POST['td_page'] ) ) : '';
		$types = self::types();
		if ( ! isset( $types[ $slug ] ) ) {
			wp_die( esc_html__( 'Unknown sync page.', 'teak-drops' ), 400 );
		}
		return array( $slug, $types[ $slug ] );
	}

	private static function back( string $slug ) {
		wp_safe_redirect( Menu::page_url( $slug ) );
		exit;
	}

	private static function form_open( string $action, string $slug ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'teak_drops_' . $action ) . '" />';
		echo '<input type="hidden" name="td_page" value="' . esc_attr( $slug ) . '" />';
		wp_nonce_field( 'teak_drops_' . $action );
	}
}
