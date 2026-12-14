<?php
/**
 * Copies the backend's `_teakdrops_wholesale` meta into WooCommerce's core
 * Cost of Goods field, only when the merchant has that feature turned on.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Products;

use Automattic\WooCommerce\Utilities\FeaturesUtil;
use WC_Product;

defined( 'ABSPATH' ) || exit;

final class Cogs {

	const META = '_teakdrops_wholesale';

	public static function init() {
		add_action( 'woocommerce_rest_insert_product_object', array( __CLASS__, 'sync' ), 30 );
		add_action( 'woocommerce_rest_insert_product_variation_object', array( __CLASS__, 'sync' ), 30 );
	}

	public static function enabled(): bool {
		return class_exists( FeaturesUtil::class )
			&& method_exists( WC_Product::class, 'set_cogs_value' )
			&& FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' );
	}

	/** @param WC_Product $product */
	public static function sync( $product ) {
		if ( ! $product instanceof WC_Product || ! self::enabled() ) {
			return;
		}
		$raw = (string) $product->get_meta( self::META );
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return;
		}
		$value = round( (float) $raw, 2 );
		if ( null !== $product->get_cogs_value() && abs( (float) $product->get_cogs_value() - $value ) < 0.005 ) {
			return;
		}
		$product->set_cogs_value( $value );
		$product->save();
	}
}
