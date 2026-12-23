import { bindPayNow } from '../paynow';
import { NO_HEADERS } from './support/no-headers';

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

describe( 'Pay now', () => {
	it( 'opens again when Back from the payment provider shows the kept receipt', async () => {
		window.orillacartStorefront = {
			api: 'https://shop.test/wp-json/orillacart/v1',
			nonce: 'n',
		};
		window.fetch = jest.fn( () =>
			Promise.resolve( {
				headers: NO_HEADERS,
				status: 200,
				ok: true,
				json: () =>
					Promise.resolve( {
						receipt_url: 'https://shop.test/receipt/',
						// Not a web address: the receipt reloads, which jsdom does not do.
						redirect_url: null,
					} ),
			} as Response )
		) as typeof fetch;
		document.body.innerHTML = `
			<form data-orillacart-pay-now="r1">
				<input type="radio" name="payment" value="card" checked>
				<button type="submit">Pay now</button>
			</form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		const button = form.querySelector( 'button' ) as HTMLButtonElement;
		bindPayNow( form );

		form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
		await flush();
		await flush();
		expect( window.fetch ).toHaveBeenCalledTimes( 1 );
		expect( button.disabled ).toBe( true );

		const back = new Event( 'pageshow' ) as PageTransitionEvent;
		Object.defineProperty( back, 'persisted', { value: true } );
		window.dispatchEvent( back );

		expect( button.disabled ).toBe( false );
		// jsdom cannot reload the page, and says so (@wordpress/jest-console's matcher, not in Jest's types).
		(
			expect( console ) as unknown as { toHaveErrored: () => void }
		 ).toHaveErrored();
	} );
} );
