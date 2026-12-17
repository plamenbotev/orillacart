import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { ApiKeysCard } from '../ApiKeysCard';

jest.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const roles = [
	{
		slug: 'orillacart_shop_manager',
		name: 'Shop manager',
		capabilities: [ 'manage_orillacart' ],
	},
	{
		slug: 'orillacart_order_desk',
		name: 'Order desk',
		capabilities: [ 'orillacart_orders' ],
	},
];

describe( 'ApiKeysCard', () => {
	afterEach( () => mockedFetch.mockReset() );

	it( 'makes a key only once its role is chosen, and says each key’s role', async () => {
		const posted: unknown[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			if ( options.path === '/orillacart/v1/api-keys/roles' ) {
				return Promise.resolve( { roles } );
			}
			if ( options.method === 'POST' ) {
				posted.push( options.data );
				return Promise.resolve( { key: 'oc_secret', api_key: {} } );
			}
			return Promise.resolve( [
				{
					id: 3,
					name: 'Warehouse',
					user_id: 1,
					user: 'Ada',
					scope: 'read',
					role: 'orillacart_order_desk',
					prefix: 'oc_3f9a1c2b',
					created_at: '2026-12-17T08:00:00+00:00',
					last_used_at: null,
					client: null,
				},
			] );
		} );
		const user = userEvent.setup();
		render( <ApiKeysCard catalogue={ null } /> );

		// The key there is says what it is held to.
		expect(
			await screen.findByRole( 'cell', { name: 'Order desk' } )
		).toBeVisible();

		await user.type( screen.getByLabelText( 'New key for' ), 'Accounting' );
		const make = screen.getByRole( 'button', { name: 'Make the key' } );
		// No role is chosen for the manager.
		expect( screen.getByLabelText( 'Within the role' ) ).toHaveValue( '' );
		expect( make ).toBeDisabled();

		await user.selectOptions(
			screen.getByLabelText( 'Within the role' ),
			'orillacart_order_desk'
		);
		await user.click( make );

		expect( posted ).toEqual( [
			{
				name: 'Accounting',
				scope: 'read',
				role: 'orillacart_order_desk',
			},
		] );
	} );
} );
