( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'virtuell-skolestab/skolestab', {
		edit: function ( props ) {
			var blockProps = useBlockProps();
			return el(
				'div',
				blockProps,
				el(
					Placeholder,
					{
						icon: 'groups',
						label: 'Virtuell skolestab',
						instructions:
							'Her får innloggede brukere et skjema der de laster opp dokumenter og gir skolesjefen et oppdrag. Rådgiverne arbeider gjennom Gemini, og resultatet lastes ned som Word-dokumenter. Se blokken på siden for å bruke den.',
					}
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
