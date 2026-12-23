import { api, CART_CHANGED, onCartChanged } from '../api';
import { bindCart } from '../cart';

const answering = (
	header: string | null,
	status = 200,
	html = ''
): typeof fetch =>
	jest.fn( () =>
		Promise.resolve( {
			ok: status < 300,
			status,
			headers: {
				get: ( name: string ) =>
					name === 'X-OrillaCart-Cart' ? header : null,
			},
			json: () => Promise.resolve( {} ),
			text: () => Promise.resolve( html ),
		} as unknown as Response )
	) as typeof fetch;

const settle = () => new Promise( ( resolve ) => setTimeout( resolve, 5 ) );

describe( 'the cart changed by something else on the page', () => {
	beforeEach( () => {
		window.orillacartStorefront = { api: '/wp-json', nonce: 'n' };
	} );

	it( 'is told of an item added and of an add-on, whatever its route answered, not of what the page does itself', async () => {
		const said: string[] = [];
		const all = jest.fn();
		onCartChanged( ( by ) => said.push( by ) );
		document.addEventListener( CART_CHANGED, all );

		window.fetch = answering( null );
		await api( 'PUT', '/cart/items/3', { quantity: 2 } );
		await api( 'POST', '/addons/x/gifts/look', {} );
		expect( said ).toEqual( [] );
		expect( all ).toHaveBeenCalledTimes( 1 );

		await api( 'POST', '/cart/items', { product_id: 1 } );
		window.fetch = answering( 'changed', 500 );
		await api( 'POST', '/addons/x/gifts/wrap', {}, true );
		expect( said ).toEqual( [ 'adding', 'add-on' ] );
	} );

	it( 'draws the cart page anew once, after a change of its own that is running', async () => {
		const region = ( total: string ) =>
			`<div data-orillacart-region="cart"><b>${ total }</b><button data-orillacart-remove="3"></button></div>`;
		document.body.innerHTML = region( '1' );
		bindCart( document );
		window.fetch = answering( null, 200, region( '2' ) );

		document.querySelector( 'button' )?.click();
		document.dispatchEvent(
			new CustomEvent( CART_CHANGED, { detail: { by: 'add-on' } } )
		);
		await settle();

		expect( document.querySelector( 'b' )?.textContent ).toBe( '2' );
		expect(
			jest
				.mocked( window.fetch )
				.mock.calls.map( ( [ , init ] ) => init?.method ?? 'GET' )
		).toEqual( [ 'DELETE', 'GET' ] );
	} );
} );
