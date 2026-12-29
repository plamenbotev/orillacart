import type { MockedFunction } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { ShopperValuesSection } from '../ShopperValuesSection';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

it( 'shows what is kept in browsers, says what it needs, and saves the choice', async () => {
	mockedFetch.mockImplementation( ( options ) =>
		Promise.resolve(
			( options as { data?: unknown } ).data ?? { keep: 'agreed' }
		)
	);
	render( <ShopperValuesSection onError={ vi.fn() } /> );
	const choice = await screen.findByLabelText( 'Keep them' );
	expect( choice ).toHaveValue( 'agreed' );
	expect( screen.getByText( /Consent API/ ) ).toBeVisible();

	const user = userEvent.setup();
	await user.selectOptions( choice, 'never' );
	expect( screen.queryByText( /Consent API/ ) ).toBeNull();
	await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
	await waitFor( () =>
		expect( mockedFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/orillacart/v1/addons/extensions/shopper-values',
				method: 'PUT',
				data: { keep: 'never' },
			} )
		)
	);
	await waitFor( () =>
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeDisabled()
	);
} );
