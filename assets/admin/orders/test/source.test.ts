import { sourceLabel } from '../source';

describe( 'sourceLabel', () => {
	it( 'says which AI agent prepared an order, and names every agent for the filter', () => {
		expect( sourceLabel( 'agent:assistant.example' ) ).toBe(
			'AI agent: assistant.example'
		);
		expect( sourceLabel( 'agent' ) ).toBe( 'Any AI agent' );
	} );

	it( 'shows a source of a kind it has no words for as it is kept', () => {
		expect( sourceLabel( 'marketplace:bazaar.example' ) ).toBe(
			'marketplace: bazaar.example'
		);
		expect( sourceLabel( 'marketplace' ) ).toBe( 'marketplace' );
	} );
} );
