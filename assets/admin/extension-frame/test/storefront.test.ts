import { attachToShop } from '../shop';
import * as theme from '../theme';
import { warnedInConsole } from '../../../../tools/vitest/console';

vi.mock( '../shop', () => ( { attachToShop: vi.fn() } ) );
vi.mock( '../scripts', () => ( {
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
	return vi
		.mocked( attachToShop )
		.mock.calls.map( ( [ { extension } ] ) => extension );
};

describe( 'the frames of a page that takes orders', () => {
	const release = vi.fn();
	beforeAll( async () => {
		window.orillacart = {} as NonNullable< Window[ 'orillacart' ] >;
		(
			window as unknown as { orillacartShopFrames: unknown }
		 ).orillacartShopFrames = { sheets: [] };
		document.body.innerHTML = '';
		await import( '../storefront' );
	} );
	beforeEach( () => {
		vi.mocked( attachToShop ).mockReset().mockReturnValue( release );
		release.mockReset();
	} );
	afterEach( async () => {
		document.body.replaceChildren();
		await started();
		vi.unstubAllGlobals();
		vi.restoreAllMocks();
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
		warnedInConsole();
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

	it( 'reads the theme only for frames still on the page after a redraw', async () => {
		const shop =
			await vi.importActual< typeof import( '../shop' ) >( '../shop' );
		vi.mocked( attachToShop ).mockImplementation( shop.attachToShop );
		const dark = new EventTarget();
		const media = vi.fn( () => dark );
		vi.stubGlobal( 'matchMedia', media );
		const read = vi.spyOn( theme, 'themeValues' );
		const names = () =>
			read.mock.calls.map( ( [ node ] ) => node.dataset.extension );
		const changes = async () => {
			read.mockClear();
			dark.dispatchEvent( new Event( 'change' ) );
			const device = names();
			read.mockClear();
			document.body.classList.toggle( 'dark' );
			await Promise.resolve();
			return { device, page: names() };
		};

		document.body.innerHTML = [ 'a', 'b', 'c', 'd', 'plain' ]
			.map( ( name ) => frame( name, '' ) )
			.join( '' );
		const frames = Array.from(
			document.querySelectorAll( 'iframe' )
		).slice( 0, 4 );
		for ( const element of frames ) {
			element.dataset.orillacartTheme = '';
		}
		await started();
		expect( media ).toHaveBeenCalledTimes( 4 );
		const last = frames.pop()!;
		for ( const element of frames ) {
			element.remove();
			await started();
		}
		const one = await changes();
		last.remove();
		await started();
		const none = await changes();
		expect( { one, none } ).toEqual( {
			one: { device: [ 'd' ], page: [ 'd' ] },
			none: { device: [], page: [] },
		} );
	} );
} );
