const textDomain = require( '../text-domain' );

/**
 * @param {string} source
 * @return {string} the source as the loader gives it on
 */
function loaded( source ) {
	return textDomain.call(
		{
			getOptions: () => ( {
				from: 'orillacart',
				to: 'orillacart-extensions',
			} ),
		},
		source
	);
}

describe( 'the text domain of a plugin built from the shop’s scripts', () => {
	it( 'changes the last argument of a word', () => {
		expect( loaded( "__( 'Save', 'orillacart' )" ) ).toBe(
			"__( 'Save', 'orillacart-extensions' )"
		);
		expect(
			loaded(
				"_n(\n\t'%d file',\n\t'%d files',\n\tcount,\n\t'orillacart'\n)"
			)
		).toBe(
			"_n(\n\t'%d file',\n\t'%d files',\n\tcount,\n\t'orillacart-extensions'\n)"
		);
	} );

	it( 'leaves the name elsewhere as it is', () => {
		const source =
			"const a = 'orillacart'; path( 'orillacart' ); open( '/orillacart/v1' ); __( 'Save', 'orillacart-extensions' );";
		expect( loaded( source ) ).toBe( source );
	} );
} );
