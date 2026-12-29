import { bindCheckout } from '../checkout';
import { navigate, reloadPage } from '../navigation';
import { NO_HEADERS } from './support/no-headers';

vi.mock( '../navigation', () => ( {
	navigate: vi.fn(),
	reloadPage: vi.fn(),
} ) );

// jsdom has no CSS.escape: the names in these tests need none.
( globalThis as { CSS?: { escape: ( value: string ) => string } } ).CSS ??= {
	escape: ( value: string ) => value,
};

type Answer = { status: number; json?: unknown; text?: string };

/**
 * Plays the shop: the page (for the summary), and the API's calls, each answered by the function given, which may
 * hold its answer back.
 */
type Route = ( call: { url: string; body: unknown } ) => Promise< Answer >;

const sent: { method: string; url: string; body: unknown }[] = [];

function serve( routes: { page: Route; checkout?: Route } ): void {
	window.fetch = vi.fn( ( url: RequestInfo | URL, init?: RequestInit ) => {
		const method = init?.method ?? 'GET';
		const body =
			typeof init?.body === 'string' ? JSON.parse( init.body ) : null;
		const address = String( url );
		sent.push( { method, url: address, body } );
		let answer: Promise< Answer >;
		if ( address.endsWith( '/checkout' ) && method === 'POST' ) {
			answer = ( routes.checkout ?? ( () => never() ) )( {
				url: address,
				body,
			} );
		} else if ( address.includes( '/wp-json/' ) ) {
			answer = Promise.resolve( { status: 204 } );
		} else {
			answer = routes.page( { url: address, body } );
		}
		return answer.then(
			( { status, json, text } ) =>
				( {
					headers: NO_HEADERS,
					status,
					ok: status >= 200 && status < 300,
					json: () =>
						text === undefined
							? Promise.resolve( json ?? null )
							: Promise.reject( new SyntaxError( 'not JSON' ) ),
					text: () => Promise.resolve( text ?? '' ),
				} ) as Response
		);
	} );
}

const never = () => new Promise< Answer >( () => undefined );

const summary = ( total: string ) => `
	<div data-orillacart-part="checkout-place-order">
		<table><tr class="orillacart-total"><td>€${ total }</td></tr></table>
		<input type="hidden" name="expected_total" value="${ total }">
		<p data-orillacart-message></p>
		<button type="submit" class="orillacart-checkout__place">Place order</button>
	</div>`;

const page = ( total: string ) => `
	<form data-orillacart-checkout data-orillacart-region="checkout" data-orillacart-cart-url="/cart/" data-orillacart-account-url="/account/">
		<input name="email" value="ada@example.com" data-orillacart-field="email">
		<input name="billing.postcode" value="1000">
		<p class="orillacart-field"><input type="checkbox" name="accepts_terms" value="1" data-orillacart-field="accepts_terms"></p>
		<p data-orillacart-total-said></p>
		<div data-orillacart-coupons><p data-orillacart-message></p></div>
		${ summary( total ) }
	</form>`;

const settle = async () => {
	for ( let tick = 0; tick < 20; tick++ ) {
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );
	}
};

function open( total = '40.00' ): HTMLFormElement {
	document.body.innerHTML = page( total );
	const form = document.querySelector( 'form' ) as HTMLFormElement;
	bindCheckout( form );
	return form;
}

const button = ( form: HTMLFormElement ) =>
	form.querySelector( 'button[type="submit"]' ) as HTMLButtonElement;
/** Beside the order button: the boxes for codes have messages of their own. */
const PLACE = '[data-orillacart-part="checkout-place-order"]';
const message = ( form: HTMLFormElement ) =>
	form.querySelector( `${ PLACE } [data-orillacart-message]` )?.textContent ??
	'';
const orders = () =>
	sent.filter(
		( call ) => call.method === 'POST' && call.url.endsWith( '/checkout' )
	);

beforeEach( async () => {
	await settle();
	sent.length = 0;
	vi.mocked( navigate ).mockClear();
	vi.mocked( reloadPage ).mockClear();
	window.orillacartStorefront = {
		api: 'https://shop.test/wp-json/orillacart/v1',
		nonce: 'n',
	};
} );

describe( 'placing the order', () => {
	it( 'does not place it for a total the customer has not seen, and shows the new one', async () => {
		let draw: ( answer: Answer ) => void = () => undefined;
		serve( {
			page: () =>
				new Promise( ( resolve ) => {
					draw = resolve;
				} ),
			checkout: () =>
				Promise.resolve( {
					status: 201,
					json: { receipt_url: '/receipt/', redirect_url: null },
				} ),
		} );
		const form = open();

		// A new postcode costs more; the customer clicks before the summary comes back.
		form.querySelector( '[name="billing.postcode"]' )?.dispatchEvent(
			new Event( 'change', { bubbles: true } )
		);
		await settle();
		form.requestSubmit();
		await settle();
		draw( { status: 200, text: page( '45.00' ) } );
		await settle();

		expect( orders() ).toHaveLength( 0 );
		expect( message( form ) ).toContain( '€45.00' );
		expect( button( form ).disabled ).toBe( false );

		// Placed again, it goes for the total now shown.
		form.requestSubmit();
		await settle();
		expect( orders() ).toHaveLength( 1 );
		expect( orders()[ 0 ]?.body ).toMatchObject( {
			expected_total: '45.00',
		} );
		expect( navigate ).toHaveBeenCalledWith( '/receipt/' );
	} );

	it( 'keeps the button off while placing, even when a summary drawn meanwhile brings a new one', async () => {
		let draw: ( answer: Answer ) => void = () => undefined;
		serve( {
			page: () =>
				new Promise( ( resolve ) => {
					draw = resolve;
				} ),
			checkout: never,
		} );
		const form = open();

		form.querySelector( '[name="billing.postcode"]' )?.dispatchEvent(
			new Event( 'change', { bubbles: true } )
		);
		await settle();
		form.requestSubmit();
		await settle();
		draw( { status: 200, text: page( '40.00' ) } );
		await settle();

		expect( orders() ).toHaveLength( 1 );
		expect( button( form ).disabled ).toBe( true );
	} );

	it( 'loads the page anew when the cart changed and the checkout cannot show it', async () => {
		serve( {
			page: () =>
				Promise.resolve( {
					status: 200,
					text: '<p class="orillacart-notice">An item is no longer sold.</p>',
				} ),
			checkout: () =>
				Promise.resolve( {
					status: 409,
					json: {
						code: 'orillacart_cart_changed',
						message: 'An item is no longer sold.',
					},
				} ),
		} );
		const form = open();

		form.requestSubmit();
		await settle();

		expect( reloadPage ).toHaveBeenCalled();
	} );

	const changedByAnAddOn = () =>
		document.dispatchEvent(
			new CustomEvent( 'orillacart:cart-changed', {
				detail: { by: 'add-on' },
			} )
		);

	it( 'draws the summary anew when an extension changed the cart, and keeps what was typed', async () => {
		const form = open( '40.00' );
		serve( {
			page: async () => ( { status: 200, text: page( '52.00' ) } ),
		} );
		const email = form.querySelector(
			'[name="email"]'
		) as HTMLInputElement;
		email.value = 'new@example.com';

		changedByAnAddOn();
		await settle();

		expect( form.textContent ).toContain( '€52.00' );
		expect( form.querySelector( '[name="email"]' ) ).toBe( email );
		expect( email.value ).toBe( 'new@example.com' );
	} );

	it( 'leaves the page alone when the cart changed on the way to the receipt', async () => {
		const form = open();
		const shown = vi.fn( async () => ( {
			status: 200,
			text: page( '52.00' ),
		} ) );
		let place: ( answer: Answer ) => void = () => undefined;
		serve( {
			page: shown,
			checkout: () =>
				new Promise( ( resolve ) => {
					place = resolve;
				} ),
		} );
		form.requestSubmit();
		await settle();
		changedByAnAddOn();
		await settle();
		expect( shown ).not.toHaveBeenCalled();

		place( {
			status: 201,
			json: { receipt_url: '/receipt/', redirect_url: null },
		} );
		await settle();
		expect( navigate ).toHaveBeenCalledWith( '/receipt/' );
		expect( shown ).not.toHaveBeenCalled();
	} );

	it( 'shows the new total, and why there is no order, when the cart changed while one was refused', async () => {
		const form = open();
		let place: ( answer: Answer ) => void = () => undefined;
		serve( {
			page: async () => ( { status: 200, text: page( '52.00' ) } ),
			checkout: () =>
				new Promise( ( resolve ) => {
					place = resolve;
				} ),
		} );
		form.requestSubmit();
		await settle();
		changedByAnAddOn();
		place( { status: 422, json: { code: 'x', message: 'No stock.' } } );
		await settle();

		expect( form.textContent ).toContain( '€52.00' );
		expect( form.textContent ).toContain( 'No stock.' );
	} );

	it( 'draws the summary anew when the cart was joined with the one the account held', async () => {
		const summaryPage = vi.fn( () =>
			Promise.resolve( {
				status: 200,
				text: '<p class="orillacart-notice">An item is no longer sold.</p>',
			} )
		);
		serve( {
			page: summaryPage,
			checkout: () =>
				Promise.resolve( {
					status: 409,
					json: {
						code: 'orillacart_cart_joined',
						message:
							'Your cart now also holds what you had left in it before. Look it over, then order.',
					},
				} ),
		} );
		const form = open();

		form.requestSubmit();
		await settle();

		expect( summaryPage ).toHaveBeenCalled();
	} );

	it( 'draws only what the order costs anew, and keeps what the shopper typed and the owner put between', async () => {
		const between = ( total: string, note: string ) =>
			page( total ).replace(
				'<input name="billing.postcode"',
				`<p id="note">${ note }</p><input name="billing.postcode"`
			);
		serve( {
			page: () =>
				Promise.resolve( {
					status: 200,
					text: between( '45.00', 'Another copy' ),
				} ),
			checkout: never,
		} );
		document.body.innerHTML = between( '40.00', 'We pack by hand.' );
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		bindCheckout( form );
		const postcode = form.querySelector(
			'[name="billing.postcode"]'
		) as HTMLInputElement;
		postcode.value = '9000';

		postcode.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await settle();

		expect( form.isConnected ).toBe( true );
		expect( postcode.isConnected ).toBe( true );
		expect( postcode.value ).toBe( '9000' );
		expect( form.querySelector( '#note' )?.textContent ).toBe(
			'We pack by hand.'
		);
		expect(
			form.querySelector( '.orillacart-total td' )?.textContent
		).toBe( '€45.00' );
		expect( form.querySelector( '[aria-busy]' ) ).toBeNull();
	} );

	it( 'loads the page anew rather than lose the form when the checkout has other parts now', async () => {
		serve( {
			page: () =>
				Promise.resolve( {
					status: 200,
					text: page( '45.00' ).replace(
						'checkout-place-order',
						'checkout-totals'
					),
				} ),
			checkout: never,
		} );
		const form = open();

		form.querySelector( '[name="billing.postcode"]' )?.dispatchEvent(
			new Event( 'change', { bubbles: true } )
		);
		await settle();

		expect( reloadPage ).toHaveBeenCalled();
		expect( form.isConnected ).toBe( true );
	} );

	it( 'goes to the provider over http(s) only, and to the receipt otherwise', async () => {
		for ( const [ redirect, to ] of [
			[
				'https://pay.example/session/1',
				'https://pay.example/session/1',
			],
			[ 'javascript:alert(document.cookie)', '/receipt/' ],
		] ) {
			vi.mocked( navigate ).mockClear();
			serve( {
				page: () =>
					Promise.resolve( { status: 200, text: page( '40.00' ) } ),
				checkout: () =>
					Promise.resolve( {
						status: 201,
						json: {
							receipt_url: '/receipt/',
							redirect_url: redirect,
						},
					} ),
			} );
			open();

			(
				document.querySelector( 'form' ) as HTMLFormElement
			 ).requestSubmit();
			await settle();

			expect( navigate ).toHaveBeenCalledWith( to );
		}
	} );

	it( 'goes to the cart when the cart emptied', async () => {
		serve( {
			page: () =>
				Promise.resolve( { status: 200, text: page( '40.00' ) } ),
			checkout: () =>
				Promise.resolve( {
					status: 422,
					json: {
						code: 'orillacart_cart_empty',
						message: 'The cart is empty.',
					},
				} ),
		} );
		open();

		( document.querySelector( 'form' ) as HTMLFormElement ).requestSubmit();
		await settle();

		expect( navigate ).toHaveBeenCalledWith( '/cart/' );
	} );

	it( 'says the order may exist when the answer cannot be read, with the way to the orders', async () => {
		serve( {
			page: () =>
				Promise.resolve( { status: 200, text: page( '40.00' ) } ),
			checkout: () =>
				Promise.resolve( { status: 200, text: '<html>Notice</html>' } ),
		} );
		const form = open();

		form.requestSubmit();
		await settle();

		expect( navigate ).not.toHaveBeenCalled();
		expect( message( form ) ).toContain( 'may have been placed' );
		expect(
			form
				.querySelector( `${ PLACE } [data-orillacart-message] a` )
				?.getAttribute( 'href' )
		).toBe( '/account/' );
		expect( button( form ).disabled ).toBe( false );
	} );

	it( 'marks the terms box when the terms were not accepted', async () => {
		serve( {
			page: () =>
				Promise.resolve( { status: 200, text: page( '40.00' ) } ),
			checkout: () =>
				Promise.resolve( {
					status: 422,
					json: {
						code: 'orillacart_terms_not_accepted',
						message: 'Accept the terms of sale to order.',
					},
				} ),
		} );
		const form = open();

		form.requestSubmit();
		await settle();

		const terms = form.querySelector( '[name="accepts_terms"]' );
		expect( terms?.getAttribute( 'aria-invalid' ) ).toBe( 'true' );
		expect( terms?.parentElement?.textContent ).toContain(
			'Accept the terms of sale'
		);
	} );

	const withDownload = ( total: string, files = '7' ) =>
		page( total ).replace(
			'<button type="submit"',
			`<p class="orillacart-field"><input type="checkbox" name="downloads_now" value="${ files }" data-orillacart-field="downloads_now"></p>$&`
		);

	it( 'asks again after the last download leaves the cart and another is added', async () => {
		let answer: Answer = { status: 200, text: withDownload( '48.00' ) };
		serve( { page: async () => answer } );
		const form = open();
		const box = () =>
			form.querySelector< HTMLInputElement >( '[name="downloads_now"]' );

		changedByAnAddOn();
		await settle();
		box()?.click();
		expect( box()?.checked ).toBe( true );

		answer = { status: 503 };
		changedByAnAddOn();
		await settle();
		expect( box()?.checked ).toBe( true );

		answer = { status: 200, text: page( '40.00' ) };
		changedByAnAddOn();
		await settle();
		expect( box() ).toBeNull();

		answer = { status: 200, text: withDownload( '52.00' ) };
		changedByAnAddOn();
		await settle();
		expect( box()?.checked ).toBe( false );
		form.requestSubmit();
		await settle();
		expect( orders() ).toHaveLength( 1 );
		expect( orders()[ 0 ]?.body ).not.toHaveProperty( 'downloads_now' );
	} );

	it( 'keeps the tick about downloads only for the files it was given for', async () => {
		let text = withDownload( '48.00', '7,8' );
		serve( {
			page: async () => ( { status: 200, text } ),
			checkout: async () => ( {
				status: 422,
				json: {
					code: 'orillacart_downloads_not_accepted',
					message: 'Tick the box about your downloads to order.',
				},
			} ),
		} );
		const form = open();
		const box = () =>
			form.querySelector( '[name="downloads_now"]' ) as HTMLInputElement;
		const drawn = async ( files: string ) => {
			text = withDownload( '48.00', files );
			changedByAnAddOn();
			await settle();
		};
		await drawn( '7,8' );
		box().click();

		await drawn( '8' );
		expect( box().checked ).toBe( true );
		await drawn( '9' );
		expect( box().checked ).toBe( false );

		// Swapped in another tab, and ordered before the page knows: the shop refuses, and the box is about the new file.
		box().click();
		text = withDownload( '48.00', '10' );
		form.requestSubmit();
		await settle();
		expect( orders()[ 0 ]?.body ).toMatchObject( { downloads_now: [ 9 ] } );
		expect( box().value ).toBe( '10' );
		expect( box().checked ).toBe( false );
		expect( box().parentElement?.textContent ).toContain(
			'Tick the box about your downloads'
		);
	} );

	it( 'keeps the tick about downloads when the totals are drawn anew, and says its refusal beside it', async () => {
		serve( {
			page: () =>
				Promise.resolve( {
					status: 200,
					text: withDownload( '41.00' ),
				} ),
			checkout: () =>
				Promise.resolve( {
					status: 422,
					json: {
						code: 'orillacart_downloads_not_accepted',
						message: 'Tick the box about your downloads to order.',
					},
				} ),
		} );
		document.body.innerHTML = withDownload( '40.00' );
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		bindCheckout( form );
		const ticked = () =>
			form.querySelector( '[name="downloads_now"]' ) as HTMLInputElement;
		const before = ticked();
		before.click();
		form.querySelector( '[name="billing.postcode"]' )?.dispatchEvent(
			new Event( 'change', { bubbles: true } )
		);
		await settle();

		expect( ticked() ).not.toBe( before );
		expect( ticked().checked ).toBe( true );

		ticked().click();
		changedByAnAddOn();
		await settle();
		expect( ticked().checked ).toBe( false );
		form.requestSubmit();
		await settle();
		expect( ticked().parentElement?.textContent ).toContain(
			'Tick the box about your downloads'
		);
	} );

	it( 'turns the button back on and prices again when the browser shows the kept page', async () => {
		serve( {
			page: () =>
				Promise.resolve( { status: 200, text: page( '41.00' ) } ),
			checkout: never,
		} );
		const form = open();
		form.requestSubmit();
		await settle();
		expect( button( form ).disabled ).toBe( true );

		const shown = new Event( 'pageshow' ) as PageTransitionEvent;
		Object.defineProperty( shown, 'persisted', { value: true } );
		window.dispatchEvent( shown );
		await settle();

		expect( button( form ).disabled ).toBe( false );
		expect(
			form.querySelector< HTMLInputElement >( '[name="expected_total"]' )
				?.value
		).toBe( '41.00' );
	} );
} );
