/* Editor: server-rendered preview plus two toggles. No build step needed. */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, ToggleControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const { __ } = wp.i18n;

	registerBlockType( 'restaurant-menu/menu', {
		edit( { attributes, setAttributes } ) {
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Display', 'restaurant-menu-orders' ) },
						el( ToggleControl, {
							label: __( 'Show open/closed status', 'restaurant-menu-orders' ),
							checked: attributes.showStatus,
							onChange: ( v ) => setAttributes( { showStatus: v } ),
						} ),
						el( ToggleControl, {
							label: __( 'Show dietary filters', 'restaurant-menu-orders' ),
							checked: attributes.showFilters,
							onChange: ( v ) => setAttributes( { showFilters: v } ),
						} )
					)
				),
				el( ServerSideRender, { block: 'restaurant-menu/menu', attributes } )
			);
		},
		save: () => null,
	} );
} )( window.wp );
