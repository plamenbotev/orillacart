import { within } from '../bounds';

/**
 * A list that names the next twice, and so on: a few parts on the way, 2^depth written out.
 *
 * @param depth How often.
 */
const doubled = ( depth: number ): unknown => {
	let list: unknown[] = [];
	for ( let at = 0; at < depth; at++ ) {
		list = [ list, list ];
	}
	return list;
};

it( 'takes what a frame sends', () => {
	expect(
		within(
			{ a: [ 1, 'two', null, undefined, true ], b: { c: new Date( 0 ) } },
			100
		)
	).toBe( true );
	expect( within( undefined, 1 ) ).toBe( true );
	// Bytes are handed over as they are, whatever their number.
	expect( within( { data: new ArrayBuffer( 5000 ) }, 100 ) ).toBe( true );
} );

it( 'counts a part each time it is named, and stops at the limit', () => {
	const began = Date.now();
	expect( within( doubled( 60 ), 100000 ) ).toBe( false );
	const names: Record< string, unknown > = {};
	names.self = names;
	expect( within( names, 100000 ) ).toBe( false );
	expect( within( new Array( 4000000000 ), 100000 ) ).toBe( false );
	expect( Date.now() - began ).toBeLessThan( 1000 );
	expect( within( doubled( 5 ), 100 ) ).toBe( true );
} );

it( 'counts the letters of texts and names', () => {
	expect( within( 'x'.repeat( 99 ), 100 ) ).toBe( true );
	expect( within( 'x'.repeat( 100 ), 100 ) ).toBe( false );
	expect( within( { [ 'x'.repeat( 100 ) ]: 1 }, 100 ) ).toBe( false );
} );

it( 'takes no other kind of value', () => {
	for ( const value of [
		new Map( [ [ 1, 2 ] ] ),
		new Set(),
		new Uint8Array( 3 ),
		new Error( 'x' ),
		/x/,
	] ) {
		expect( within( [ value ], 100 ) ).toBe( false );
	}
} );
