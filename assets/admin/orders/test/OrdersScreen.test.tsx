import type { MockedFunction } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { OrderDetail } from '../OrderDetail';
import { OrdersScreen } from '../OrdersScreen';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const NOTICE = { selector: '.components-notice__content' };

const address = {
	first_name: 'Ada',
	last_name: 'Lovelace',
	street: '1 Vitosha Blvd',
	city: 'Sofia',
	postcode: '1000',
	country: 'BG',
	phone: '+359 2 000 0000',
	state: null,
};

const order = {
	number: 7,
	key: 'a'.repeat( 32 ),
	status: 'on_hold',
	email: 'ada@example.com',
	billing: address,
	shipping_address: null,
	lines: [
		{
			product_id: 20,
			variation_id: null,
			name: 'Guide',
			sku: null,
			options: [],
			option_ids: [],
			quantity: 1,
			unit_price: '8',
			total: '8',
			tax: '0',
		},
	],
	shipping: null,
	shipping_total: '0',
	shipping_tax: '0',
	fees: [],
	fees_total: '0',
	delivery_date: null,
	delivery_slot: null,
	fees_tax: '0',
	taxes: [],
	subtotal: '8',
	items_tax: '0',
	total: '8',
	currency: 'EUR',
	payment_gateway: 'bank_transfer',
	payment_name: 'Bank transfer',
	payment_note: '',
	note: '',
	placed_at: '2026-10-17T12:00:00+00:00',
	paid_at: null,
	customer_id: null,
	transaction_id: null,
	notes: [
		{
			text: 'Order placed.',
			author: 'system',
			for_customer: false,
			created_at: '2026-10-17T12:00:00+00:00',
		},
	],
	next_statuses: [ 'processing', 'cancelled' ],
	unpaid: true,
	downloads: [],
	shipping_option: null,
	pickup_point_id: null,
	pickup_point: null,
	refunded_total: '0',
	shipping_refunded: false,
	discount_total: '0',
	discounts: [],
	fields: [ { id: 'vat_number', label: 'VAT number', answer: 'BG123' } ],
	anonymised: false,
};

type Request = { path: string; method?: string; data?: unknown };

const FACETS = {
	shipping: [],
	countries: [ 'BG' ],
	currencies: [ 'EUR' ],
	sources: [],
	has: [],
};

describe( 'OrdersScreen', () => {
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'says how many orders each quick view holds', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const { path } = options as Request;
			if ( path === '/orillacart/v1/orders/facets' ) {
				return Promise.resolve( FACETS );
			}
			if ( ! path.startsWith( '/orillacart/v1/orders?' ) ) {
				return Promise.resolve( [] );
			}
			return Promise.resolve( {
				orders: [],
				total: path.includes( 'on_hold' ) ? 18 : 0,
				page: 1,
				pages: 1,
			} );
		} );
		render( <OrdersScreen /> );

		expect(
			await screen.findByRole( 'button', { name: /On hold\s*18/ } )
		).toBeVisible();
		expect(
			screen.getByRole( 'button', { name: /To ship\s*0/ } )
		).toBeVisible();
	} );

	it( 'lists orders and moves one along', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/orders/facets' ) {
				return Promise.resolve( FACETS );
			}
			if ( request.path.includes( '/customers' ) ) {
				return Promise.resolve( { customers: [], total: 0 } );
			}
			if ( request.path.startsWith( '/orillacart/v1/customers' ) ) {
				return Promise.resolve( {
					customers: [],
					total: 0,
					page: 1,
					pages: 0,
				} );
			}
			if ( request.path.endsWith( '/actions' ) ) {
				return Promise.resolve( [ { id: 'export', label: 'Export' } ] );
			}
			if ( request.path.endsWith( '/actions/export' ) ) {
				return Promise.resolve( {
					message: 'Exported #7.',
					order,
				} );
			}
			if ( request.path.endsWith( '/returns' ) ) {
				return Promise.resolve( {
					accepting: false,
					until: null,
					returnable: [],
					returns: [],
				} );
			}
			if ( request.path.endsWith( '/refunds' ) ) {
				return Promise.resolve( {
					refundable: '0',
					currency: 'EUR',
					paid: false,
					provider: null,
					refunds: [],
				} );
			}
			if ( request.path === '/orillacart/v1/payment-methods' ) {
				return Promise.resolve( [] );
			}
			if ( request.method === undefined ) {
				return Promise.resolve(
					request.path.startsWith( '/orillacart/v1/orders?' )
						? {
								orders: [
									{
										number: 7,
										status: 'on_hold',
										customer: 'Ada Lovelace',
										email: 'ada@example.com',
										customer_id: null,
										items: 1,
										total: '8',
										currency: 'EUR',
										payment_name: 'Bank transfer',
										placed_at: '2026-10-17T12:00:00+00:00',
									},
								],
								total: 1,
								page: 1,
								pages: 1,
							}
						: order
				);
			}
			return Promise.resolve( {
				...order,
				status: 'processing',
				next_statuses: [ 'shipped', 'completed' ],
			} );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrdersScreen /> );

		await user.click(
			await screen.findByRole( 'button', { name: /Open/ } )
		);
		expect(
			mockedFetch.mock.calls.map( ( [ options ] ) => options?.path )
		).toContain( '/orillacart/v1/orders?page=1&per_page=20' );

		await screen.findByRole( 'heading', { name: 'Order #7 — On hold' } );
		expect( screen.getByText( 'Order placed.' ) ).toBeVisible();
		// The header's action opens the form; its button has the same name.
		await user.click(
			screen.getByRole( 'button', { name: 'Change status' } )
		);
		const dialog = screen.getByRole( 'dialog' );
		await user.type(
			within( dialog ).getByLabelText(
				'Note for the history (optional)'
			),
			'Paid at the bank.'
		);
		await user.click(
			within( dialog ).getByRole( 'button', { name: 'Change status' } )
		);

		expect(
			await screen.findByText( 'The status was changed.', NOTICE )
		).toBeVisible();
		// The add-ons' actions are asked again for the new status, after the change.
		expect(
			mockedFetch.mock.calls.map( ( call ) => call[ 0 ] )
		).toContainEqual( {
			path: '/orillacart/v1/orders/7/status',
			method: 'PUT',
			data: {
				status: 'processing',
				note: 'Paid at the bank.',
			},
		} );
		expect(
			screen.getByRole( 'heading', { name: 'Order #7 — Processing' } )
		).toBeVisible();
	} );

	it( 'reads before it edits: the customer as text, and a form only once asked for', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path.endsWith( '/actions' ) ) {
				return Promise.resolve( [] );
			}
			if ( request.path.endsWith( '/returns' ) ) {
				return Promise.resolve( {
					accepting: false,
					until: null,
					returnable: [],
					returns: [],
				} );
			}
			if ( request.path.endsWith( '/refunds' ) ) {
				return Promise.resolve( {
					refundable: '0',
					currency: 'EUR',
					paid: false,
					provider: null,
					refunds: [],
				} );
			}
			if ( request.path.includes( '/customers' ) ) {
				return Promise.resolve( { customers: [], total: 0 } );
			}
			return Promise.resolve( order );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		expect( await screen.findByText( '1 Vitosha Blvd' ) ).toBeVisible();
		expect( screen.getByText( '1000 Sofia' ) ).toBeVisible();
		expect( screen.getByText( 'Bulgaria' ) ).toBeVisible();
		expect( screen.queryByLabelText( 'Street' ) ).not.toBeInTheDocument();
		expect( screen.queryByLabelText( 'Quantity' ) ).not.toBeInTheDocument();

		await user.click( screen.getByRole( 'button', { name: 'Edit' } ) );
		await user.type( screen.getByLabelText( 'Street' ), ' 2' );
		// Closing it asks: what was typed is not saved.
		await user.click( screen.getByRole( 'button', { name: 'Close' } ) );
		await user.click(
			await screen.findByRole( 'button', {
				name: 'Leave without saving',
			} )
		);
		expect( await screen.findByText( '1 Vitosha Blvd' ) ).toBeVisible();

		await user.click(
			screen.getByRole( 'button', { name: 'Change the items' } )
		);
		expect( screen.getByLabelText( 'Quantity' ) ).toHaveValue( 1 );
	} );

	it( "shows the answers to add-ons' questions and runs their actions", async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/orders/facets' ) {
				return Promise.resolve( FACETS );
			}
			if ( request.path.includes( '/customers' ) ) {
				return Promise.resolve( { customers: [], total: 0 } );
			}
			if ( request.path.endsWith( '/actions' ) ) {
				return Promise.resolve( [ { id: 'export', label: 'Export' } ] );
			}
			if ( request.path.endsWith( '/actions/export' ) ) {
				return Promise.resolve( { message: 'Exported #7.', order } );
			}
			if ( request.path.endsWith( '/returns' ) ) {
				return Promise.resolve( {
					accepting: false,
					until: null,
					returnable: [],
					returns: [],
				} );
			}
			if ( request.path.endsWith( '/refunds' ) ) {
				return Promise.resolve( {
					refundable: '0',
					currency: 'EUR',
					paid: false,
					provider: null,
					refunds: [],
				} );
			}
			return Promise.resolve( order );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		expect( await screen.findByText( 'BG123' ) ).toBeVisible();
		await user.click(
			await screen.findByRole( 'button', { name: 'Export' } )
		);
		expect(
			await screen.findByText( 'Exported #7.', NOTICE )
		).toBeVisible();
		// The customer picker may look customers up after the click: the action is among the calls, not last.
		expect(
			mockedFetch.mock.calls.map( ( [ call ] ) => call )
		).toContainEqual( {
			path: '/orillacart/v1/orders/7/actions/export',
			method: 'POST',
		} );
	} );

	it( 'erases the customer’s details once the shop agrees', async () => {
		const erased = {
			...order,
			email: 'anonymised@invalid',
			billing: { ...address, first_name: 'Anonymised', last_name: '' },
			anonymised: true,
		};
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/orders/facets' ) {
				return Promise.resolve( FACETS );
			}
			if ( request.path.includes( '/customers' ) ) {
				return Promise.resolve( { customers: [], total: 0 } );
			}
			if ( request.path.endsWith( '/anonymise' ) ) {
				return Promise.resolve( erased );
			}
			if ( request.path.endsWith( '/actions' ) ) {
				return Promise.resolve( [] );
			}
			if ( request.path.endsWith( '/returns' ) ) {
				return Promise.resolve( {
					accepting: false,
					until: null,
					returnable: [],
					returns: [],
				} );
			}
			if ( request.path.endsWith( '/refunds' ) ) {
				return Promise.resolve( {
					refundable: '0',
					currency: 'EUR',
					paid: false,
					provider: null,
					refunds: [],
				} );
			}
			return Promise.resolve( order );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		// Under "More" in the header.
		await user.click(
			await screen.findByRole( 'button', { name: 'More' } )
		);
		await user.click(
			await screen.findByRole( 'menuitem', {
				name: 'Erase the customer’s details',
			} )
		);
		await user.click( screen.getByRole( 'button', { name: 'Erase' } ) );

		expect(
			await screen.findByText(
				'The customer’s details were erased from the order.',
				NOTICE
			)
		).toBeVisible();
		expect(
			mockedFetch.mock.calls.some(
				( [ request ] ) =>
					( request as Request ).path ===
						'/orillacart/v1/orders/7/anonymise' &&
					( request as Request ).method === 'POST'
			)
		).toBe( true );
		expect(
			screen.queryByRole( 'button', {
				name: 'Erase the customer’s details',
			} )
		).not.toBeInTheDocument();
	} );

	it( 'says the details were erased when the answer has no order (the caller may not look at orders)', async () => {
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/orders/facets' ) {
				return Promise.resolve( FACETS );
			}
			if ( request.path.includes( '/customers' ) ) {
				return Promise.resolve( { customers: [], total: 0 } );
			}
			if ( request.path.endsWith( '/anonymise' ) ) {
				return Promise.resolve( null );
			}
			if ( request.path.endsWith( '/actions' ) ) {
				return Promise.resolve( [] );
			}
			if ( request.path.endsWith( '/returns' ) ) {
				return Promise.resolve( {
					accepting: false,
					until: null,
					returnable: [],
					returns: [],
				} );
			}
			if ( request.path.endsWith( '/refunds' ) ) {
				return Promise.resolve( {
					refundable: '0',
					currency: 'EUR',
					paid: false,
					provider: null,
					refunds: [],
				} );
			}
			return Promise.resolve( order );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		// Under "More" in the header.
		await user.click(
			await screen.findByRole( 'button', { name: 'More' } )
		);
		await user.click(
			await screen.findByRole( 'menuitem', {
				name: 'Erase the customer’s details',
			} )
		);
		await user.click( screen.getByRole( 'button', { name: 'Erase' } ) );

		expect(
			await screen.findByText(
				'The customer’s details were erased from the order.',
				NOTICE
			)
		).toBeVisible();
	} );

	it( 'puts the items of an order refunded by amount back in stock', async () => {
		const refunded = {
			...order,
			status: 'refunded',
			paid_at: '2026-10-17T12:00:00+00:00',
			next_statuses: [],
			unpaid: false,
			lines: [ { ...order.lines[ 0 ], quantity: 2, restockable: 2 } ],
		};
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path === '/orillacart/v1/orders/facets' ) {
				return Promise.resolve( FACETS );
			}
			if ( request.path.includes( '/customers' ) ) {
				return Promise.resolve( { customers: [], total: 0 } );
			}
			if ( request.path.endsWith( '/restock' ) ) {
				return Promise.resolve( {
					...refunded,
					lines: [ { ...refunded.lines[ 0 ], restockable: 1 } ],
				} );
			}
			if ( request.path.endsWith( '/actions' ) ) {
				return Promise.resolve( [] );
			}
			if ( request.path.endsWith( '/returns' ) ) {
				return Promise.resolve( {
					accepting: false,
					until: null,
					returnable: [],
					returns: [],
				} );
			}
			if ( request.path.endsWith( '/refunds' ) ) {
				return Promise.resolve( {
					refundable: '0',
					currency: 'EUR',
					paid: false,
					provider: null,
					refunds: [],
				} );
			}
			if ( request.path.endsWith( '/invoices' ) ) {
				return Promise.resolve( [] );
			}
			return Promise.resolve( refunded );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		await user.type(
			await screen.findByLabelText( 'Guide (up to 2)' ),
			'1'
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Put back in stock' } )
		);

		expect(
			await screen.findByText( 'The items went back in stock.', NOTICE )
		).toBeVisible();
		expect(
			mockedFetch.mock.calls.find(
				( [ request ] ) =>
					( request as Request ).path ===
					'/orillacart/v1/orders/7/restock'
			)?.[ 0 ]
		).toEqual( {
			path: '/orillacart/v1/orders/7/restock',
			method: 'POST',
			data: { lines: [ { line: 0, quantity: 1 } ] },
		} );
	} );

	it( 'takes a charge typed with a decimal comma', async () => {
		answerDetail( () => undefined );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );
		await user.click(
			await screen.findByRole( 'button', { name: 'Charges' } )
		);

		const card = within(
			(
				await screen.findByRole( 'heading', { name: 'Charges' } )
			).closest( '.orillacart-card' ) as HTMLElement
		);
		await user.type(
			card.getByLabelText( 'What the customer sees' ),
			'Gift wrap'
		);
		await user.type( card.getByLabelText( 'Each' ), '2,50' );
		await user.click(
			card.getByRole( 'button', { name: 'Add the charge' } )
		);

		expect(
			mockedFetch.mock.calls.map( ( [ call ] ) => call )
		).toContainEqual(
			expect.objectContaining( {
				path: '/orillacart/v1/orders/7/charges',
				method: 'POST',
				data: expect.objectContaining( { amount: '2.50' } ),
			} )
		);
	} );

	it( 'says why the shop did not send an email again', async () => {
		answerDetail( ( request ) =>
			request.path === '/orillacart/v1/orders/7/emails'
				? {
						sent: false,
						reason: 'The order is paid: no reminder of payment goes.',
					}
				: undefined
		);
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		await user.click(
			await screen.findByRole( 'button', { name: 'Send' } )
		);

		expect(
			await screen.findByText(
				'The order is paid: no reminder of payment goes.',
				NOTICE
			)
		).toBeVisible();
	} );

	it( 'asks before leaving the order with a price change half typed', async () => {
		answerDetail( () => undefined );
		const onBack = vi.fn();
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ onBack } /> );
		await user.click(
			await screen.findByRole( 'button', { name: 'Price changes' } )
		);

		const changes = within(
			(
				await screen.findByRole( 'heading', { name: 'Price changes' } )
			).closest( '.orillacart-card' ) as HTMLElement
		);
		await user.type( changes.getByLabelText( 'Amount' ), '-5' );
		await user.click(
			screen.getByRole( 'button', { name: /All orders/ } )
		);

		expect( onBack ).not.toHaveBeenCalled();
		expect(
			screen.getByText(
				'The changes you made are not saved. Leave them?'
			)
		).toBeVisible();
	} );

	it( "keeps an extension's field typed while another card saves the order", async () => {
		const withFields = {
			...order,
			extensions: { gifts: { gift_note: 'Wrap it' } },
		};
		answerDetail( ( request ) => {
			if ( request.path === '/orillacart/v1/record-fields/orders' ) {
				return {
					sections: [
						{
							extension: 'gifts',
							name: 'Gifts',
							fields: [
								{
									name: 'gift_note',
									kind: 'text',
									label: 'Gift note',
									help: null,
									default: null,
									of: [],
									readonly: false,
									filter: false,
									column: false,
								},
							],
						},
					],
				};
			}
			if ( request.path === '/orillacart/v1/orders/7/notes' ) {
				// The saved order, a new object holding the same extension values.
				return {
					...withFields,
					extensions: { gifts: { gift_note: 'Wrap it' } },
				};
			}
			return request.path === '/orillacart/v1/orders/7'
				? withFields
				: undefined;
		} );
		const user = userEvent.setup( { delay: null } );
		render( <OrderDetail id={ 7 } onBack={ () => {} } /> );

		const note = await screen.findByLabelText( 'Gift note' );
		await user.type( note, ', please' );
		await user.type(
			screen.getByLabelText( 'Add a note' ),
			'Called the customer.'
		);
		await user.click( screen.getByRole( 'button', { name: 'Add note' } ) );

		expect(
			await screen.findByText( 'The note was added.', NOTICE )
		).toBeVisible();
		expect( screen.getByLabelText( 'Gift note' ) ).toHaveValue(
			'Wrap it, please'
		);
	} );
} );

/**
 * Answers one order's screen: the order, and nothing in its other cards, unless the test answers first.
 *
 * @param first The test's own answer to a request; undefined to leave it to the rest.
 */
function answerDetail( first: ( request: Request ) => unknown ) {
	mockedFetch.mockImplementation( ( options ) => {
		const request = options as Request;
		const own = first( request );
		if ( own !== undefined ) {
			return Promise.resolve( own );
		}
		if ( request.path.endsWith( '/returns' ) ) {
			return Promise.resolve( {
				accepting: false,
				until: null,
				returnable: [],
				returns: [],
			} );
		}
		if ( request.path.endsWith( '/refunds' ) ) {
			return Promise.resolve( {
				refundable: '0',
				currency: 'EUR',
				paid: false,
				provider: null,
				refunds: [],
			} );
		}
		if ( request.path.startsWith( '/orillacart/v1/customers' ) ) {
			return Promise.resolve( { customers: [], total: 0 } );
		}
		if (
			request.path.endsWith( '/actions' ) ||
			request.path.endsWith( '/groups' ) ||
			request.path.startsWith( '/orillacart/v1/record-fields' )
		) {
			return Promise.resolve( [] );
		}
		return Promise.resolve( order );
	} );
}
