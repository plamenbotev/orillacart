import type { MockedFunction } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { CustomerCard } from '../CustomerCard';
import type { Customer } from '../api';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

type Request = { path: string; method?: string; data?: unknown };

const HOME = {
	first_name: 'Ada',
	last_name: 'Lovelace',
	street: '1 Vitosha Blvd',
	city: 'Sofia',
	postcode: '1000',
	country: 'BG',
	phone: '+359 2 000 0000',
	state: null,
};

const ADA: Customer = {
	id: 3,
	email: 'ada@example.com',
	first_name: 'Ada',
	last_name: 'Lovelace',
	registered_at: '2026-10-17T12:00:00+00:00',
	billing: HOME,
	shipping_address: HOME,
	orders: 2,
	group_ids: [],
	addresses: [
		{ id: 'ab12cd34', address: HOME, billing: true, shipping: true },
	],
	lifetime_value: {
		currency: 'EUR',
		spent: '25',
		paid_orders: 2,
		average: '12.5',
		first_order_at: '2026-10-17T12:00:00+00:00',
		last_order_at: '2026-11-06T12:00:00+00:00',
	},
	cart_reminders: true,
	newsletter: null,
};

const CREDIT = {
	card: {
		id: 0,
		kind: 'store_credit',
		label: 'Store credit',
		code_end: '',
		initial: '0',
		balance: '20',
		currency: 'EUR',
		expires_at: null,
		active: true,
		recipient_name: '',
		recipient_email: '',
		message: '',
		order_id: null,
		customer_id: 3,
		created_at: '2026-10-20T10:00:00+00:00',
	},
	entries: [
		{
			id: 1,
			amount: '20',
			note: 'Sorry for the wait',
			at: '2026-10-20T10:00:00+00:00',
			order_id: null,
			user: 'Mara',
		},
	],
};

const NO_ORDERS = { orders: [], total: 0, page: 1, pages: 1 };

describe( 'CustomerCard', () => {
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'shows their orders first, a page at a time, and the credit form only when asked', async () => {
		const asked: string[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const { path } = options as Request;
			if ( path.startsWith( '/orillacart/v1/orders?' ) ) {
				asked.push( path );
				return Promise.resolve( {
					orders: [
						{
							number: 41,
							status: 'processing',
							placed_at: '2026-10-20T10:00:00+00:00',
							total: '25',
							currency: 'EUR',
							needs_attention: true,
						},
					],
					total: 11,
					page: 1,
					pages: 2,
				} );
			}
			return Promise.resolve(
				path.endsWith( '/store-credit' )
					? {
							...CREDIT,
							entries: [
								{ ...CREDIT.entries[ 0 ], order_id: 41 },
							],
						}
					: []
			);
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<CustomerCard
				groups={ [] }
				customer={ ADA }
				onSaved={ () => undefined }
				onError={ ( error ) => {
					throw error;
				} }
			/>
		);

		expect(
			await screen.findByRole( 'heading', { name: '11 orders' } )
		).toBeVisible();
		const link = 'admin.php?page=orillacart-orders&order=41';
		expect( screen.getByRole( 'link', { name: '#41' } ) ).toHaveAttribute(
			'href',
			link
		);
		expect( screen.getByText( 'Needs attention' ) ).toBeVisible();
		await user.click( screen.getByRole( 'button', { name: 'Older' } ) );
		expect( asked.at( -1 ) ).toContain( 'customer_id=3&page=2' );

		expect(
			await screen.findByRole( 'link', { name: 'Sorry for the wait' } )
		).toHaveAttribute( 'href', link );
		expect( screen.queryByLabelText( 'Why' ) ).toBeNull();
		await user.click(
			screen.getByRole( 'button', { name: 'Add or take off' } )
		);
		expect( screen.getByLabelText( 'Why' ) ).toBeVisible();
	} );

	it( 'adds an address for shipping and removes one', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path.endsWith( '/store-credit' ) ) {
				return Promise.resolve( CREDIT );
			}
			if ( request.path.startsWith( '/orillacart/v1/countries' ) ) {
				return Promise.resolve( [] );
			}
			if (
				request.path.endsWith( '/notes' ) ||
				request.path.endsWith( '/tax-exemptions' )
			) {
				return Promise.resolve( [] );
			}
			if ( request.path.startsWith( '/orillacart/v1/orders?' ) ) {
				return Promise.resolve( NO_ORDERS );
			}
			return Promise.resolve( ADA );
		} );
		const onSaved = vi.fn();
		const user = userEvent.setup( { delay: null } );
		render(
			<CustomerCard
				groups={ [] }
				customer={ ADA }
				onSaved={ onSaved }
				onError={ ( error ) => {
					throw error;
				} }
			/>
		);

		expect(
			screen.getByText( 'Ada Lovelace, 1 Vitosha Blvd, 1000 Sofia, BG', {
				exact: false,
			} )
		).toBeVisible();
		await user.click(
			screen.getByRole( 'button', { name: 'Add an address' } )
		);
		await user.type( screen.getByLabelText( 'Street' ), '5 Shipka St' );
		await user.click(
			screen.getByLabelText( 'Checkout uses it for shipping' )
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Save address' } )
		);

		expect( mockedFetch ).toHaveBeenCalledWith( {
			path: '/orillacart/v1/customers/3/addresses',
			method: 'POST',
			data: {
				address: expect.objectContaining( { street: '5 Shipka St' } ),
				billing: false,
				shipping: true,
			},
		} );
		expect( onSaved ).toHaveBeenCalledWith( ADA );

		await user.click( screen.getByRole( 'button', { name: 'Remove' } ) );
		await user.click(
			screen.getAllByRole( 'button', { name: 'Remove' } ).at( -1 )!
		);
		expect( mockedFetch ).toHaveBeenCalledWith( {
			path: '/orillacart/v1/customers/3/addresses/ab12cd34',
			method: 'DELETE',
		} );
	} );

	it( 'shows what the customer spent and keeps the shop’s notes', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path.endsWith( '/store-credit' ) ) {
				return Promise.resolve( CREDIT );
			}
			if ( request.path.endsWith( '/tax-exemptions' ) ) {
				return Promise.resolve( [] );
			}
			if ( request.path === '/orillacart/v1/customers/3/notes' ) {
				return Promise.resolve(
					request.method === 'POST'
						? {
								id: 2,
								text: 'Wholesale prices agreed.',
								author: 'Mara',
								created_at: '2026-10-20T10:00:00+00:00',
							}
						: [
								{
									id: 1,
									text: 'Prefers calls.',
									author: null,
									created_at: '2026-10-19T10:00:00+00:00',
								},
							]
				);
			}
			return Promise.resolve( [] );
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<CustomerCard
				groups={ [] }
				customer={ ADA }
				onSaved={ () => undefined }
				onError={ ( error ) => {
					throw error;
				} }
			/>
		);

		expect(
			screen.getByText( 'Paid orders' ).nextSibling
		).toHaveTextContent( '2' );
		expect( await screen.findByText( 'Prefers calls.' ) ).toBeVisible();
		expect(
			await screen.findByRole( 'heading', { name: /^Store credit: / } )
		).toBeVisible();
		expect( screen.getByText( 'Sorry for the wait' ) ).toBeVisible();
		await user.type(
			screen.getByLabelText( 'Note for the shop' ),
			'Wholesale prices agreed.'
		);
		await user.click( screen.getByRole( 'button', { name: 'Add note' } ) );

		expect(
			await screen.findByText( 'Wholesale prices agreed.' )
		).toBeVisible();
		expect( mockedFetch ).toHaveBeenCalledWith( {
			path: '/orillacart/v1/customers/3/notes',
			method: 'POST',
			data: { text: 'Wholesale prices agreed.' },
		} );
		expect( screen.getByLabelText( 'Note for the shop' ) ).toHaveValue(
			''
		);
	} );

	it( 'keeps both groups ticked quickly, one after the other', async () => {
		const answers: Array< () => void > = [];
		const sent: number[][] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/customers/3/groups' ) {
				const ids = ( request.data as { group_ids: number[] } )
					.group_ids;
				sent.push( ids );
				return new Promise( ( resolve ) =>
					answers.push( () => resolve( { group_ids: ids } ) )
				);
			}
			if ( request.path.endsWith( '/store-credit' ) ) {
				return Promise.resolve( CREDIT );
			}
			return Promise.resolve( [] );
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<CustomerCard
				groups={ [
					{ id: 1, name: 'Wholesale', members: 0 },
					{ id: 2, name: 'VIP', members: 0 },
				] }
				customer={ ADA }
				onSaved={ () => undefined }
				onError={ ( error ) => {
					throw error;
				} }
			/>
		);

		await user.click( screen.getByLabelText( 'Wholesale' ) );
		await user.click( screen.getByLabelText( 'VIP' ) );
		expect( screen.getByLabelText( 'Wholesale' ) ).toBeChecked();
		expect( screen.getByLabelText( 'VIP' ) ).toBeChecked();
		// One request at a time: the second waits for the first's answer.
		expect( sent ).toEqual( [ [ 1 ] ] );

		await act( async () => answers.shift()?.() );
		await waitFor( () => expect( sent ).toHaveLength( 2 ) );
		expect( sent[ 1 ] ).toEqual( [ 1, 2 ] );
		await act( async () => answers.shift()?.() );
		expect( screen.getByLabelText( 'Wholesale' ) ).toBeChecked();
		expect( screen.getByLabelText( 'VIP' ) ).toBeChecked();
	} );
} );
