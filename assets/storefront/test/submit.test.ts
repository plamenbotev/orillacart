import type { MockedFunction } from 'vitest';
import { api } from '../api';
import { bindSubmit } from '../submit';

vi.mock( '../api' );
const mockedApi = api as MockedFunction< typeof api >;

// jsdom has no CSS.escape: the names in these tests need none.
( globalThis as { CSS?: { escape: ( value: string ) => string } } ).CSS ??= {
	escape: ( value: string ) => value,
};

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

const form = () => {
	document.body.innerHTML = `
		<form>
			<p class="orillacart-field" data-orillacart-field="register.email"><input name="email"></p>
			<p data-orillacart-message></p>
			<button>Send</button>
		</form>`;
	return document.querySelector( 'form' ) as HTMLFormElement;
};

const submit = async ( element: HTMLFormElement ) => {
	element.dispatchEvent(
		new Event( 'submit', { bubbles: true, cancelable: true } )
	);
	await flush();
};

describe( 'a storefront form sent to the shop', () => {
	afterEach( () => {
		mockedApi.mockReset();
	} );

	it( 'runs its own step with the answer', async () => {
		const element = form();
		mockedApi.mockResolvedValue( { ok: true, status: 200, data: 'made' } );
		const sent = vi.fn();
		bindSubmit( element, () => api( 'POST', '/accounts', {} ), sent );

		await submit( element );

		expect( sent ).toHaveBeenCalledWith( 'made' );
	} );

	it( "shows a refusal beside the form's own name of the field, and clears it on the next send", async () => {
		const element = form();
		mockedApi.mockResolvedValueOnce( {
			ok: false,
			status: 400,
			code: 'orillacart_invalid_input',
			message: 'Some fields are not valid.',
			violations: [ { field: 'email', message: 'Use an email.' } ],
		} );
		const sent = vi.fn();
		bindSubmit( element, () => api( 'POST', '/accounts', {} ), sent, {
			field: ( name ) => `register.${ name }`,
		} );

		await submit( element );

		expect( sent ).not.toHaveBeenCalled();
		expect(
			element.querySelector( '.orillacart-field__error' )?.textContent
		).toBe( 'Use an email.' );
		expect(
			element.querySelector( '[data-orillacart-message]' )?.textContent
		).toBe( 'Check the marked fields.' );

		mockedApi.mockResolvedValueOnce( {
			ok: true,
			status: 200,
			data: null,
		} );
		await submit( element );

		expect(
			element.querySelector( '.orillacart-field__error' )
		).toBeNull();
		expect( sent ).toHaveBeenCalled();
	} );

	it( 'sends nothing when its own check refused', async () => {
		const element = form();
		const sent = vi.fn();
		bindSubmit( element, () => Promise.resolve( null ), sent );

		await submit( element );

		expect( mockedApi ).not.toHaveBeenCalled();
		expect( sent ).not.toHaveBeenCalled();
	} );
} );
