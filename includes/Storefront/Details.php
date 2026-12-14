<?php
/**
 * Product details sections (availability, specs, materials, features, technical).
 *
 * One render function per section, shared by the blocks and the shortcodes. The
 * markup is a port of the Shopify teakdrops-pdp app blocks so td-pdp.css applies
 * unchanged. Data comes from the `_teakdrops_details` meta the backend pushes
 * (same JSON shape as the Shopify teakdrops.details metafield).
 *
 * @package Teak_Drops
 */

namespace Teak_Drops\Storefront;

defined( 'ABSPATH' ) || exit;

final class Details {

	const STYLE            = 'ob-td-pdp';
	const FEATURES_SCRIPT  = 'ob-td-features';
	const MATERIALS_SCRIPT = 'ob-td-materials';
	const IMG_SCRIPT       = 'ob-td-img';

	/**
	 * Section => setting => [type, default]. Setting names are used as-is for
	 * block attributes and shortcode attributes. Mirrors the Shopify block schemas.
	 */
	public static function sections(): array {
		return array(
			'availability' => array(
				'title'    => __( 'Teak Drops Availability', 'teak-drops' ),
				'desc'     => __( 'Backorder message for out-of-stock Teak Drops products. Hidden otherwise.', 'teak-drops' ),
				'settings' => array(
					'background' => array( 'color', '#F4F3F1' ),
					'accent'     => array( 'color', '#383633' ),
				),
			),
			'specs'        => array(
				'title'    => __( 'Teak Drops Specs', 'teak-drops' ),
				'desc'     => __( 'Lifestyle text, specification table and spec drawing.', 'teak-drops' ),
				'settings' => array(
					'heading'        => array( 'string', __( 'Specifications', 'teak-drops' ) ),
					'show_lifestyle' => array( 'boolean', true ),
					'show_image'     => array( 'boolean', true ),
					'stripe_1'       => array( 'color', '#F4F3F1' ),
					'stripe_2'       => array( 'color', '#E9E7E4' ),
					'text_color'     => array( 'color', '' ),
					'text_color_2'   => array( 'color', '' ),
				),
			),
			'materials'    => array(
				'title'    => __( 'Teak Drops Materials', 'teak-drops' ),
				'desc'     => __( 'Materials & care for the product.', 'teak-drops' ),
				'settings' => array(
					'heading'            => array( 'string', __( 'Materials & Care', 'teak-drops' ) ),
					'filter_by_variant'  => array( 'boolean', true ),
					'border'             => array( 'color', '#E9E7E4' ),
					'image_border_width' => array( 'integer', 0 ),
					'image_border_color' => array( 'color', '#E9E7E4' ),
				),
			),
			'features'     => array(
				'title'    => __( 'Teak Drops Features', 'teak-drops' ),
				'desc'     => __( 'Product features image slideshow.', 'teak-drops' ),
				'settings' => array(
					'heading'        => array( 'string', __( 'Product Features', 'teak-drops' ) ),
					'subheading'     => array( 'string', __( 'About TeakDrops Furniture', 'teak-drops' ) ),
					'slides_desktop' => array( 'integer', 1 ),
					'dot'            => array( 'color', '#E9E7E4' ),
					'dot_active'     => array( 'color', '#383633' ),
				),
			),
			'technical'    => array(
				'title'    => __( 'Teak Drops Technical', 'teak-drops' ),
				'desc'     => __( 'Technical feature shots, image and text rows.', 'teak-drops' ),
				'settings' => array(
					'alternate' => array( 'boolean', true ),
				),
			),
		);
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
	}

	public static function register_assets() {
		wp_register_style( self::STYLE, TEAK_DROPS_URL . 'assets/css/td-pdp.css', array(), TEAK_DROPS_VERSION );
		wp_register_script( self::FEATURES_SCRIPT, TEAK_DROPS_URL . 'assets/js/td-features.js', array(), TEAK_DROPS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_register_script( self::IMG_SCRIPT, TEAK_DROPS_URL . 'assets/js/td-img.js', array(), TEAK_DROPS_VERSION, array( 'in_footer' => true ) );
		wp_register_script( self::MATERIALS_SCRIPT, TEAK_DROPS_URL . 'assets/js/td-materials.js', array(), TEAK_DROPS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	/**
	 * Fill defaults and coerce types. Unknown keys are dropped.
	 *
	 * @param array $atts Raw block attributes or shortcode attributes.
	 */
	public static function normalize( string $section, array $atts ): array {
		$out = array();
		foreach ( self::sections()[ $section ]['settings'] as $key => list( $type, $default ) ) {
			$value = array_key_exists( $key, $atts ) ? $atts[ $key ] : $default;
			switch ( $type ) {
				case 'boolean':
					$out[ $key ] = is_bool( $value ) ? $value : ! in_array( strtolower( (string) $value ), array( '0', 'false', 'no', 'off', '' ), true );
					break;
				case 'integer':
					$out[ $key ] = (int) $value;
					break;
				case 'color':
					$out[ $key ] = self::color( (string) $value );
					break;
				default:
					$out[ $key ] = (string) $value;
			}
		}
		$out['product_id'] = isset( $atts['product_id'] ) ? absint( $atts['product_id'] ) : 0;
		return $out;
	}

	/** Render one section for a product. Returns '' when there is nothing to show. */
	public static function render( string $section, array $atts, int $product_id = 0, string $wrapper_attributes = '' ): string {
		if ( ! isset( self::sections()[ $section ] ) ) {
			return '';
		}
		$atts    = self::normalize( $section, $atts );
		$product = self::product( $atts['product_id'] ? $atts['product_id'] : $product_id );
		if ( ! $product ) {
			return '';
		}

		wp_enqueue_style( self::STYLE );
		wp_enqueue_script( self::IMG_SCRIPT );
		$method = 'render_' . $section;
		return self::$method( $product, $atts, $wrapper_attributes );
	}

	/* ------------------------------------------------------------- sections */

	private static function render_availability( \WC_Product $product, array $a, string $wrap ): string {
		$message = (string) $product->get_meta( '_teakdrops_availability' );
		if ( '' === trim( $message ) ) {
			return '';
		}
		return sprintf(
			'<p %s>%s</p>',
			self::wrapper( 'availability', $a, $wrap ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wrapper().
			esc_html( $message )
		);
	}

	private static function render_specs( \WC_Product $product, array $a, string $wrap ): string {
		$d         = self::details( $product );
		$specs     = self::list( $d['specs'] ?? null );
		$lifestyle = (string) ( $d['lifestyle'] ?? '' );
		if ( ! $specs && '' === $lifestyle ) {
			return '';
		}
		$image      = isset( $d['spec_image'] ) && is_array( $d['spec_image'] ) ? $d['spec_image'] : array();
		$show_media = $a['show_image'] && ! empty( $image['src'] );

		ob_start();
		echo '<div ' . self::wrapper( 'specs', $a, $wrap ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wrapper().
		echo '<div class="td-row td-row--top' . ( $show_media ? '' : ' td-row--single' ) . '"><div class="td-row__text">';
		if ( $a['show_lifestyle'] && '' !== $lifestyle ) {
			echo '<div class="td-specs__lifestyle">' . wp_kses_post( $lifestyle ) . '</div>';
		}
		if ( $specs ) {
			if ( '' !== $a['heading'] ) {
				echo '<h2 class="td-heading">' . esc_html( $a['heading'] ) . '</h2>';
			}
			echo '<dl class="td-spec-table">';
			foreach ( $specs as $spec ) {
				printf( '<div class="td-spec-table__row"><dt>%s</dt><dd>%s</dd></div>', esc_html( $spec['label'] ?? '' ), esc_html( $spec['value'] ?? '' ) );
			}
			echo '</dl>';
		}
		echo '</div>';
		if ( $show_media ) {
			echo '<div class="td-row__media">' . self::img( $image['src'], $image['srcset'] ?? '', '(min-width: 750px) 50vw, 100vw', $product->get_name(), 1024, 1024 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in img().
		}
		echo '</div></div>';
		return (string) ob_get_clean();
	}

	private static function render_materials( \WC_Product $product, array $a, string $wrap ): string {
		$materials = self::list( self::details( $product )['materials'] ?? null );
		if ( ! $materials ) {
			return '';
		}
		ob_start();
		echo '<div ' . self::wrapper( 'materials', $a, $wrap ) . ( $a['filter_by_variant'] ? ' data-td-materials-filter' : '' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wrapper().
		if ( '' !== $a['heading'] ) {
			echo '<h2 class="td-heading">' . esc_html( $a['heading'] ) . '</h2>';
		}
		echo '<div class="td-materials__list">';
		foreach ( $materials as $m ) {
			printf( '<div class="td-material" data-material-code="%s">', esc_attr( strtoupper( (string) ( $m['code'] ?? '' ) ) ) );
			echo '<div class="td-material__image">';
			if ( ! empty( $m['image'] ) ) {
				echo self::img( $m['image'], '', '', (string) ( $m['name'] ?? '' ), 384, 384 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in img().
			}
			echo '</div><div class="td-material__content">';
			echo '<h3 class="h4">' . esc_html( $m['name'] ?? '' ) . '</h3>';
			if ( ! empty( $m['information'] ) ) {
				echo '<p>' . esc_html( $m['information'] ) . '</p>';
			}
			if ( ! empty( $m['care_html'] ) ) {
				echo '<div class="td-material__care">' . wp_kses_post( $m['care_html'] ) . '</div>';
			}
			$attributes = self::list( $m['attributes'] ?? null );
			if ( $attributes ) {
				echo '<ul class="td-material__attributes">';
				foreach ( $attributes as $attr ) {
					printf( '<li><strong>%s:</strong> <span>%s</span></li>', esc_html( $attr['name'] ?? '' ), esc_html( $attr['description'] ?? '' ) );
				}
				echo '</ul>';
			}
			echo '</div></div>';
		}
		echo '</div>';

		if ( $a['filter_by_variant'] ) {
			// Woo option inputs carry term slugs; the filter needs the names, which end in the material code.
			echo '<div hidden data-td-term-names="' . esc_attr( (string) wp_json_encode( self::term_names( $product ) ) ) . '"></div>';
			wp_enqueue_script( self::MATERIALS_SCRIPT );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	private static function render_features( \WC_Product $product, array $a, string $wrap ): string {
		$features = self::details( $product )['features'] ?? array();
		$images   = array_values( array_filter( self::list( $features['images'] ?? null ), static fn( $i ) => ! empty( $i['src'] ) ) );
		if ( ! $images ) {
			return '';
		}
		$per_view = max( 1, min( 3, $a['slides_desktop'] ) );
		$sizes    = '(min-width: 750px) ' . (int) floor( 100 / $per_view ) . 'vw, 100vw';

		ob_start();
		echo '<div ' . self::wrapper( 'features', $a, $wrap ) . ' data-td-features>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wrapper().
		if ( '' !== $a['heading'] ) {
			echo '<h2 class="td-heading">' . esc_html( $a['heading'] ) . '</h2>';
		}
		if ( '' !== $a['subheading'] ) {
			echo '<p class="td-features__sub">' . esc_html( $a['subheading'] ) . '</p>';
		}
		printf( '<div class="td-features__track" style="--td-slides: %d;" tabindex="0" aria-label="%s">', (int) $per_view, esc_attr( $a['heading'] ) );
		foreach ( $images as $i => $image ) {
			echo '<div class="td-features__slide">' . self::img( $image['src'], $image['srcset'] ?? '', $sizes, $product->get_name() . ' ' . ( $i + 1 ), 1024, 1024 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in img().
		}
		echo '</div>';
		if ( count( $images ) > 1 ) {
			echo '<div class="td-features__dots" data-td-features-dots></div>';
			wp_enqueue_script( self::FEATURES_SCRIPT );
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	private static function render_technical( \WC_Product $product, array $a, string $wrap ): string {
		$shots = self::list( self::details( $product )['technical'] ?? null );
		if ( ! $shots ) {
			return '';
		}
		ob_start();
		echo '<div ' . self::wrapper( 'technical', $a, $wrap ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wrapper().
		foreach ( array_values( $shots ) as $index => $shot ) {
			// Same as the BigCommerce template: even rows (0-based) put the image on the right on desktop.
			$right = $a['alternate'] && 0 === $index % 2;
			echo '<div class="td-row' . ( $right ? ' td-row--media-right' : '' ) . '">';
			if ( ! empty( $shot['image']['src'] ) ) {
				echo '<div class="td-row__media">' . self::img( $shot['image']['src'], $shot['image']['srcset'] ?? '', '(min-width: 750px) 50vw, 100vw', $product->get_name(), 1024, 1024 ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in img().
			}
			echo '<div class="td-row__text">';
			if ( ! empty( $shot['title'] ) ) {
				echo '<h2>' . esc_html( $shot['title'] ) . '</h2>';
			}
			if ( ! empty( $shot['description'] ) ) {
				echo '<p>' . esc_html( $shot['description'] ) . '</p>';
			}
			echo '</div></div>';
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	/* -------------------------------------------------------------- helpers */

	/**
	 * Explicit id → global product → queried post. In the editor preview (REST
	 * block renderer) without a product, the newest Teak Drops product stands in
	 * so the template editor isn't empty.
	 */
	public static function product( int $product_id = 0 ) {
		if ( $product_id ) {
			$product = wc_get_product( $product_id );
			return $product instanceof \WC_Product ? $product : null;
		}
		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}
		$queried = get_queried_object_id();
		if ( $queried && 'product' === get_post_type( $queried ) ) {
			return wc_get_product( $queried ) ?: null;
		}
		if ( wp_is_serving_rest_request() ) {
			$ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_teakdrops_details', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- editor preview only.
					'meta_compare'   => '!=',
					'meta_value'     => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- editor preview only.
				)
			);
			return $ids ? ( wc_get_product( $ids[0] ) ?: null ) : null;
		}
		return null;
	}

	/** Decoded `_teakdrops_details`, cached per product for the request. */
	public static function details( \WC_Product $product ): array {
		static $cache = array();
		$id = $product->get_id();
		if ( ! isset( $cache[ $id ] ) ) {
			$decoded      = json_decode( (string) $product->get_meta( '_teakdrops_details' ), true );
			$cache[ $id ] = is_array( $decoded ) ? $decoded : array();
		}
		return $cache[ $id ];
	}

	/** Term slug => name for the product's taxonomy attributes, so the JS can read material codes. */
	private static function term_names( \WC_Product $product ): array {
		$map = array();
		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute || ! $attribute->is_taxonomy() ) {
				continue;
			}
			foreach ( $attribute->get_terms() ?: array() as $term ) {
				$map[ $term->slug ] = $term->name;
			}
		}
		return $map;
	}

	/** Indo sends some lists as objects keyed by index. Keep array entries only. */
	private static function list( $value ): array {
		return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
	}

	/** Lazy image; assets/js/td-img.js fades it in once loaded (visible without JS). */
	private static function img( string $src, string $srcset, string $sizes, string $alt, int $w, int $h ): string {
		return sprintf(
			'<img class="td-img" src="%s"%s alt="%s" width="%d" height="%d" loading="lazy" decoding="async" />',
			esc_url( $src ),
			'' !== $srcset ? sprintf( ' srcset="%s" sizes="%s"', esc_attr( $srcset ), esc_attr( $sizes ) ) : '',
			esc_attr( $alt ),
			$w,
			$h
		);
	}

	/**
	 * Wrapper attributes for a section. Blocks pass get_block_wrapper_attributes()
	 * output (already built from parts()); shortcodes get the plain class + style.
	 */
	private static function wrapper( string $section, array $a, string $wrap ): string {
		if ( '' !== $wrap ) {
			return $wrap;
		}
		$parts = self::parts( $section, $a );
		return 'class="' . esc_attr( $parts['class'] ) . '"' . ( '' !== $parts['style'] ? ' style="' . esc_attr( $parts['style'] ) . '"' : '' );
	}

	/**
	 * Class + inline custom properties (the Shopify block colour settings).
	 *
	 * @param array $a Normalized settings.
	 */
	public static function parts( string $section, array $a ): array {
		$vars = array();
		switch ( $section ) {
			case 'availability':
				$vars = array( '--td-stripe-1' => $a['background'], '--td-accent' => $a['accent'] );
				break;
			case 'specs':
				$vars = array( '--td-stripe-1' => $a['stripe_1'], '--td-stripe-2' => $a['stripe_2'], '--td-spec-text' => $a['text_color'], '--td-spec-text-2' => $a['text_color_2'] );
				break;
			case 'materials':
				$width = max( 0, min( 10, $a['image_border_width'] ) );
				$vars  = array(
					'--td-border'                => $a['border'],
					'--td-material-image-border' => $width ? $width . 'px solid ' . ( $a['image_border_color'] ? $a['image_border_color'] : '#E9E7E4' ) : 'none',
				);
				break;
			case 'features':
				$vars = array( '--td-accent' => $a['dot_active'], '--td-stripe-2' => $a['dot'] );
				break;
		}
		$style = '';
		foreach ( $vars as $prop => $value ) {
			if ( '' !== $value ) {
				$style .= $prop . ': ' . $value . '; ';
			}
		}
		return array(
			'class' => 'td-block td-' . $section,
			'style' => trim( $style ),
		);
	}

	/** Hex, rgb()/hsl(), var() or a named colour. Anything that could break out of a style attribute is dropped. */
	private static function color( string $value ): string {
		$value = trim( $value );
		return preg_match( '/^[#a-zA-Z0-9(),.%\s-]{0,64}$/', $value ) ? $value : '';
	}
}
