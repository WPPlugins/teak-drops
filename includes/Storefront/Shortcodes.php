<?php
/**
 * Shortcodes for classic themes and page builders, using the same renderer as the blocks.
 *
 *   [teakdrops_specs heading="Specifications" show_image="1" product_id="123"]
 *   [teakdrops_details] renders every section in the same order as the block pattern.
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Storefront;

defined( 'ABSPATH' ) || exit;

final class Shortcodes {

	/** Order used by [teakdrops_details]. Availability is left out: it belongs by the add-to-cart button. */
	const ALL = array( 'specs', 'technical', 'materials', 'features' );

	public static function init() {
		foreach ( array_keys( Details::sections() ) as $name ) {
			add_shortcode(
				'teakdrops_' . $name,
				static function ( $atts ) use ( $name ) {
					return Details::render( $name, self::atts( $name, $atts ) );
				}
			);
		}
		add_shortcode( 'teakdrops_details', array( __CLASS__, 'details' ) );
	}

	public static function details( $atts ): string {
		$atts = is_array( $atts ) ? $atts : array();
		$html = '';
		foreach ( self::ALL as $name ) {
			$html .= Details::render( $name, self::atts( $name, $atts ) );
		}
		return $html;
	}

	/** Defaults from the schema; shortcode_atts drops anything unknown. */
	private static function atts( string $name, $atts ): array {
		$defaults = array( 'product_id' => 0 );
		foreach ( Details::sections()[ $name ]['settings'] as $key => list( , $default ) ) {
			$defaults[ $key ] = $default;
		}
		return shortcode_atts( $defaults, is_array( $atts ) ? $atts : array(), 'teakdrops_' . $name );
	}
}
