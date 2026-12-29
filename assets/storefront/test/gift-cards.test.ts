import type { MockedFunction } from 'vitest';
import { api } from '../api';
import { bindGiftCards } from '../gift-cards';

vi.mock( '../api' );
const mockedApi = api as MockedFunction< typeof api >;

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

describe( 'gift card codes', () => {
	afterEach( () => {
		mockedApi.mockReset();
	} );

	it( 'applies a code on Enter and removes one, as the coupon box does', async () => {
		document.body.innerHTML = `
			<form>
				<div data-orillacart-gift-cards>
					<button type="button" data-orillacart-remove-gift-card="AB/12">×</button>
					<input data-orillacart-gift-card-code>
					<button type="button" data-orillacart-apply-gift-card>Apply</button>
					<p data-orillacart-message></p>
				</div>
			</form>`;
		const form = document.querySelector( 'form' ) as HTMLFormElement;
		mockedApi.mockResolvedValue( { ok: true, status: 200, data: {} } );
		const refresh = vi.fn( () => Promise.resolve() );
		bindGiftCards( form, refresh );

		const field = form.querySelector( 'input' ) as HTMLInputElement;
		field.value = ' GIFT-1 ';
		field.dispatchEvent(
			new KeyboardEvent( 'keydown', {
				key: 'Enter',
				bubbles: true,
				cancelable: true,
			} )
		);
		await flush();
		expect( mockedApi ).toHaveBeenLastCalledWith(
			'POST',
			'/cart/gift-cards',
			{ code: 'GIFT-1' }
		);
		expect( field.value ).toBe( '' );

		(
			form.querySelector(
				'[data-orillacart-remove-gift-card]'
			) as HTMLButtonElement
		 ).click();
		await flush();
		expect( mockedApi ).toHaveBeenLastCalledWith(
			'DELETE',
			'/cart/gift-cards/AB%2F12'
		);
		expect( refresh ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'says to enter a code when the field is empty', async () => {
		document.body.innerHTML = `
			<div data-orillacart-gift-cards>
				<input data-orillacart-gift-card-code>
				<button type="button" data-orillacart-apply-gift-card>Apply</button>
				<p data-orillacart-message></p>
			</div>`;
		bindGiftCards( document.body, () => Promise.resolve() );
		(
			document.querySelector(
				'[data-orillacart-apply-gift-card]'
			) as HTMLButtonElement
		 ).click();
		await flush();
		expect( mockedApi ).not.toHaveBeenCalled();
		expect(
			document.querySelector( '[data-orillacart-message]' )?.textContent
		).toBe( 'Enter the code of the gift card.' );
	} );
} );
