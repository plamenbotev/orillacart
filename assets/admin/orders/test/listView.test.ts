import type { Filter, View } from '@wordpress/dataviews';

import type { OrderPage, OrderSummary } from '../api';
import {
	cursorTo,
	ordersQuery,
	viewArgs,
	viewFromArgs,
	withCursor,
} from '../listView';

const DEFAULT: View = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	filters: [],
	fields: [],
};

describe( 'the orders list view', () => {
	beforeEach( () => {
		window.orillacartTimeZone = 'Europe/Sofia';
	} );

	it( 'asks the API for the shop’s days, the payment, the total and the sort', () => {
		const view: View = {
			...DEFAULT,
			search: 'ada',
			page: 2,
			sort: { field: 'total', direction: 'asc' },
			filters: [
				{
					field: 'placed_at',
					operator: 'between',
					value: [ '2026-03-01', '2026-03-31' ],
				},
				{ field: 'payment', operator: 'is', value: 'paypal' },
				{ field: 'total', operator: 'greaterThanOrEqual', value: 50 },
				{ field: 'placed_by', operator: 'is', value: 'guest' },
			],
		};

		expect( ordersQuery( view ) ).toEqual( {
			status: undefined,
			attention: undefined,
			payment: 'paypal',
			placed_by: 'guest',
			search: 'ada',
			page: 2,
			per_page: 20,
			placed_from: '2026-02-28T22:00:00+00:00',
			placed_before: '2026-03-31T21:00:00+00:00',
			min_total: '50',
			order_by: 'total',
			order: 'asc',
		} );
	} );

	it( 'asks for several statuses, what the order has and its delivery days', () => {
		const query = ( filters: Filter[] ) =>
			ordersQuery( { ...DEFAULT, filters } );

		expect(
			query( [
				{
					field: 'status',
					operator: 'isAny',
					value: [ 'processing', 'lost', 'shipped' ],
				},
				{
					field: 'has',
					operator: 'isAll',
					value: [ 'coupon', 'note' ],
				},
				{ field: 'shipped', operator: 'is', value: 'no' },
				{ field: 'paid', operator: 'is', value: 'nonsense' },
				{
					field: 'delivery',
					operator: 'between',
					value: [ '2026-11-01', '2026-11-07' ],
				},
			] )
		).toMatchObject( {
			status: 'processing,shipped',
			has: 'coupon,note',
			shipped: 'no',
			paid: undefined,
			delivery_from: '2026-11-01',
			delivery_until: '2026-11-07',
		} );
		expect(
			query( [
				{ field: 'delivery', operator: 'on', value: '2026-11-03' },
			] )
		).toMatchObject( {
			delivery_from: '2026-11-03',
			delivery_until: '2026-11-03',
		} );
		expect(
			query( [
				{ field: 'delivery', operator: 'before', value: '2026-03-01' },
			] ).delivery_until
		).toBe( '2026-02-28' );
		expect(
			query( [
				{ field: 'delivery', operator: 'after', value: '2026-12-31' },
			] ).delivery_from
		).toBe( '2027-01-01' );
	} );

	it( 'keeps the view in the address and reads it back', () => {
		const view: View = {
			...DEFAULT,
			search: 'ada',
			page: 3,
			sort: { field: 'number', direction: 'asc' },
			filters: [
				{
					field: 'status',
					operator: 'isAny',
					value: [ 'processing', 'on_hold' ],
				},
				{
					field: 'has',
					operator: 'isAll',
					value: [ 'coupon', 'note' ],
				},
				{ field: 'paid', operator: 'is', value: 'unpaid' },
				{ field: 'country', operator: 'is', value: 'BG' },
				{ field: 'source', operator: 'is', value: 'agent' },
				{
					field: 'placed_at',
					operator: 'between',
					value: [ '2026-03-01', '2026-03-31' ],
				},
				{ field: 'total', operator: 'lessThanOrEqual', value: 20 },
			],
		};
		const args = viewArgs( view );

		expect( args ).toEqual( {
			status: 'processing,on_hold',
			paid: 'unpaid',
			country: 'BG',
			source: 'agent',
			has: 'coupon,note',
			placed: 'between:2026-03-01..2026-03-31',
			total: 'lessThanOrEqual:20',
			s: 'ada',
			paged: '3',
			orderby: 'number',
			order: 'asc',
		} );
		expect(
			viewFromArgs( new URLSearchParams( args ).toString(), DEFAULT )
		).toEqual( view );
		expect( viewFromArgs( '?page=orillacart', DEFAULT ) ).toEqual(
			DEFAULT
		);
	} );
} );

describe( 'the orders list’s pages', () => {
	const shown = ( page: number, numbers: number[] ): OrderPage => ( {
		orders: numbers.map(
			( number ) => ( { number } ) as unknown as OrderSummary
		),
		total: 100,
		page,
		pages: 5,
	} );
	const view = ( page: number, search = '' ): View => ( {
		...DEFAULT,
		page,
		search,
	} );

	it( 'goes on from the order shown last to the next page, and from the first to the page before', () => {
		const next = cursorTo( view( 2 ), view( 3 ), shown( 2, [ 80, 79 ] ) );
		expect( withCursor( ordersQuery( view( 3 ) ), next ) ).toMatchObject( {
			page: 3,
			after: 79,
		} );
		const back = cursorTo( view( 3 ), view( 2 ), shown( 3, [ 60, 59 ] ) );
		expect( withCursor( ordersQuery( view( 2 ) ), back ) ).toMatchObject( {
			page: 2,
			before: 60,
		} );
	} );

	it( 'asks a page by its number when it is not the next or the one before, or the list changed', () => {
		expect(
			cursorTo( view( 2 ), view( 5 ), shown( 2, [ 80 ] ) )
		).toBeNull();
		expect(
			cursorTo( view( 2 ), view( 1 ), shown( 2, [ 80 ] ) )
		).toBeNull();
		expect(
			cursorTo( view( 2 ), view( 3, 'ada' ), shown( 2, [ 80 ] ) )
		).toBeNull();
		expect( cursorTo( view( 2 ), view( 3 ), null ) ).toBeNull();
		expect(
			cursorTo( view( 2 ), view( 3 ), shown( 1, [ 99 ] ) )
		).toBeNull();
		const next = cursorTo( view( 2 ), view( 3 ), shown( 2, [ 80, 79 ] ) );
		const query = withCursor( ordersQuery( view( 3, 'ada' ) ), next );
		expect( query.after ).toBeUndefined();
		expect( query.before ).toBeUndefined();
	} );
} );
