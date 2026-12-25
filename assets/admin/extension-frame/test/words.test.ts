/**
 * Design 83: prices and words as a frame's script writes them.
 */
import { rounded, writing, type ShopSettings } from '../words';

const euros = {
	before: '',
	thousands: '.',
	point: ',',
	after: ' €',
	decimals: 2,
};
const shop: ShopSettings = {
	language: 'pl-PL',
	currency: 'EUR',
	prices: {
		EUR: euros,
		JPY: { before: '¥', thousands: ',', point: '', after: '', decimals: 0 },
	},
	words: {
		'\u0004Hello %s': 'Cześć %s',
		'a verb\u0004Post': 'Wyślij',
	},
	plurals: {
		'\u0004%d item\0%d items': {
			forms: [ '%d produktów', '%d produkt', '%d produkty' ],
			by: Array.from( { length: 200 }, ( _, n ) => {
				if ( n === 1 ) {
					return 1;
				}
				const few =
					n % 10 >= 2 &&
					n % 10 <= 4 &&
					! ( n % 100 >= 12 && n % 100 <= 14 );
				return few ? 2 : 0;
			} ),
		},
	},
};
const { price, __: word, _x: inContext, _n: counted } = writing( shop );

it( 'writes a price as the shop does', () => {
	expect( price( '1234567.5' ) ).toBe( '1.234.567,50 €' );
	expect( price( -12.5 ) ).toBe( '-12,50 €' );
	expect( price( '1234.5', 'JPY' ) ).toBe( '¥1,235' );
	expect( price( '5', 'CHF' ) ).toBe( '5 CHF' );
	expect( price( '5', 'constructor' ) ).toBe( '5 constructor' );
	expect( () => price( 'ten' ) ).toThrow( TypeError );
} );

it.each( [
	[ 10000.005, '10.000,01 €' ],
	[ '10000.005', '10.000,01 €' ],
	[ -10000.005, '-10.000,01 €' ],
	[ '-10000.005', '-10.000,01 €' ],
	// What a computer makes of 1.3 * 1.15 is a little under 1.495.
	[ 1.3 * 1.15, '1,50 €' ],
	[ 0.0000001, '0,00 €' ],
] )( 'rounds the amount meant by %s, a number or text', ( amount, is ) => {
	expect( price( amount ) ).toBe( is );
} );

it.each( [
	[ 5, '5 CHF' ],
	[ 12.5, '12.5 CHF' ],
	[ '12.50', '12.50 CHF' ],
	[ 0.1 + 0.2, '0.3 CHF' ],
	[ 0.0000001, '0.0000001 CHF' ],
] )(
	'writes %s in a currency the shop has not as it was given',
	( amount, is ) => {
		expect( price( amount, 'CHF' ) ).toBe( is );
	}
);

it.each( [
	[ '1.005', 2, '1.01' ],
	[ '-0.004', 2, '0.00' ],
	[ '0.995', 2, '1.00' ],
	[ '12', 3, '12.000' ],
	[ '99.5', 0, '100' ],
] )( 'rounds %s to %d decimals', ( amount, decimals, is ) => {
	expect( rounded( amount, decimals ) ).toBe( is );
} );

it( "says the extension's words in the language shown", () => {
	expect( word( 'Hello %s', 'Ana' ) ).toBe( 'Cześć Ana' );
	expect( word( 'Not translated: %2$s, %1$s, 5%%', 'a', 'b' ) ).toBe(
		'Not translated: b, a, 5%'
	);
	expect( word( 'toString' ) ).toBe( 'toString' );
	expect( inContext( 'Post', 'a verb' ) ).toBe( 'Wyślij' );
	expect( inContext( 'Post', 'a letter' ) ).toBe( 'Post' );
	expect(
		[ 1, 3, 5, 12, 1022 ].map( ( n ) =>
			counted( '%d item', '%d items', n )
		)
	).toEqual( [
		'1 produkt',
		'3 produkty',
		'5 produktów',
		'12 produktów',
		'1022 produkty',
	] );
	expect( counted( '%d day', '%d days', 1 ) ).toBe( '1 day' );
} );
