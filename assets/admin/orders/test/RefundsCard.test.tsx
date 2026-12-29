import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import type { Order, OrderRefunds } from '../api';
import { RefundsCard } from '../RefundsCard';

jest.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const order = {
	number: 7,
	status: 'processing',
	lines: [
		{
			name: 'Lamp',
			quantity: 3,
			total: '30',
			tax: '6',
			refunded_quantity: 1,
		},
	],
	shipping: 'Post – Standard',
	shipping_total: '5',
	shipping_tax: '1',
	fees: [],
	fees_total: '0',
	delivery_date: null,
	delivery_slot: null,
	fees_tax: '0',
	shipping_refunded: false,
	refunded_total: '12',
	currency: 'EUR',
	payment_name: 'PayPal',
} as unknown as Order;

const refunds: OrderRefunds = {
	refundable: '30',
	currency: 'EUR',
	paid: true,
	provider: 'PayPal',
	refunds: [
		{
			id: 4,
			method: 'provider',
			status: 'done',
			amount: '12',
			currency: 'EUR',
			lines: [ { line: 0, quantity: 1 } ],
			shipping: false,
			restock: true,
			reason: 'Arrived broken.',
			provider_reference: 'REFUND-1',
			error: null,
			created_at: '2026-10-17T12:00:00+00:00',
			settled_at: '2026-10-17T12:00:00+00:00',
		},
	],
};

type Request = { path: string; method?: string; data?: unknown };

describe( 'RefundsCard', () => {
	afterEach( () => mockedFetch.mockReset() );

	it( 'asks the server what the chosen bottles are worth, and shows their deposits going with them', async () => {
		const bottles = {
			...order,
			lines: [
				{
					product_id: 10,
					name: 'Bottle',
					quantity: 6,
					total: '18',
					tax: '0',
					refunded_quantity: 0,
				},
			],
			charges: [
				{
					type: 'charge',
					position: 1,
					name: 'Bottle deposit',
					quantity: 6,
					total: '1.5',
					tax: '0',
					refunded_quantity: 0,
					charge: {
						source: 'add_on:deposit',
						taxable: false,
						tax_group_id: null,
						for_product_ids: [ 10 ],
					},
				},
			],
		} as unknown as Order;
		const requests: Request[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			requests.push( request );
			return Promise.resolve(
				request.path.endsWith( '/refunds/worth' )
					? {
							amount: '6.5',
							lines: [
								{ line: 0, quantity: 2 },
								{ line: 1, quantity: 2 },
							],
							shipping: false,
						}
					: { ...refunds, refunds: [] }
			);
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<RefundsCard
				order={ bottles }
				onRefunded={ jest.fn() }
				onError={ jest.fn() }
			/>
		);

		await user.click(
			await screen.findByRole( 'button', { name: 'Refund…' } )
		);
		const items = await screen.findByLabelText(
			'Bottle: items to refund (of 6)'
		);
		await user.clear( items );
		await user.type( items, '2' );

		expect(
			await screen.findByDisplayValue( '6.50' )
		).toHaveAccessibleName( 'Amount to refund' );
		expect(
			screen.getByLabelText( 'Bottle deposit: items to refund (of 6)' )
		).toHaveValue( 2 );
		expect( requests ).toContainEqual( {
			path: '/orillacart/v1/orders/7/refunds/worth',
			method: 'POST',
			data: { lines: [ { line: 0, quantity: 2 } ], shipping: false },
		} );
	} );

	it( 'sends a deposit set to 0 as 0, so the server keeps it back rather than adding it again', async () => {
		const bottles = {
			...order,
			lines: [
				{
					product_id: 10,
					name: 'Bottle',
					quantity: 6,
					total: '18',
					tax: '0',
					refunded_quantity: 0,
				},
			],
			charges: [
				{
					type: 'charge',
					position: 1,
					name: 'Bottle deposit',
					quantity: 6,
					total: '1.5',
					tax: '0',
					refunded_quantity: 0,
					charge: {
						source: 'add_on:deposit',
						taxable: false,
						tax_group_id: null,
						for_product_ids: [ 10 ],
					},
				},
			],
		} as unknown as Order;
		const requests: Request[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			requests.push( request );
			if ( request.path.endsWith( '/refunds/worth' ) ) {
				const kept = JSON.stringify( request.data ).includes(
					'{"line":1,"quantity":0}'
				);
				return Promise.resolve( {
					amount: kept ? '6' : '6.5',
					lines: kept
						? [ { line: 0, quantity: 2 } ]
						: [
								{ line: 0, quantity: 2 },
								{ line: 1, quantity: 2 },
							],
					shipping: false,
				} );
			}
			return Promise.resolve( { ...refunds, refunds: [] } );
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<RefundsCard
				order={ bottles }
				onRefunded={ jest.fn() }
				onError={ jest.fn() }
			/>
		);

		await user.click(
			await screen.findByRole( 'button', { name: 'Refund…' } )
		);
		const items = await screen.findByLabelText(
			'Bottle: items to refund (of 6)'
		);
		await user.clear( items );
		await user.type( items, '2' );
		await screen.findByDisplayValue( '6.50' );
		const deposit = screen.getByLabelText(
			'Bottle deposit: items to refund (of 6)'
		);
		await user.clear( deposit );
		await user.type( deposit, '0' );

		expect(
			await screen.findByDisplayValue( '6.00' )
		).toHaveAccessibleName( 'Amount to refund' );
		expect( deposit ).toHaveValue( 0 );
		expect( requests ).toContainEqual( {
			path: '/orillacart/v1/orders/7/refunds/worth',
			method: 'POST',
			data: {
				lines: [
					{ line: 0, quantity: 2 },
					{ line: 1, quantity: 0 },
				],
				shipping: false,
			},
		} );
	} );

	it( 'gives a second payment the order did not need back, and labels its refund', async () => {
		const requests: Request[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			requests.push( request );
			return Promise.resolve( {
				...refunds,
				refunds: [
					{ ...refunds.refunds[ 0 ], lines: [], surplus: true },
				],
				surplus: [
					{
						id: 9,
						method: 'Card',
						amount: '36',
						left: '36',
						currency: 'EUR',
						reference: 'pi_9',
						given_back_here: true,
					},
				],
			} );
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<RefundsCard
				order={ order }
				onRefunded={ jest.fn() }
				onError={ jest.fn() }
			/>
		);

		expect(
			await screen.findByText( /a second payment given back/ )
		).toBeVisible();
		await user.click(
			screen.getByRole( 'button', { name: 'Give this payment back' } )
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Give it back' } )
		);

		expect( requests ).toContainEqual( {
			path: '/orillacart/v1/payments/9/give-back',
			method: 'POST',
		} );
	} );

	it( 'names a refunded deposit in the list of refunds', async () => {
		mockedFetch.mockResolvedValue( {
			...refunds,
			refunds: [
				{
					...refunds.refunds[ 0 ],
					lines: [
						{ line: 0, quantity: 1 },
						{ line: 1, quantity: 1 },
					],
				},
			],
		} );
		render(
			<RefundsCard
				order={
					{
						...order,
						charges: [
							{
								type: 'charge',
								position: 1,
								name: 'Lamp deposit',
								quantity: 3,
								total: '3',
								tax: '0',
								refunded_quantity: 1,
							},
						],
					} as unknown as Order
				}
				onRefunded={ jest.fn() }
				onError={ jest.fn() }
			/>
		);

		expect(
			await screen.findByText( /Lamp × 1.*Lamp deposit × 1/ )
		).toBeVisible();
	} );

	it( 'lists the refunds and refunds two items through PayPal', async () => {
		const requests: Request[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			requests.push( request );
			if ( request.path.endsWith( '/refunds/worth' ) ) {
				// The server's answer: two of the three lamps' 36, as a return of them would give back.
				return Promise.resolve( {
					amount: '24',
					lines: [ { line: 0, quantity: 2 } ],
					shipping: false,
				} );
			}
			return Promise.resolve(
				request.method === 'POST'
					? { ...refunds, refundable: '6' }
					: refunds
			);
		} );
		const refunded = jest.fn();
		const user = userEvent.setup( { delay: null } );
		render(
			<RefundsCard
				order={ order }
				onRefunded={ refunded }
				onError={ jest.fn() }
			/>
		);

		expect( await screen.findByText( 'Arrived broken.' ) ).toBeVisible();
		await user.click(
			await screen.findByRole( 'button', { name: 'Refund…' } )
		);
		const items = screen.getByLabelText( 'Lamp: items to refund (of 2)' );
		await user.clear( items );
		await user.type( items, '2' );
		expect(
			await screen.findByDisplayValue( '24.00' )
		).toHaveAccessibleName( 'Amount to refund' );
		await user.type(
			screen.getByLabelText( 'Reason (for the history)' ),
			'Returned.'
		);
		await user.click(
			screen.getByRole( 'button', { name: /Refund .* through PayPal/ } )
		);
		// The money leaves at once: the shop is asked first.
		expect(
			screen.getByText(
				/Give 24\.00 EUR back to the customer through PayPal/
			)
		).toBeVisible();
		await user.click( screen.getByRole( 'button', { name: 'Refund' } ) );

		expect( requests ).toContainEqual( {
			path: '/orillacart/v1/orders/7/refunds',
			method: 'POST',
			data: {
				amount: '24.00',
				lines: [ { line: 0, quantity: 2 } ],
				shipping: false,
				restock: true,
				reason: 'Returned.',
				outside: false,
				store_credit: false,
			},
		} );
		expect( refunded ).toHaveBeenCalled();
	} );

	it( 'offers to try a refund the provider did not answer again', async () => {
		mockedFetch.mockResolvedValue( {
			...refunds,
			refunds: [
				{
					...refunds.refunds[ 0 ],
					status: 'pending',
					error: 'PayPal: timed out',
				},
			],
		} );
		const user = userEvent.setup( { delay: null } );
		render(
			<RefundsCard
				order={ order }
				onRefunded={ jest.fn() }
				onError={ jest.fn() }
			/>
		);

		expect( await screen.findByText( 'PayPal: timed out' ) ).toBeVisible();
		await user.click( screen.getByRole( 'button', { name: 'Try again' } ) );
		expect( mockedFetch.mock.calls[ 1 ]?.[ 0 ] ).toEqual( {
			path: '/orillacart/v1/refunds/4/retry',
			method: 'POST',
		} );
	} );
} );
