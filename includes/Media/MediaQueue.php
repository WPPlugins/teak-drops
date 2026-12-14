<?php
/**
 * Media worker for Teak Drops products.
 *
 * The backend never sends images[].src (Woo would re-download and duplicate
 * them on every update). It writes `_teakdrops_media` (ordered list of
 * {url, alt, role}) and `_teakdrops_media_hash` instead. This worker:
 *
 * - flags a product when its media hash differs from the applied hash,
 * - sideloads through Action Scheduler, a few images per run, skipping runs
 *   while the server load is high,
 * - dedupes on `_teakdrops_source_key` = sha1(url without query), so shared
 *   images (swatches, reused shots) are downloaded once,
 * - limits generated thumbnail sizes for its own imports.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Media;

use Teak_Drops\Connection\Connection;
use ActionScheduler_Store;
use WC_Product;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class MediaQueue {

	const GROUP        = 'teakdrops';
	const RUN          = 'teak_drops_media_run';
	const SWEEP        = 'teak_drops_media_sweep';
	const OPTION       = 'teak_drops_media';
	const META_MEDIA   = '_teakdrops_media';
	const META_HASH    = '_teakdrops_media_hash';
	const META_APPLIED = '_teakdrops_media_applied_hash';
	const META_PENDING = '_teakdrops_media_pending';
	const META_ERRORS  = '_teakdrops_media_errors';
	const SOURCE_KEY   = '_teakdrops_source_key';
	const MAX_ATTEMPTS = 3;

	/** True while this class is sideloading, so the size filter only touches our imports. */
	private static $importing = false;

	/** @var array<string,int> source key → attachment id */
	private static $cache = array();

	public static function init() {
		add_action( 'woocommerce_rest_insert_product_object', array( __CLASS__, 'on_rest_insert' ), 20, 3 );
		add_action( self::RUN, array( __CLASS__, 'run' ) );
		add_action( self::SWEEP, array( __CLASS__, 'sweep' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'ensure_sweep' ) );
		add_filter( 'intermediate_image_sizes_advanced', array( __CLASS__, 'limit_sizes' ) );
	}

	/* ---------------------------------------------------------------- settings */

	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'paused'      => false,
				'batch_size'  => 5,   // Images downloaded per run.
				'interval'    => 60,  // Seconds between runs while work remains.
				'max_load'    => 0,   // 1-minute load average ceiling; 0 = auto.
				'limit_sizes' => true,
			)
		);
	}

	public static function update_settings( array $changes ) {
		$next = array_merge( self::settings(), $changes );
		$next['batch_size'] = max( 1, min( 50, (int) $next['batch_size'] ) );
		$next['interval']   = max( 15, min( 3600, (int) $next['interval'] ) );
		$next['max_load']   = max( 0, (float) $next['max_load'] );
		$next['paused']     = (bool) $next['paused'];
		update_option( self::OPTION, $next, false );
		if ( ! $next['paused'] ) {
			self::schedule_now();
		}
	}

	/* ---------------------------------------------------------------- scheduling */

	/** Called from REST insert + the backend's signed "process now" ping. */
	public static function schedule_now() {
		if ( ! function_exists( 'as_enqueue_async_action' ) || self::settings()['paused'] ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::RUN, array(), self::GROUP ) ) {
			as_enqueue_async_action( self::RUN, array(), self::GROUP, true );
		}
	}

	/**
	 * Called from inside run(), where the current RUN is in-progress, and
	 * as_has_scheduled_action() counts in-progress actions. Check pending only.
	 */
	private static function schedule_later( int $seconds ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$queued = as_get_scheduled_actions(
			array(
				'hook'     => self::RUN,
				'group'    => self::GROUP,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		if ( empty( $queued ) ) {
			// No $unique flag: AS's unique check also matches the in-progress RUN.
			as_schedule_single_action( time() + $seconds, self::RUN, array(), self::GROUP );
		}
	}

	/** Safety net in case a ping and the follow-up schedule were both lost. */
	public static function ensure_sweep() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::SWEEP, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 300, 15 * MINUTE_IN_SECONDS, self::SWEEP, array(), self::GROUP, true );
		}
	}

	public static function sweep() {
		if ( self::pending_count() > 0 ) {
			self::schedule_now();
		}
	}

	public static function unschedule_all() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::RUN, array(), self::GROUP );
			as_unschedule_all_actions( self::SWEEP, array(), self::GROUP );
		}
	}

	/* ---------------------------------------------------------------- hooks */

	/**
	 * After the backend creates/updates a product over REST: flag it when its
	 * media changed.
	 *
	 * @param WC_Product $product
	 */
	public static function on_rest_insert( $product, $request = null, $creating = false ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$hash = (string) $product->get_meta( self::META_HASH );
		if ( '' === $hash || $hash === (string) $product->get_meta( self::META_APPLIED ) ) {
			return;
		}
		update_post_meta( $product->get_id(), self::META_PENDING, 1 );
		self::schedule_now();
	}

	public static function limit_sizes( $sizes ) {
		if ( ! self::$importing || ! self::settings()['limit_sizes'] ) {
			return $sizes;
		}
		$keep = apply_filters(
			'teak_drops_media_image_sizes',
			array( 'thumbnail', 'woocommerce_thumbnail', 'woocommerce_single', 'woocommerce_gallery_thumbnail' )
		);
		return array_intersect_key( $sizes, array_flip( (array) $keep ) );
	}

	/* ---------------------------------------------------------------- worker */

	public static function run() {
		$settings = self::settings();
		if ( $settings['paused'] || Connection::is_clone() ) {
			return;
		}
		if ( self::overloaded( (float) $settings['max_load'] ) ) {
			self::schedule_later( 120 );
			return;
		}

		// Two overlapping runners (WP-Cron + async request, or a raised AS
		// concurrency) would both sideload the same URL before either records it.
		if ( ! self::acquire_lock() ) {
			self::schedule_later( (int) $settings['interval'] );
			return;
		}
		try {
			$budget = (int) $settings['batch_size'];
			foreach ( self::pending_ids( 10 ) as $product_id ) {
				$budget = self::process_product( (int) $product_id, $budget );
				if ( $budget <= 0 ) {
					break;
				}
			}
		} finally {
			self::release_lock();
		}

		if ( self::pending_count() > 0 ) {
			self::schedule_later( (int) $settings['interval'] );
		}
	}

	const LOCK     = 'teak_drops_media_lock';
	const LOCK_TTL = 600; // Longer than any sane run; a crashed run frees itself.

	/** Atomic: add_option() fails if the row exists. Stale locks are taken over. */
	private static function acquire_lock(): bool {
		if ( add_option( self::LOCK, time(), '', false ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK, 0 );
		if ( $since && time() - $since < self::LOCK_TTL ) {
			return false;
		}
		delete_option( self::LOCK );
		return add_option( self::LOCK, time(), '', false );
	}

	private static function release_lock() {
		delete_option( self::LOCK );
	}

	private static function overloaded( float $max ): bool {
		if ( ! function_exists( 'sys_getloadavg' ) ) {
			return false;
		}
		$load = sys_getloadavg();
		if ( ! is_array( $load ) || ! isset( $load[0] ) ) {
			return false;
		}
		if ( $max <= 0 ) {
			$max = 2.0 * self::cpu_count();
		}
		return (float) apply_filters( 'teak_drops_media_load', $load[0] ) > $max;
	}

	private static function cpu_count(): int {
		$cpus = get_transient( 'teak_drops_cpu_count' );
		if ( false === $cpus ) {
			$cpus = 2;
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable on many hosts.
			$info = @file_get_contents( '/proc/cpuinfo' );
			if ( is_string( $info ) && preg_match_all( '/^processor\s*:/m', $info, $m ) ) {
				$cpus = max( 1, count( $m[0] ) );
			}
			set_transient( 'teak_drops_cpu_count', $cpus, DAY_IN_SECONDS );
		}
		return (int) $cpus;
	}

	/**
	 * Resolve one product's media. Returns the remaining download budget.
	 */
	private static function process_product( int $product_id, int $budget ): int {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			delete_post_meta( $product_id, self::META_PENDING );
			return $budget;
		}

		$hash  = (string) $product->get_meta( self::META_HASH );
		$media = json_decode( (string) $product->get_meta( self::META_MEDIA ), true );
		if ( ! is_array( $media ) ) {
			$media = array();
		}
		$errors = get_post_meta( $product_id, self::META_ERRORS, true );
		$errors = is_array( $errors ) ? $errors : array();

		$resolved   = array();
		$incomplete = false;
		foreach ( $media as $item ) {
			$url = isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '';
			if ( '' === $url ) {
				continue;
			}
			$key = self::source_key( $url );
			$id  = self::find_attachment( $key );

			if ( ! $id ) {
				if ( isset( $errors[ $key ] ) && (int) $errors[ $key ]['attempts'] >= self::MAX_ATTEMPTS ) {
					continue; // Given up; listed in the admin panel with a retry button.
				}
				if ( $budget <= 0 ) {
					$incomplete = true;
					break;
				}
				--$budget;
				$id = self::sideload( $url, $product_id, isset( $item['alt'] ) ? (string) $item['alt'] : '', $key );
				if ( is_wp_error( $id ) ) {
					$errors[ $key ] = array(
						'url'      => $url,
						'message'  => $id->get_error_message(),
						'attempts' => ( isset( $errors[ $key ] ) ? (int) $errors[ $key ]['attempts'] : 0 ) + 1,
						'at'       => time(),
					);
					if ( $errors[ $key ]['attempts'] < self::MAX_ATTEMPTS ) {
						$incomplete = true; // Try again next run.
					}
					continue;
				}
			}
			unset( $errors[ $key ] );
			$resolved[] = array(
				'id'   => (int) $id,
				'role' => isset( $item['role'] ) ? (string) $item['role'] : 'gallery',
			);
		}

		if ( $errors ) {
			update_post_meta( $product_id, self::META_ERRORS, $errors );
		} else {
			delete_post_meta( $product_id, self::META_ERRORS );
		}

		if ( $incomplete ) {
			return 0;
		}

		self::apply( $product, $resolved );
		$product->update_meta_data( self::META_APPLIED, $hash );
		$product->save();
		delete_post_meta( $product_id, self::META_PENDING );
		return $budget;
	}

	/** Featured + gallery. Merchant-added gallery images (no source key) are kept after ours. */
	private static function apply( WC_Product $product, array $resolved ) {
		$featured = 0;
		$gallery  = array();
		foreach ( $resolved as $r ) {
			if ( ! $featured && 'featured' === $r['role'] ) {
				$featured = $r['id'];
			} elseif ( 0 !== strpos( $r['role'], 'variation:' ) ) {
				$gallery[] = $r['id'];
			}
		}
		if ( ! $featured && $gallery ) {
			$featured = array_shift( $gallery );
		}

		$theirs = array_filter(
			$product->get_gallery_image_ids(),
			static function ( $id ) {
				return '' === (string) get_post_meta( $id, self::SOURCE_KEY, true );
			}
		);

		if ( $featured ) {
			$product->set_image_id( $featured );
		}
		$product->set_gallery_image_ids( array_values( array_unique( array_merge( array_diff( $gallery, array( $featured ) ), $theirs ) ) ) );
	}

	public static function source_key( string $url ): string {
		$clean = strtok( $url, '?#' );
		return sha1( strtolower( (string) $clean ) );
	}

	private static function find_attachment( string $key ): int {
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$ids = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'meta_key'         => self::SOURCE_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'           => 'ids',
				'posts_per_page'   => 1,
				'no_found_rows'    => true,
			)
		);
		$id = $ids ? (int) $ids[0] : 0;
		if ( $id ) {
			self::$cache[ $key ] = $id;
		}
		return $id;
	}

	/** @return int|WP_Error */
	private static function sideload( string $url, int $product_id, string $alt, string $key ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $name ) ) {
			$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $tmp ) : '';
			$ext  = array(
				'image/jpeg' => 'jpg',
				'image/png'  => 'png',
				'image/gif'  => 'gif',
				'image/webp' => 'webp',
				'image/avif' => 'avif',
			);
			if ( ! isset( $ext[ $mime ] ) ) {
				wp_delete_file( $tmp );
				return new WP_Error( 'not_an_image', __( 'Downloaded file is not an image.', 'teak-drops' ) );
			}
			$name = ( $name ? $name : 'teakdrops-' . substr( $key, 0, 8 ) ) . '.' . $ext[ $mime ];
		}

		self::$importing = true;
		$id              = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			$product_id,
			$alt ? $alt : null
		);
		self::$importing = false;

		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return $id;
		}

		update_post_meta( $id, self::SOURCE_KEY, $key );
		update_post_meta( $id, '_teakdrops_source_url', $url );
		if ( $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		self::$cache[ $key ] = (int) $id;
		return (int) $id;
	}

	/* ---------------------------------------------------------------- admin data */

	private static function pending_ids( int $limit ): array {
		return get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'meta_key'       => self::META_PENDING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'         => 'ids',
				'posts_per_page' => $limit,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
	}

	public static function pending_count(): int {
		$q = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'meta_key'       => self::META_PENDING, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		return (int) $q->found_posts;
	}

	/** Products with at least one URL that hit MAX_ATTEMPTS. */
	public static function failures( int $limit = 20 ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'meta_key'       => self::META_ERRORS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'         => 'ids',
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$errors = get_post_meta( $id, self::META_ERRORS, true );
			foreach ( is_array( $errors ) ? $errors : array() as $err ) {
				$out[] = array(
					'product_id' => (int) $id,
					'url'        => (string) $err['url'],
					'message'    => (string) $err['message'],
					'attempts'   => (int) $err['attempts'],
				);
			}
		}
		return $out;
	}

	/** Clear failure counters and re-queue those products. */
	public static function retry_failures(): int {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'meta_key'       => self::META_ERRORS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			delete_post_meta( $id, self::META_ERRORS );
			update_post_meta( $id, self::META_PENDING, 1 );
		}
		self::schedule_now();
		return count( $ids );
	}
}
