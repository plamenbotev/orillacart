import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import type { Order, OrderRefunds } from '../api';
import { RefundsCard, suggestedAmount, withCharges } from '../RefundsCard';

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

	it( 'suggests what the chosen items and shipping cost, tax included', () => {
		expect( suggestedAmount( order, { 0: 2 }, true ) ).toBe( 30 );
		expect( suggestedAmount( order, {}, false ) ).toBe( 0 );
	} );

	it( 'sends a deposit back with the bottles it is for', () => {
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

		expect( withCharges( bottles, { 0: 2 } ) ).toEqual( { 0: 2, 1: 2 } );
		expect( suggestedAmount( bottles, { 0: 2, 1: 2 }, false ) ).toBe( 6.5 );
		// With prices that include tax, it is in them already: two thirds of 30, and 5 of shipping.
		expect(
			suggestedAmount(
				{ ...order, prices_include_tax: true },
				{ 0: 2 },
				true
			)
		).toBe( 25 );
	} );

	it( 'lists the refunds and refunds two items through PayPal', async () => {
		const requests: Request[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			requests.push( request );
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
		const items = screen.getByLabelText( 'Lamp: items to refund (of 2)' );
		await user.clear( items );
		await user.type( items, '2' );
		expect( screen.getByLabelText( 'Amount to refund' ) ).toHaveValue(
			'24.00'
		);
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
