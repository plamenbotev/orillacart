import type { MockedFunction } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { PaymentsScreen } from '../PaymentsScreen';
import { lastWrite } from '../../shared/testing';
import { hasUnsavedChanges } from '../../shared/useUnsavedChanges';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const NOTICE = { selector: '.components-snackbar__content' };

const paypal = {
	gateway: 'paypal',
	name: 'PayPal',
	active: true,
	position: 4,
	countries: [],
	instructions: '',
	receipt_note: '',
	fee: '0',
	fee_percent: '0',
	fee_label: '',
	settings: {
		client_id: 'abc',
		client_secret: '',
		sandbox: true,
		webhook_id: '',
	},
	secrets_set: [ 'client_secret' ],
	fields: [
		{
			key: 'client_id',
			label: 'Client ID',
			type: 'text',
			required: true,
			help: '',
		},
		{
			key: 'client_secret',
			label: 'Secret',
			type: 'secret',
			required: true,
			help: '',
		},
		{
			key: 'sandbox',
			label: 'Sandbox',
			type: 'boolean',
			required: false,
			help: '',
		},
		{
			key: 'webhook_id',
			label: 'Webhook ID',
			type: 'text',
			required: false,
			help: '',
		},
	],
	not_ready: null,
	notification_url:
		'https://shop.test/wp-json/orillacart/v1/payments/paypal/webhook',
};

const cash = {
	...paypal,
	gateway: 'cash_on_delivery',
	name: 'Cash on delivery',
	position: 1,
	settings: {},
	secrets_set: [],
	fields: [],
	notification_url: null,
};

const COUNTRIES = [
	{ code: 'BG', name: 'Bulgaria', in_eu: true, has_states: false },
	{ code: 'RO', name: 'Romania', in_eu: true, has_states: false },
];

type Request = { path: string; method?: string; data?: unknown };

describe( 'PaymentsScreen', () => {
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'sets up a method without ever showing a saved secret', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/countries' ) {
				return Promise.resolve( COUNTRIES );
			}
			return request.method === undefined
				? Promise.resolve( [ cash, paypal ] )
				: Promise.resolve( {
						...paypal,
						...( request.data as object ),
					} );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <PaymentsScreen /> );

		// The list first; a method's form opens from it.
		await user.click(
			await screen.findByRole( 'button', { name: 'PayPal' } )
		);
		await screen.findByRole( 'heading', { name: 'PayPal' } );
		expect( screen.getByLabelText( 'Secret' ) ).toHaveValue( '' );
		expect(
			screen.getByText( 'Saved. Leave empty to keep it.' )
		).toBeVisible();
		expect(
			screen.getByText( paypal.notification_url, { selector: 'code' } )
		).toBeVisible();
		expect( screen.getAllByText( 'Webhook address:' ) ).toHaveLength( 1 );

		await user.click(
			screen.getByRole( 'button', { name: 'Cash on delivery' } )
		);
		await screen.findByRole( 'heading', { name: 'Cash on delivery' } );
		const countries = screen.getAllByLabelText( 'Billing countries' )[ 0 ];
		await user.type( countries as HTMLElement, 'bg,Romania,' );
		const fee = screen.getAllByLabelText( 'Fixed amount' )[ 0 ];
		await user.clear( fee as HTMLElement );
		await user.type( fee as HTMLElement, '2' );
		const cashOn = screen.getAllByLabelText( 'Active' )[ 0 ];
		await user.click( cashOn as HTMLElement );
		await user.click(
			screen.getByRole( 'button', { name: 'Save Cash on delivery' } )
		);

		expect(
			await screen.findByText( 'Cash on delivery saved.', NOTICE )
		).toBeVisible();
		expect( lastWrite( mockedFetch ) ).toMatchObject( {
			path: '/orillacart/v1/payment-methods/cash_on_delivery',
			method: 'PUT',
			data: {
				active: false,
				countries: [ 'BG', 'RO' ],
				fee: '2',
				fee_percent: '0',
			},
		} );
	} );

	it( 'turns a way to pay on in the list, and moves one up', async () => {
		let list = [ cash, paypal ];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/payment-method-order' ) {
				const { gateways } = request.data as { gateways: string[] };
				list = gateways.map( ( id ) =>
					list.find( ( one ) => one.gateway === id )!
				);
				return Promise.resolve( list );
			}
			return Promise.resolve(
				request.method === undefined
					? list
					: { ...cash, ...( request.data as object ) }
			);
		} );
		const user = userEvent.setup( { delay: null } );
		render( <PaymentsScreen /> );

		await user.click(
			await screen.findByRole( 'checkbox', { name: 'Cash on delivery' } )
		);
		expect( lastWrite( mockedFetch ) ).toMatchObject( {
			path: '/orillacart/v1/payment-methods/cash_on_delivery',
			data: { active: ! cash.active, name: 'Cash on delivery' },
		} );

		await user.click(
			screen.getByRole( 'button', { name: 'Move PayPal up' } )
		);
		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/payment-method-order',
			method: 'PUT',
			data: { gateways: [ 'paypal', 'cash_on_delivery' ] },
		} );
		expect(
			screen
				.getAllByRole( 'checkbox' )
				.map( ( one ) => one.getAttribute( 'aria-label' ) )
		).toEqual( [ 'PayPal', 'Cash on delivery' ] );
	} );

	it( 'compares the fees as numbers, so a saved fee is not a change', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			const data = request.data as { fee: string } | undefined;
			return request.method === undefined
				? Promise.resolve( [ cash ] )
				: Promise.resolve( {
						...cash,
						...( data as object ),
						// The shop keeps four places.
						fee: Number( data?.fee ).toFixed( 4 ),
						fee_percent: '0.0000',
					} );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <PaymentsScreen /> );

		await user.click(
			await screen.findByRole( 'button', { name: 'Cash on delivery' } )
		);
		const fee = await screen.findByLabelText( 'Fixed amount' );
		await user.clear( fee );
		await user.type( fee, '0.00' );
		expect( hasUnsavedChanges() ).toBe( false );

		await user.clear( fee );
		await user.type( fee, '2.5' );
		expect( hasUnsavedChanges() ).toBe( true );
		await user.click(
			screen.getByRole( 'button', { name: 'Save Cash on delivery' } )
		);

		expect(
			await screen.findByText( 'Cash on delivery saved.', NOTICE )
		).toBeVisible();
		expect( hasUnsavedChanges() ).toBe( false );
	} );
} );
