/**
 * Teak Drops product details blocks: editor UI.
 *
 * Plain script, no build step. Block metadata is registered in PHP
 * (includes/Storefront/Blocks.php) and the settings schema comes from
 * window.obTdBlocks, so this only supplies edit(). Preview is server-rendered;
 * with no product in context the server falls back to the newest Teak Drops product.
 */
( function ( wp, schema ) {
	if ( ! wp || ! schema ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var ServerSideRender = wp.serverSideRender;

	// snake_case setting => readable label.
	var LABELS = {
		heading: __( 'Heading', 'teak-drops' ),
		subheading: __( 'Subheading', 'teak-drops' ),
		show_lifestyle: __( 'Show lifestyle text', 'teak-drops' ),
		show_image: __( 'Show spec drawing', 'teak-drops' ),
		filter_by_variant: __( 'Only show the selected materials', 'teak-drops' ),
		alternate: __( 'Alternate image side', 'teak-drops' ),
		slides_desktop: __( 'Images per view on desktop', 'teak-drops' ),
		image_border_width: __( 'Image border width (px)', 'teak-drops' ),
		background: __( 'Background', 'teak-drops' ),
		accent: __( 'Accent', 'teak-drops' ),
		stripe_1: __( 'Row background', 'teak-drops' ),
		stripe_2: __( 'Alternate row background', 'teak-drops' ),
		text_color: __( 'Font colour', 'teak-drops' ),
		text_color_2: __( 'Alternate row font colour', 'teak-drops' ),
		border: __( 'Divider colour', 'teak-drops' ),
		image_border_color: __( 'Image border colour', 'teak-drops' ),
		dot: __( 'Dot colour', 'teak-drops' ),
		dot_active: __( 'Active dot colour', 'teak-drops' ),
		product_id: __( 'Product ID (optional)', 'teak-drops' ),
	};
	var RANGES = { slides_desktop: [ 1, 3 ], image_border_width: [ 0, 10 ] };

	function control( key, type, value, set ) {
		var label = LABELS[ key ] || key;
		if ( type === 'boolean' ) {
			return el( c.ToggleControl, { key: key, label: label, checked: !! value, onChange: set, __nextHasNoMarginBottom: true } );
		}
		if ( type === 'integer' && RANGES[ key ] ) {
			return el( c.RangeControl, { key: key, label: label, value: value, min: RANGES[ key ][ 0 ], max: RANGES[ key ][ 1 ], onChange: set, __nextHasNoMarginBottom: true } );
		}
		return el( c.TextControl, { key: key, label: label, value: value || '', onChange: set, __nextHasNoMarginBottom: true } );
	}

	Object.keys( schema ).forEach( function ( name ) {
		var settings = schema[ name ].settings;

		wp.blocks.registerBlockType( 'teakdrops/' + name, {
			edit: function ( props ) {
				var a = props.attributes;
				var set = function ( key ) {
					return function ( v ) {
						var next = {};
						next[ key ] = v;
						props.setAttributes( next );
					};
				};
				var keys = Object.keys( settings );
				var colors = keys.filter( function ( k ) { return settings[ k ].type === 'color'; } );
				var others = keys.filter( function ( k ) { return settings[ k ].type !== 'color'; } );

				var panels = [];
				panels.push(
					el( c.PanelBody, { key: 'settings', title: __( 'Settings', 'teak-drops' ) },
						others.map( function ( k ) { return control( k, settings[ k ].type, a[ k ], set( k ) ); } ),
						el( c.TextControl, {
							key: 'product_id',
							label: LABELS.product_id,
							help: __( 'Leave at 0 to use the current product.', 'teak-drops' ),
							type: 'number',
							value: a.product_id || 0,
							onChange: function ( v ) { props.setAttributes( { product_id: parseInt( v, 10 ) || 0 } ); },
							__nextHasNoMarginBottom: true,
						} )
					)
				);
				if ( colors.length && be.PanelColorSettings ) {
					panels.push( el( be.PanelColorSettings, {
						key: 'colors',
						title: __( 'Colours', 'teak-drops' ),
						colorSettings: colors.map( function ( k ) {
							return { label: LABELS[ k ] || k, value: a[ k ], onChange: function ( v ) { set( k )( v || '' ); } };
						} ),
					} ) );
				}

				return el( 'div', be.useBlockProps(),
					el( be.InspectorControls, null, panels ),
					el( ServerSideRender, {
						block: 'teakdrops/' + name,
						attributes: a,
						skipBlockSupportAttributes: true,
						EmptyResponsePlaceholder: function () {
							return el( c.Placeholder, {
								icon: 'products',
								label: schema[ name ].title,
								instructions: __( 'Nothing to show for this product. It appears on Teak Drops products that have this content.', 'teak-drops' ),
							} );
						},
					} )
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp, window.obTdBlocks );
