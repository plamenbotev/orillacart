import type { MockedFunction } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

import toolAreas from '../../../../tests/Unit/Assistant/tool-areas.json';
import { AREAS, AssistantModal } from '../AssistantModal';
import type { ApiKey, AssistantCatalogue } from '../api';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const key: ApiKey = {
	id: 3,
	name: 'Claude',
	user_id: 1,
	user: 'admin',
	scope: 'read_write',
	role: 'orillacart_shop_manager',
	holder: 'assistant',
	prefix: 'oc_12345678',
	created_at: '2026-10-26T08:00:00+00:00',
	last_used_at: null,
	client: null,
};

const catalogue: AssistantCatalogue = {
	endpoint: 'https://shop.example/wp-json/orillacart/v1/mcp',
	oauth: true,
	areas: [
		{
			area: 'Ordering',
			add_on: false,
			tools: [
				{
					name: 'list_orders',
					title: 'List orders',
					description: 'A page of orders.',
					risk: null,
					read_only: true,
				},
			],
		},
		{
			area: 'Tax',
			add_on: false,
			tools: [
				{
					name: 'show_tax_settings',
					title: 'Show tax settings',
					description: 'How the shop taxes.',
					risk: null,
					read_only: true,
				},
			],
		},
		{
			area: 'Parcel Co',
			add_on: true,
			tools: [
				{
					name: 'parcelco_book_pickup',
					title: 'Book a pickup',
					description: 'Asks Parcel Co to collect.',
					risk: null,
					read_only: false,
				},
			],
		},
	],
};

describe( 'AssistantModal', () => {
	it( 'keeps what the owner leaves out and what they want to be asked about', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			if ( options.path?.endsWith( '/allowances' ) ) {
				return Promise.resolve( { allowances: [] } );
			}
			return Promise.resolve(
				options.method === 'PUT'
					? options.data
					: {
							off_areas: [],
							off: [],
							list: 'all',
							ask: [
								'money',
								'deleting',
								'customers',
								'opening',
								'publishing',
							],
						}
			);
		} );
		const onClose = vi.fn();
		render(
			<AssistantModal
				apiKey={ key }
				catalogue={ catalogue }
				onClose={ onClose }
			/>
		);

		const tax =
			await screen.findByLabelText< HTMLInputElement >( 'Tax (1 tools)' );
		expect( tax.checked ).toBe( true );
		// An add-on's tools are listed one by one under its name.
		expect(
			screen.getByLabelText< HTMLInputElement >( 'Book a pickup' ).checked
		).toBe( true );

		fireEvent.click( tax );
		fireEvent.click( screen.getByLabelText( 'Book a pickup' ) );
		fireEvent.click(
			screen.getByLabelText(
				'Money moves: refunds, orders marked paid, gift card balances'
			)
		);
		fireEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );

		await waitFor( () => expect( onClose ).toHaveBeenCalled() );
		expect( mockedFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/api-keys/3/assistant',
			method: 'PUT',
			data: {
				off_areas: [ 'Tax' ],
				off: [ 'parcelco_book_pickup' ],
				list: 'all',
				ask: [ 'deleting', 'customers', 'opening', 'publishing' ],
			},
		} );
	} );

	it( 'lists the tools not asked again and asks again for one', async () => {
		let allowances = [
			{ tool: 'show_tax_settings', until: '2026-11-11T10:00:00+00:00' },
			{ tool: 'list_orders', until: '2026-11-11T11:00:00+00:00' },
		];
		mockedFetch.mockImplementation( ( options ) => {
			if ( options.path === '/orillacart/v1/api-keys/3/assistant' ) {
				return Promise.resolve( {
					off_areas: [],
					off: [],
					list: 'all',
					ask: [ 'changes' ],
					allow_minutes: 60,
				} );
			}
			if ( options.method === 'DELETE' ) {
				allowances = allowances.filter(
					( allowance ) =>
						! options.path?.endsWith( '/' + allowance.tool )
				);
			}
			return Promise.resolve( { allowances } );
		} );
		render(
			<AssistantModal
				apiKey={ key }
				catalogue={ catalogue }
				onClose={ vi.fn() }
			/>
		);

		expect(
			await screen.findByText( /Show tax settings, until/ )
		).toBeTruthy();
		expect(
			screen.getByLabelText< HTMLSelectElement >(
				'A yes on the shop’s page may stop the asking for that tool for'
			).value
		).toBe( '60' );
		const [ first ] = screen.getAllByRole( 'button', {
			name: 'Ask again',
		} );
		fireEvent.click( first as HTMLElement );

		await waitFor( () =>
			expect(
				screen.queryByText( /Show tax settings, until/ )
			).toBeNull()
		);
		expect( mockedFetch ).toHaveBeenCalledWith( {
			path: '/orillacart/v1/api-keys/3/assistant/allowances/show_tax_settings',
			method: 'DELETE',
		} );
		expect( screen.getByText( /List orders, until/ ) ).toBeTruthy();
	} );

	it( 'names every area of the shop’s tools for the owner', () => {
		// The extensions' area goes by the add-on's own name.
		const unnamed = new Set( Object.values( toolAreas ) );
		unnamed.delete( 'Extensions' );
		Object.keys( AREAS ).forEach( ( area ) => unnamed.delete( area ) );

		expect( [ ...unnamed ] ).toEqual( [] );
	} );
} );
