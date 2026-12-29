import type { MockedFunction } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { WebhooksCard } from '../WebhooksCard';
import type { Webhook } from '../api';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const webhook = ( changes: Partial< Webhook > = {} ): Webhook => ( {
	id: 3,
	name: 'ERP',
	url: 'https://erp.example.com/hook',
	topics: [ 'order.placed' ],
	active: true,
	secret: null,
	created_at: '2030-03-01T10:00:00+00:00',
	last_delivery: null,
	owner_id: 7,
	owner: 'Mara',
	failure_limit: 10,
	failed_in_a_row: 0,
	off_reason: null,
	off_at: null,
	...changes,
} );

describe( 'WebhooksCard', () => {
	beforeEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'shows who a webhook is saved by, and why the shop switched one off', async () => {
		mockedFetch.mockResolvedValue( {
			webhooks: [
				webhook(),
				webhook( {
					id: 4,
					name: 'Old CRM',
					active: false,
					owner: '',
					off_reason: 'owner_left',
				} ),
				webhook( {
					id: 5,
					name: 'Dead end',
					active: false,
					failed_in_a_row: 10,
					off_reason: 'failing',
				} ),
			],
			topics: { 'order.placed': 'Order placed' },
		} );
		const { container } = render( <WebhooksCard /> );
		await screen.findByText( 'User #7 (deleted)' );
		const table = container.querySelector( 'table' )?.textContent ?? '';

		expect( screen.getAllByText( 'Mara' ) ).toHaveLength( 2 );
		expect( table ).toContain(
			'the manager it was saved by no longer manages the shop'
		);
		expect( table ).toContain(
			'its address took none of the last 10 events'
		);
	} );

	it( 'lists the event of a plugin that is off, so it can be taken off the webhook', async () => {
		mockedFetch.mockResolvedValue( {
			webhooks: [
				webhook( {
					topics: [ 'order.placed', 'addon.bookings_made' ],
				} ),
			],
			topics: { 'order.placed': 'Order placed' },
		} );
		render( <WebhooksCard /> );
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Edit' } )
		);

		expect(
			screen.getByRole( 'checkbox', {
				name: 'Of a plugin that is off (addon.bookings_made)',
			} )
		).toBeChecked();
	} );

	it( 'saves how many failed events in a row switch a webhook off', async () => {
		mockedFetch.mockImplementation( ( options ) =>
			Promise.resolve(
				options.method === 'PUT'
					? webhook( { failure_limit: 3 } )
					: {
							webhooks: [ webhook() ],
							topics: { 'order.placed': 'Order placed' },
						}
			)
		);
		render( <WebhooksCard /> );
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Edit' } )
		);
		const limit = screen.getByLabelText(
			'Switch off after this many failed events in a row'
		);
		await userEvent.clear( limit );
		await userEvent.type( limit, '3' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save the webhook' } )
		);

		expect( mockedFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				method: 'PUT',
				data: expect.objectContaining( { failure_limit: 3 } ),
			} )
		);
	} );

	it( 'makes a webhook once however often Save is pressed, and asks before a half-made one is dropped', async () => {
		const writes: unknown[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			if ( options.method !== undefined && options.method !== 'GET' ) {
				writes.push( options );
				// Still on its way while Save is pressed again.
				return new Promise( () => undefined );
			}
			return Promise.resolve( {
				webhooks: [],
				topics: { 'order.placed': 'Order placed' },
			} );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <WebhooksCard /> );
		await user.click(
			await screen.findByRole( 'button', { name: 'Add a webhook' } )
		);
		await user.type( screen.getByLabelText( 'Name' ), 'ERP' );
		await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );
		expect(
			screen.getByText(
				'The changes you made are not saved. Leave them?'
			)
		).toBeVisible();
		await user.click( screen.getByRole( 'button', { name: 'Cancel' } ) );

		await user.dblClick(
			screen.getByRole( 'button', { name: 'Save the webhook' } )
		);
		expect( writes ).toHaveLength( 1 );
	} );
} );
