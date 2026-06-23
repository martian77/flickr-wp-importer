( function ( blocks, element ) {
	blocks.registerBlockType( 'flickr-wp-importer/source-link', {
		edit: function () {
			return element.createElement(
				'p',
				{ style: { opacity: '0.6', fontStyle: 'italic' } },
				'Flickr source link (rendered on front end)'
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element );
