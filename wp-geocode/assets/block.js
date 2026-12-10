( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;

	blocks.registerBlockType( 'wp-geocode/search', {
		apiVersion: 3,
		title: i18n.__( 'Nearby search', 'wp-geocode' ),
		description: i18n.__( 'Let visitors find posts near them.', 'wp-geocode' ),
		category: 'widgets',
		icon: 'location-alt',
		supports: { align: [ 'wide', 'full' ] },
		edit: function () {
			return el(
				'div',
				blockEditor.useBlockProps(),
				el( components.Placeholder, {
					icon: 'location-alt',
					label: i18n.__( 'Nearby search', 'wp-geocode' ),
					instructions: i18n.__( 'Visitors see the search form here, and the results map after searching.', 'wp-geocode' )
				} )
			);
		},
		save: function () {
			return null;
		}
	} );
}( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n ) );
