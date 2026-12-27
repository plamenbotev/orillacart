import { bindWithdrawal, bindWithdrawalDeclare } from '../withdrawal';
import { NO_HEADERS } from './support/no-headers';

type Call = { url: string; body: unknown };

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

/**
 * Plays the server: the order's items, then anything else answered as a withdrawal recorded.
 *
 * @param itemsLoad When the order's items arrive.
 * @param filed     What the link's withdrawal is filed for already.
 */
function serve(
	itemsLoad: Promise< void >,
	filed: { name: string; quantity: number }[] | null = null
): Call[] {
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
										filed,
										proof: filed ? 'missing' : null,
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

describe( 'declaring without an account', () => {
	function declaration(): HTMLFormElement {
		page();
		document.body.innerHTML = `
			<div><form data-orillacart-withdrawal-declare>
				<input name="number" value="#1001">
				<input name="email" value="ada@example.com">
				<input name="name" value="Ada">
				<input type="radio" name="scope" value="whole" checked>
				<input type="radio" name="scope" value="part">
				<p data-orillacart-withdrawal-part hidden><textarea name="part">one lamp</textarea></p>
				<button type="submit">Confirm</button>
				<p data-orillacart-message></p>
			</form>
			<div data-orillacart-withdrawal-done tabindex="-1" hidden></div></div>`;
		return document.querySelector( 'form' ) as HTMLFormElement;
	}
	const submit = async ( form: HTMLFormElement ) => {
		form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
		await flush();
		await flush();
	};

	it( 'sends the whole order in one step, and says what was sent', async () => {
		const calls = serve( Promise.resolve() );
		const form = declaration();
		bindWithdrawalDeclare( form );

		await submit( form );

		expect( calls ).toHaveLength( 1 );
		expect( calls[ 0 ]?.url ).toMatch( /\/withdrawals\/declarations$/ );
		expect( calls[ 0 ]?.body ).toEqual( {
			number: 1001,
			email: 'ada@example.com',
			name: 'Ada',
			part: null,
		} );
		expect( form.hidden ).toBe( true );
		expect(
			document.querySelector( '[data-orillacart-withdrawal-done]' )
				?.textContent
		).toContain( 'We received your withdrawal' );
	} );

	it( 'asks which items only when it is not the whole order', async () => {
		const calls = serve( Promise.resolve() );
		const form = declaration();
		bindWithdrawalDeclare( form );
		const some = form.querySelector( '[value="part"]' ) as HTMLInputElement;
		some.checked = true;
		some.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		expect(
			form.querySelector< HTMLElement >(
				'[data-orillacart-withdrawal-part]'
			)?.hidden
		).toBe( false );

		await submit( form );

		expect( calls[ 0 ]?.body ).toMatchObject( { part: 'one lamp' } );
	} );
} );

describe( 'saying whether a filed withdrawal is theirs', () => {
	it.each( [
		[ 'mine', true ],
		[ 'not-mine', false ],
	] )( 'sends the answer of the button "%s"', async ( name, mine ) => {
		const calls = serve( Promise.resolve(), [
			{ name: 'Lamp', quantity: 2 },
		] );
		const form = page();
		form.insertAdjacentHTML(
			'beforebegin',
			`<form data-orillacart-withdrawal-mine hidden><ul data-orillacart-withdrawal-filed></ul><p data-orillacart-message></p><button>Yes</button></form>
			<form data-orillacart-withdrawal-not-mine><p data-orillacart-message></p><button>No</button></form>`
		);
		bindWithdrawal( form );
		await flush();
		await flush();
		expect( form.hidden ).toBe( true );
		expect(
			document.querySelector( '[data-orillacart-withdrawal-filed]' )
				?.textContent
		).toBe( '2 × Lamp' );
		expect( calls ).toHaveLength( 1 );

		document
			.querySelector( `[data-orillacart-withdrawal-${ name }]` )
			?.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
		await flush();
		await flush();

		expect( calls[ 1 ]?.url ).toMatch( /\/withdrawals\/answers$/ );
		expect( calls[ 1 ]?.body ).toEqual( { token: 'h1', mine } );
		document
			.querySelectorAll( 'form' )
			.forEach( ( each ) => expect( each.hidden ).toBe( true ) );
	} );
} );
