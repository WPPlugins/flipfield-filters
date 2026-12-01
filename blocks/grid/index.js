/**
 * Flipfield grid block, editor side. No build step: plain ES5 on the wp.* globals.
 * The grid itself is rendered by PHP (render.php), here through ServerSideRender as a preview.
 */
( function ( wp, data ) {
	'use strict';

	var el                = wp.element.createElement;
	var __                = wp.i18n.__;
	var useBlockProps     = wp.blockEditor.useBlockProps;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody         = wp.components.PanelBody;
	var Placeholder       = wp.components.Placeholder;
	var SelectControl     = wp.components.SelectControl;
	var ExternalLink      = wp.components.ExternalLink;
	var ServerSideRender  = wp.serverSideRender;

	data = data || { grids: [], adminUrl: '' };

	function gridOptions() {
		return [ { value: '', label: __( '— Choose a grid —', 'flipfield-filters' ) } ].concat( data.grids );
	}

	function picker( attributes, setAttributes ) {
		return el( SelectControl, {
			label: __( 'Grid', 'flipfield-filters' ),
			value: attributes.grid,
			options: gridOptions(),
			onChange: function ( grid ) {
				setAttributes( { grid: grid } );
			},
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
		} );
	}

	// The plugin's own icon; currentColor so the editor recolours it like its own icons.
	var ICON = el( 'svg', { viewBox: '0 0 42.52 42.52', width: 24, height: 24, fill: 'currentColor' },
		el( 'rect', { x: 28.79, y: 5.88, width: 12.84, height: 10.59, rx: 1.71, ry: 1.71, transform: 'translate(46.38 -24.04) rotate(90)' } ),
		el( 'rect', { x: 13.58, y: 8.88, width: 18.85, height: 10.59, rx: 1.71, ry: 1.71, transform: 'translate(37.18 -8.83) rotate(90)' } ),
		el( 'rect', { x: 1.76, y: 5, width: 14.58, height: 14.08, rx: 1.71, ry: 1.71, transform: 'translate(21.09 2.99) rotate(90)' } ),
		el( 'rect', { x: 26.21, y: 23.47, width: 18.01, height: 10.59, rx: 1.71, ry: 1.71, transform: 'translate(63.98 -6.45) rotate(90)' } ),
		el( 'rect', { x: 17.01, y: 26.48, width: 11.99, height: 10.59, rx: 1.71, ry: 1.71, transform: 'translate(54.78 8.77) rotate(90)' } ),
		el( 'rect', { x: .92, y: 22.6, width: 16.27, height: 14.08, rx: 1.71, ry: 1.71, transform: 'translate(38.69 20.58) rotate(90)' } )
	);

	wp.blocks.registerBlockType( 'flipfield-filters/grid', {
		icon: ICON,
		edit: function ( props ) {
			var blockProps = useBlockProps();
			var attributes = props.attributes;

			if ( ! attributes.grid ) {
				return el( 'div', blockProps,
					el( Placeholder, {
						icon: ICON,
						label: __( 'Flipfield grid', 'flipfield-filters' ),
						instructions: data.grids.length
							? __( 'Pick the grid to show here.', 'flipfield-filters' )
							: __( 'No grid yet. Create one in Flipfield Filters first.', 'flipfield-filters' ),
					},
						data.grids.length ? picker( attributes, props.setAttributes ) : el( ExternalLink, { href: data.adminUrl }, __( 'Create a grid', 'flipfield-filters' ) )
					)
				);
			}

			return el( 'div', blockProps,
				el( InspectorControls, null,
					el( PanelBody, { title: __( 'Grid', 'flipfield-filters' ) },
						picker( attributes, props.setAttributes ),
						el( 'p', null, el( ExternalLink, { href: data.adminUrl + '&edit=' + encodeURIComponent( attributes.grid ) }, __( 'Edit this grid’s settings', 'flipfield-filters' ) ) )
					)
				),
				el( ServerSideRender, { block: 'flipfield-filters/grid', attributes: attributes } )
			);
		},
		// Rendered by PHP on every request, so filters and results are always current.
		save: function () {
			return null;
		},
	} );
} )( window.wp, window.flipfieldFiltersBlock );
