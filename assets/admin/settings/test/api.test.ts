import type { MockedFunction } from 'vitest';
import apiFetch from '@wordpress/api-fetch';

import { saveSettings, settingsInput, type Settings } from '../api';
import { stored } from '../testing';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

describe( 'saveSettings', () => {
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	// PLAN 1141: an empty list of countries meant every country; it is refused now, and every country is the
	// field left out.
	it( 'says every country by leaving the countries out, never with an empty list', async () => {
		mockedFetch.mockResolvedValue( stored );
		const input = settingsInput( {
			...stored,
			sell_to: [],
		} as unknown as Settings );

		await saveSettings( input );

		expect( mockedFetch ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				data: expect.objectContaining( { sell_to: null } ),
			} )
		);
	} );
} );
