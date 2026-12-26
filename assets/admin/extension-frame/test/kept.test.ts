/**
 * PLAN 1427: what an extension keeps in the shopper's browser, and who lets it.
 */
import { keep, kept } from '../kept';

type Consent = {
	wp_has_consent?: ( category: string ) => boolean;
	wp_consent_type?: string;
	wp_fallback_consent_type?: string | boolean;
};
const gifts = { extension: 'gifts', installed: 'a1' };
const others = { extension: 'others', installed: 'b2' };
const page = window as unknown as Consent;

beforeEach( () => {
	window.localStorage.clear();
	delete page.wp_has_consent;
	delete page.wp_consent_type;
	delete page.wp_fallback_consent_type;
} );

it( 'keeps a few values, each extension its own, and forgets them', () => {
	expect( keep( gifts, 'always', 'size', { a: [ 1 ] } ) ).toBe( true );
	expect( kept( gifts, 'always', 'size' ) ).toEqual( { a: [ 1 ] } );
	expect( kept( others, 'always', 'size' ) ).toBeNull();
	expect( kept( gifts, 'always', 'toString' ) ).toBeNull();
	keep( gifts, 'always', 'size', null );
	expect( kept( gifts, 'always', 'size' ) ).toBeNull();
} );

it( 'holds no more than a few, under plain names', () => {
	for ( let at = 0; at < 10; at++ ) {
		keep( gifts, 'always', `n${ at }`, at );
	}
	expect( () => keep( gifts, 'always', 'n10', 1 ) ).toThrow( 'at most 10' );
	expect( () => keep( gifts, 'always', 'n1', 'x'.repeat( 4000 ) ) ).toThrow(
		'at most 10'
	);
	expect( kept( gifts, 'always', 'n1' ) ).toBe( 1 );
	for ( const name of [ '', '__proto__', 'a b', 'a\n', 7 ] ) {
		expect( () => keep( gifts, 'always', name, 1 ) ).toThrow( 'a name' );
	}
} );

it( 'keeps nothing where the owner said never, and what was there goes', () => {
	keep( gifts, 'always', 'size', 'L' );
	expect( keep( gifts, 'never', 'size', 'M' ) ).toBe( false );
	expect( window.localStorage ).toHaveLength( 0 );
} );

it( 'hands them to no other extension installed under the id later', () => {
	keep( gifts, 'always', 'size', 'L' );
	const later = { extension: 'gifts', installed: 'c3' };
	expect( kept( later, 'always', 'size' ) ).toBeNull();
	keep( later, 'always', 'colour', 'red' );
	expect( kept( later, 'always', 'size' ) ).toBeNull();
	expect( JSON.stringify( { ...window.localStorage } ) ).not.toContain( 'L' );
} );

it( 'waits for the visitor’s yes where the owner said so', () => {
	expect( keep( gifts, 'agreed', 'size', 'L' ) ).toBe( false );
	// Without a cookie notice the function says yes to everything: nobody was asked.
	page.wp_has_consent = () => true;
	page.wp_fallback_consent_type = false;
	expect( keep( gifts, 'agreed', 'size', 'L' ) ).toBe( false );
	page.wp_consent_type = 'optin';
	const asked = jest.fn( () => true );
	page.wp_has_consent = asked;
	expect( keep( gifts, 'agreed', 'size', 'L' ) ).toBe( true );
	expect( asked ).toHaveBeenCalledWith( 'preferences' );
	// Taken back: what was kept goes at the next look.
	page.wp_has_consent = () => false;
	expect( kept( gifts, 'agreed', 'size' ) ).toBeNull();
	expect( window.localStorage ).toHaveLength( 0 );
} );
