import type { MockedFunction } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { hasUnsavedChanges } from '../../shared/useUnsavedChanges';
import { ApiKeysCard } from '../ApiKeysCard';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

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
	afterEach( () => {
		mockedFetch.mockReset();
	} );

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
					holder: 'integration',
					prefix: 'oc_3f9a1c2b',
					created_at: '2026-12-17T08:00:00+00:00',
					last_used_at: null,
					client: null,
				},
			] );
		} );
		const user = userEvent.setup( { delay: null } );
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
		// Nor who holds it: an assistant's key and an app's open different doors.
		expect( screen.getByLabelText( 'It is for' ) ).toHaveValue( '' );
		expect( make ).toBeDisabled();
		// An app's key has no assistant to choose for.
		expect(
			screen.queryByRole( 'button', { name: 'Choose…' } )
		).not.toBeInTheDocument();
		await user.selectOptions(
			screen.getByLabelText( 'It is for' ),
			'assistant'
		);
		await user.click( make );

		expect( posted ).toEqual( [
			{
				name: 'Accounting',
				scope: 'read',
				role: 'orillacart_order_desk',
				holder: 'assistant',
			},
		] );
	} );

	it( 'keeps a key half typed from being left unasked, and makes it once however often it is sent', async () => {
		let answer: ( value: unknown ) => void = () => undefined;
		mockedFetch.mockImplementation( ( options ) => {
			if ( options.path === '/orillacart/v1/api-keys/roles' ) {
				return Promise.resolve( { roles } );
			}
			if ( options.method === 'POST' ) {
				return new Promise( ( resolve ) => {
					answer = resolve;
				} );
			}
			return Promise.resolve( [] );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <ApiKeysCard catalogue={ null } /> );
		await screen.findByRole( 'option', { name: 'Order desk' } );

		await user.type( screen.getByLabelText( 'New key for' ), 'Accounting' );
		expect( hasUnsavedChanges() ).toBe( true );
		await user.selectOptions(
			screen.getByLabelText( 'Within the role' ),
			'orillacart_order_desk'
		);
		await user.selectOptions(
			screen.getByLabelText( 'It is for' ),
			'integration'
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Make the key' } )
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Make the key' } )
		);
		answer( { key: 'oc_secret', api_key: {} } );

		expect( await screen.findByText( 'oc_secret' ) ).toBeVisible();
		expect(
			mockedFetch.mock.calls.filter(
				( [ request ] ) => request.method === 'POST'
			)
		).toHaveLength( 1 );
		expect( hasUnsavedChanges() ).toBe( false );
	} );
} );
