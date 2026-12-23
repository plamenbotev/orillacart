import { bindWithdrawal } from '../withdrawal';
import { NO_HEADERS } from './support/no-headers';

type Call = { url: string; body: unknown };

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

/**
 * Plays the server: the order's items, then anything else answered as a withdrawal recorded.
 *
 * @param itemsLoad When the order's items arrive.
 */
function serve( itemsLoad: Promise< void > ): Call[] {
	const calls: Call[] = [];
	window.fetch = jest.fn( ( url: RequestInfo | URL, init?: RequestInit ) => {
		calls.push( {
			url: String( url ),
			body: JSON.parse( String( init?.body ?? 'null' ) ),
		} );
		const items = String( url ).endsWith( '/withdrawals/orders' );
		return ( items ? itemsLoad : Promise.resolve() ).then(
			() =>
				( {
					headers: NO_HEADERS,
					status: 200,
					ok: true,
					json: () =>
						Promise.resolve(
							items
								? {
										number: 7,
										lines: [
											{
												line: 0,
												name: 'Lamp',
												quantity: 2,
											},
										],
									}
								: {
										number: 7,
										name: 'Ada',
										confirmation_email: 'ada@example.com',
										items: [],
										declared_at: '2026-12-19T10:00:00Z',
									}
						),
				} ) as Response
		);
	} ) as typeof fetch;
	return calls;
}

function page(): HTMLFormElement {
	window.orillacartStorefront = {
		api: 'https://shop.test/wp-json/orillacart/v1',
		nonce: 'n',
	};
	document.body.innerHTML = `
		<form data-orillacart-withdrawal="h1">
			<input name="name" value="Ada">
			<input name="confirmation_email" value="ada@example.com">
			<fieldset data-orillacart-withdrawal-items hidden><div data-orillacart-withdrawal-lines></div></fieldset>
			<button type="submit">Confirm</button>
			<p data-orillacart-message></p>
		</form>
		<div data-orillacart-withdrawal-done hidden></div>`;
	return document.querySelector( 'form' ) as HTMLFormElement;
}

const sent = ( calls: Call[] ) =>
	calls.filter( ( call ) => call.url.endsWith( '/withdrawals' ) );

describe( 'withdrawing', () => {
	it( 'sends nothing when none of the items is chosen', async () => {
		const calls = serve( Promise.resolve() );
		const form = page();
		bindWithdrawal( form );
		await flush();
		await flush();
		const select = form.querySelector( 'select' ) as HTMLSelectElement;
		select.value = '0';

		form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
		await flush();

		expect( sent( calls ) ).toEqual( [] );
		expect(
			form.querySelector( '[data-orillacart-message]' )?.textContent
		).toContain( 'at least one item' );
	} );

	it( 'sends nothing before the items are shown', async () => {
		const calls = serve( new Promise( () => undefined ) );
		const form = page();
		bindWithdrawal( form );

		form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
		await flush();

		expect( sent( calls ) ).toEqual( [] );
	} );

	it( 'names the items chosen', async () => {
		const calls = serve( Promise.resolve() );
		const form = page();
		bindWithdrawal( form );
		await flush();
		await flush();
		( form.querySelector( 'select' ) as HTMLSelectElement ).value = '1';

		form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
		await flush();
		await flush();

		expect( sent( calls )[ 0 ]?.body ).toMatchObject( {
			items: [ { line: 0, quantity: 1 } ],
		} );
	} );
} );
