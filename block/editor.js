/**
 * Malvyn Song to Screen — block editor script.
 *
 * The block is dynamic: the front end is rendered on the server by the
 * same code that powers the [malvyn_song_to_screen] shortcode. In the editor
 * we show a simple placeholder so the block is easy to find and place.
 */
( function ( blocks, element ) {
	var el = element.createElement;

	blocks.registerBlockType( 'malvyn-song-to-screen/song-to-screen', {
		edit: function () {
			return el(
				'div',
				{
					className: 'msts-block-placeholder',
					style: {
						border: '1px dashed #3858e9',
						borderRadius: '4px',
						padding: '24px',
						textAlign: 'center',
						color: '#3858e9',
						background: '#f0f4ff'
					}
				},
				el( 'strong', null, 'Malvyn Song to Screen' ),
				el(
					'p',
					{ style: { margin: '8px 0 0' } },
					'The creation form (your song, one performer photo, a style, and your job list) appears here on the published page for signed-in users with creation access.'
				)
			);
		},
		save: function () {
			return null; // Dynamic block: rendered on the server.
		}
	} );
} )( window.wp.blocks, window.wp.element );
