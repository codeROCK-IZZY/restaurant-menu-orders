( function ( wp ) {
	const el = wp.element.createElement;
	wp.blocks.registerBlockType( 'restaurant-menu/order', {
		edit: () => el( 'div', wp.blockEditor.useBlockProps(), el( wp.serverSideRender, { block: 'restaurant-menu/order' } ) ),
		save: () => null,
	} );
} )( window.wp );
