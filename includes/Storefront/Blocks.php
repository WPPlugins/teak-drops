<?php
/**
 * Dynamic blocks for the product details sections, plus a pattern holding all five.
 *
 * Server-rendered (no build step): the editor script registers each block's edit
 * UI with ServerSideRender and inspector controls built from Details::sections().
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Storefront;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	const EDITOR_SCRIPT = 'ob-td-blocks-editor';
	const CATEGORY      = 'teakdrops';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
	}

	public static function register() {
		$sections = Details::sections();

		wp_register_script(
			self::EDITOR_SCRIPT,
			TEAK_DROPS_URL . 'assets/js/blocks-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			TEAK_DROPS_VERSION,
			true
		);
		// The editor builds its controls from the same schema the PHP renderer uses.
		$editor = array();
		foreach ( $sections as $name => $section ) {
			$editor[ $name ] = array(
				'title'    => $section['title'],
				'settings' => array_map( static fn( $s ) => array( 'type' => $s[0], 'default' => $s[1] ), $section['settings'] ),
			);
		}
		wp_add_inline_script( self::EDITOR_SCRIPT, 'window.obTdBlocks = ' . wp_json_encode( $editor ) . ';', 'before' );

		foreach ( $sections as $name => $section ) {
			$attributes = array( 'product_id' => array( 'type' => 'integer', 'default' => 0 ) );
			foreach ( $section['settings'] as $key => list( $type, $default ) ) {
				$attributes[ $key ] = array(
					'type'    => 'color' === $type ? 'string' : $type,
					'default' => $default,
				);
			}
			register_block_type(
				'teakdrops/' . $name,
				array(
					'api_version'     => 3,
					'title'           => $section['title'],
					'description'     => $section['desc'],
					'category'        => self::CATEGORY,
					'icon'            => 'products',
					'keywords'        => array( 'teak', 'teakdrops', 'product' ),
					'attributes'      => $attributes,
					'uses_context'    => array( 'postId', 'postType' ),
					'supports'        => array(
						'html'    => false,
						'align'   => array( 'wide', 'full' ),
						'spacing' => array( 'margin' => true, 'padding' => true ),
					),
					'editor_script'   => self::EDITOR_SCRIPT,
					'style'           => Details::STYLE,
					'render_callback' => static function ( $atts, $content, $block ) use ( $name ) {
						return self::render( $name, (array) $atts, $block );
					},
				)
			);
		}

		register_block_pattern(
			'teakdrops/product-details',
			array(
				'title'       => __( 'Teak Drops product details', 'teak-drops' ),
				'description' => __( 'Specs, technical shots, materials and features for a Teak Drops product.', 'teak-drops' ),
				'categories'  => array( 'woo-commerce' ),
				'blockTypes'  => array( 'core/post-content' ),
				'content'     => "<!-- wp:teakdrops/specs /-->\n<!-- wp:teakdrops/technical /-->\n<!-- wp:teakdrops/materials /-->\n<!-- wp:teakdrops/features /-->",
			)
		);
	}

	public static function category( array $categories ): array {
		$categories[] = array(
			'slug'  => self::CATEGORY,
			'title' => __( 'Teak Drops', 'teak-drops' ),
		);
		return $categories;
	}

	private static function render( string $name, array $atts, $block ): string {
		$product_id = 0;
		if ( ! empty( $block->context['postId'] ) && 'product' === ( $block->context['postType'] ?? get_post_type( (int) $block->context['postId'] ) ) ) {
			$product_id = (int) $block->context['postId'];
		}
		if ( ! Details::product( ! empty( $atts['product_id'] ) ? (int) $atts['product_id'] : $product_id ) ) {
			return '';
		}
		$parts = Details::parts( $name, Details::normalize( $name, $atts ) );
		$wrap  = get_block_wrapper_attributes( array_filter( $parts ) );
		return Details::render( $name, $atts, $product_id, $wrap );
	}
}
