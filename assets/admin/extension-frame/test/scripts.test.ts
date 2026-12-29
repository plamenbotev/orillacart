/**
 * Design 83, PLAN 1291: the shop's page fetches a frame's scripts, only the site's own and only as the page named
 * them, and gives the frame their text.
 */
import type { Mock, MockInstance } from 'vitest';
import {
	broughtScripts,
	inOne,
	lineIn,
	placeOf,
	withScripts,
} from '../scripts';

const PAGE =
	'<html><head><!--orillacart-scripts--><style></style></head><body></body></html>';

let next = 0;
/** A hash of its own for each script, as each content has. */
const hash = () => `sha256-${ String( ++next ).padStart( 43, 'A' ) }=`;

const named = ( url: string, integrity = hash() ) => ( {
	name: 'gifts/gift.js',
	url,
	integrity,
} );
const own = ( integrity?: string ) =>
	named( 'http://localhost/uploads/gift-0123456789ab.js', integrity );

const read = ( page: string ) =>
	broughtScripts( new DOMParser().parseFromString( page, 'text/html' ) );

let fetched: Mock;
let warned: MockInstance;

beforeEach( () => {
	fetched = vi.fn( async () => ( {
		ok: true,
		text: async () => 'let a = "</script><!--$&";',
	} ) );
	Object.assign( window, { fetch: fetched } );
	warned = vi.spyOn( console, 'warn' ).mockImplementation( () => undefined );
} );

afterEach( () => {
	warned.mockRestore();
} );

it( 'are fetched once, held to their hash, and handed over as they are', async () => {
	const script = own();
	const [ page, other ] = await Promise.all( [
		withScripts( PAGE, JSON.stringify( [ script ] ) ),
		withScripts( PAGE, JSON.stringify( [ script ] ) ),
	] );
	expect( fetched.mock.calls ).toEqual( [
		[
			script.url,
			{
				integrity: script.integrity,
				mode: 'same-origin',
				redirect: 'error',
			},
		],
	] );
	expect( read( page ) ).toEqual( [
		{ name: 'gifts/gift.js', code: 'let a = "</script><!--$&";' },
	] );
	expect( other ).toBe( page );
	expect( page.match( /<\/script/g ) ).toHaveLength( 1 );
} );

it.each( [
	[ 'another site', named( 'https://elsewhere.example/gift.js' ) ],
	[ 'text in its address', named( 'data:text/javascript,1' ) ],
	[ 'no hash', own( '' ) ],
	[ 'a hash the browser would not check', own( 'md5-abc' ) ],
	[ 'a hash with more after it', own( `${ hash() } sha256-x` ) ],
] )( 'are not asked for with %s', async ( _, script ) => {
	const page = await withScripts( PAGE, JSON.stringify( [ script ] ) );
	expect( fetched ).not.toHaveBeenCalled();
	expect( page ).toContain( '>null</script>' );
	expect( read( page ) ).toBeNull();
	expect( warned ).toHaveBeenCalledTimes( 1 );
} );

it.each( [
	[ 'gone', async () => ( { ok: false, status: 404 } ) ],
	[
		'not what the page named',
		async () => {
			throw new TypeError( 'Failed to fetch' );
		},
	],
] )( 'all stay away when one is %s', async ( _, answer ) => {
	fetched.mockImplementationOnce( answer );
	expect(
		read( await withScripts( PAGE, JSON.stringify( [ own(), own() ] ) ) )
	).toBeNull();
	expect( warned ).toHaveBeenCalledTimes( 1 );
} );

it( 'come with the page when it names none', async () => {
	expect( await withScripts( PAGE, undefined ) ).toBe( PAGE );
	expect( fetched ).not.toHaveBeenCalled();
} );

describe( 'where a mistake is', () => {
	const scripts = [
		{ name: 'gifts/one.js', code: 'a\nb' },
		{ name: 'gifts/two.js', code: 'c' },
	];

	it( "names the script and its line of the worker's file", () => {
		const lines = inOne( '/worker.js', {}, scripts )
			.join( '' )
			.split( '\n' );
		for ( const [ code, place ] of [
			[ 'a', 'gifts/one.js:1' ],
			[ 'b', 'gifts/one.js:2' ],
			[ 'c', 'gifts/two.js:1' ],
		] as const ) {
			expect( placeOf( scripts, lines.indexOf( code ) + 1 ) ).toBe(
				place
			);
		}
		expect( placeOf( scripts, 1 ) ).toBe( '' );
	} );

	it( 'is read from what each browser says', () => {
		expect(
			lineIn(
				scripts,
				'Error: x\n    at run (http://a/worker.js:1:2)\n    at go (gifts/one.js+gifts/two.js:6:11)'
			)
		).toBe( 6 );
		expect( lineIn( scripts, 'go@gifts/one.js+gifts/two.js:7:3' ) ).toBe(
			7
		);
		expect(
			lineIn(
				scripts,
				'@blob:null/74549b2f-88ab:4:60\nV@http://a/worker.js:1:9'
			)
		).toBe( 4 );
		expect( lineIn( scripts, '' ) ).toBe( 0 );
	} );
} );
