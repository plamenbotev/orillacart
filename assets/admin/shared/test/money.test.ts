import {
	amountDecimals,
	currencyDecimals,
	money,
	roundDecimal,
} from '../money';

describe( 'money', () => {
	beforeEach( () => {
		window.orillacartMoney = {
			currency: 'EUR',
			sign: '€',
			position: 'after_space',
			decimals: 2,
			thousands: '.',
			point: ',',
		};
	} );

	it( "shows the shop's amounts with its decimals and the site language's separators", () => {
		expect( money( '1234567.5', 'EUR' ) ).toBe( '1.234.567,50 €' );
		expect( money( '-3.456', 'EUR' ) ).toBe( '-3,46 €' );
	} );

	it( 'puts the minus before the sign', () => {
		for ( const [ position, text ] of [
			[ 'before', '-€9,00' ],
			[ 'before_space', '-€ 9,00' ],
			[ 'after', '-9,00€' ],
		] as const ) {
			window.orillacartMoney = {
				...( window.orillacartMoney as NonNullable<
					typeof window.orillacartMoney
				> ),
				position,
			};
			expect( money( '-9', 'EUR' ) ).toBe( text );
		}
	} );

	it( 'shows another currency with its own decimals and code, as the storefront does', () => {
		expect( currencyDecimals( 'JPY' ) ).toBe( 0 );
		expect( money( '1500.4', 'JPY' ) ).toBe( '1.500 JPY' );
		expect( money( '12.3456', 'KWD' ) ).toBe( '12,346 KWD' );
	} );

	it( "takes the shop's decimals for its own currency, as the server splits and refunds it", () => {
		// PLAN 1131: a shop of whole forints refunds 967, not 966.67, though ISO gives forints two decimals.
		window.orillacartMoney = {
			currency: 'HUF',
			sign: 'Ft',
			position: 'after_space',
			decimals: 0,
		};
		expect( amountDecimals( 'HUF' ) ).toBe( 0 );
		expect( amountDecimals( 'EUR' ) ).toBe( 2 );
		// Another currency keeps its own: an old order's yen stay whole.
		expect( amountDecimals( 'JPY' ) ).toBe( 0 );
	} );

	it( 'rounds exactly, as the storefront does', () => {
		expect( roundDecimal( '1.005', 2 ) ).toBe( '1.01' );
		expect( roundDecimal( '-0.004', 2 ) ).toBe( '0.00' );
		expect( roundDecimal( '1999.995', 2 ) ).toBe( '2000.00' );
		expect( roundDecimal( '7', 0 ) ).toBe( '7' );
		expect( roundDecimal( 'lots', 2 ) ).toBeNull();
		expect( money( '1.005', 'EUR' ) ).toBe( '1,01 €' );
	} );
} );
