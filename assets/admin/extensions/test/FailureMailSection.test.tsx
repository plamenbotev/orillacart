import type { MockedFunction } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { FailureMailSection } from '../FailureMailSection';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

it( 'shows whether the owner is written to, and saves the choice', async () => {
	mockedFetch.mockImplementation( ( options ) =>
		Promise.resolve(
			( options as { data?: unknown } ).data ?? { send: true }
		)
	);
	render( <FailureMailSection onError={ vi.fn() } /> );
	const choice = await screen.findByLabelText( 'Write to me' );
	expect( choice ).toBeChecked();

	const user = userEvent.setup();
	await user.click( choice );
	await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
	await waitFor( () =>
		expect( mockedFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/orillacart/v1/addons/extensions/failure-mail',
				method: 'PUT',
				data: { send: false },
			} )
		)
	);
	await waitFor( () =>
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeDisabled()
	);
} );
