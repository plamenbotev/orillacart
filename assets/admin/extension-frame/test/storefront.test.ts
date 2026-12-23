import { attachToShop } from '../shop';

jest.mock( '../shop', () => ( { attachToShop: jest.fn() } ) );
jest.mock( '../scripts', () => ( {
	withScripts: ( page: string ) => Promise.resolve( page ),
} ) );

// jsdom has no layout: every frame is near.
(
	globalThis as unknown as { IntersectionObserver: unknown }
 ).IntersectionObserver = class {
	constructor( private near: ( entries: unknown[] ) => void ) {}
	observe( target: Element ): void {
		this.near( [ { isIntersecting: true, target } ] );
	}
	unobserve(): void {}
};

const frame = ( name: string, place = 'checkout' ) =>
	`<div data-orillacart-stays="${ name }"><iframe data-orillacart-frame data-extension="${ name }" data-place="${ place }"></iframe></div>`;
const kept = ( name: string, inside = '' ) =>
	`<div data-orillacart-kept="${ name }">${ inside }</div>`;
const part = ( name: string, inside = '' ) =>
	`<div data-orillacart-part="${ name }">${ inside }</div>`;

const started = async (): Promise< string[] > => {
	document.dispatchEvent( new CustomEvent( 'orillacart:drawn' ) );
	await Promise.resolve();
	await Promise.resolve();
	return jest
		.mocked( attachToShop )
		.mock.calls.map( ( [ { extension } ] ) => extension );
};

describe( 'the frames of a page that takes orders', () => {
	const release = jest.fn();
	beforeAll( async () => {
		window.orillacart = {} as NonNullable< Window[ 'orillacart' ] >;
		(
			window as unknown as { orillacartShopFrames: unknown }
		 ).orillacartShopFrames = {};
		document.body.innerHTML = '';
		await import( '../storefront' );
	} );
	beforeEach( () => {
		jest.mocked( attachToShop ).mockReset().mockReturnValue( release );
		release.mockReset();
	} );

	it( 'start where the server let them, and never next to the payment', async () => {
		document.body.innerHTML = `${ frame( 'elsewhere', '' ) }<form data-orillacart-checkout>
			<div>${ kept( 'checkout-contact', frame( 'inside' ) ) }${ frame(
				'between'
			) }${ kept( 'checkout-account' ) }</div>
			<div>${ part( 'checkout-items' ) }${ frame( 'items' ) }${ part(
				'checkout-shipping'
			) }<section><p>Hello</p>${ frame( 'above' ) }</section>${ part(
				'checkout-payment'
			) }${ frame( 'below' ) }${ part( 'checkout-terms' ) }${ part(
				'checkout-place-order',
				frame( 'button' )
			) }${ frame( 'last' ) }</div>
		</form>`;

		expect( await started() ).toEqual( [ 'inside', 'between', 'items' ] );
		expect( document.querySelectorAll( 'iframe' ) ).toHaveLength( 4 );
		(
			expect( console ) as unknown as { toHaveWarned: () => void }
		 ).toHaveWarned();
	} );

	it( 'start nowhere where an order is paid later', async () => {
		document.body.innerHTML = `<form data-orillacart-pay-now></form>${ frame(
			'a'
		) }`;
		expect( await started() ).toEqual( [] );
	} );

	it( 'start once, a new one of a part drawn anew too, and one taken away is let go', async () => {
		document.body.innerHTML = frame( 'a', '' );
		expect( await started() ).toEqual( [ 'a' ] );
		document.body.insertAdjacentHTML( 'beforeend', frame( 'b', '' ) );
		expect( await started() ).toEqual( [ 'a', 'b' ] );
		expect( release ).not.toHaveBeenCalled();
		document.querySelector( '[data-orillacart-stays]' )?.remove();
		expect( await started() ).toEqual( [ 'a', 'b' ] );
		expect( release ).toHaveBeenCalledTimes( 1 );
	} );
} );
