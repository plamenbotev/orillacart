import apiFetch from '@wordpress/api-fetch';

import { saveRecord } from '../api';

vi.mock( '@wordpress/api-fetch', () => ( {
	default: vi.fn( () => Promise.resolve( {} ) ),
} ) );

describe( 'saving a record of a list', () => {
	it( "sends a new one to the list's address", async () => {
		await saveRecord( '/orillacart/v1/carriers', null, { name: 'Post' } );
		expect( apiFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/carriers',
			method: 'POST',
			data: { name: 'Post' },
		} );
	} );

	it( "sends a change to the record's own address", async () => {
		await saveRecord( '/orillacart/v1/carriers', 7, { name: 'Post' } );
		expect( apiFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/carriers/7',
			method: 'PUT',
			data: { name: 'Post' },
		} );
	} );

	it( 'keeps an id of text inside its part of the address', async () => {
		await saveRecord( '/orillacart/v1/customers/3/addresses', 'a/b', {} );
		expect( apiFetch ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				path: '/orillacart/v1/customers/3/addresses/a%2Fb',
			} )
		);
	} );
} );
