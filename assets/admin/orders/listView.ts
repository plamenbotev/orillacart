/**
 * The orders list's view (filters, search, sort and page) as the API asks for it, and as the screen's address
 * keeps it, so a reload, the back button or a shared link shows the same list.
 */
import type { Filter, View } from '@wordpress/dataviews';

import { fromLocal } from '../shared/dates';
import {
	type OrderPage,
	type OrderQuery,
	PAID,
	type Paid,
	STATUSES,
} from './api';

/** The address's query arguments the list keeps, by the filter or setting they hold. */
const ARGS = {
	status: 'status',
	attention: 'attention',
	payment: 'payment',
	placed_by: 'placed_by',
	placed_at: 'placed',
	total: 'total',
	paid: 'paid',
	shipped: 'shipped',
	shipping: 'shipping',
	country: 'country',
	delivery: 'delivery',
	has: 'has',
	currency: 'currency',
	source: 'source',
	search: 's',
	page: 'paged',
	sort: 'orderby',
	direction: 'order',
} as const;

const one = ( filter: Filter | undefined ): string | undefined =>
	typeof filter?.value === 'string' && filter.value !== ''
		? filter.value
		: undefined;

/** Filters that take one value of a list: "is". */
const SINGLE = [
	'attention',
	'payment',
	'placed_by',
	'paid',
	'shipped',
	'shipping',
	'country',
	'currency',
	'source',
] as const;
/** Filters that take several: the statuses it may be in, what it has. Read back in this order: MANY, SINGLE, COMPARED. */
const MANY = [ 'status', 'has' ] as const;
/** Filters by an operator and a value: days and amounts. */
const COMPARED = [ 'placed_at', 'total', 'delivery' ] as const;

const many = ( filter: Filter | undefined ): string[] =>
	Array.isArray( filter?.value )
		? filter.value.filter(
				( value ): value is string =>
					typeof value === 'string' && value !== ''
			)
		: [];

const pair = ( filter: Filter | undefined ): [ string, string ] | undefined =>
	Array.isArray( filter?.value ) &&
	typeof filter.value[ 0 ] === 'string' &&
	typeof filter.value[ 1 ] === 'string'
		? [ filter.value[ 0 ], filter.value[ 1 ] ]
		: undefined;

/**
 * The day after a Y-m-d day, for "placed before the next day".
 * @param day The day.
 */
const nextDay = ( day: string ): string => {
	const [ year, month, date ] = day.split( '-' ).map( Number );
	const next = new Date(
		Date.UTC( year ?? 1970, ( month ?? 1 ) - 1, date ?? 1 )
	);
	next.setUTCDate( next.getUTCDate() + 1 );
	return next.toISOString().slice( 0, 10 );
};

/**
 * The day before a Y-m-d day.
 * @param day The day.
 */
const dayBefore = ( day: string ): string => {
	const [ year, month, date ] = day.split( '-' ).map( Number );
	const before = new Date(
		Date.UTC( year ?? 1970, ( month ?? 1 ) - 1, date ?? 1 )
	);
	before.setUTCDate( before.getUTCDate() - 1 );
	return before.toISOString().slice( 0, 10 );
};

const startOf = ( day: string ): string | undefined =>
	fromLocal( `${ day }T00:00` ) ?? undefined;

/**
 * What the API is asked for the view.
 * @param view The list's view.
 */
export function ordersQuery( view: View ): OrderQuery {
	const filter = ( field: string ) =>
		view.filters?.find( ( item ) => item.field === field );
	const statuses = many( filter( 'status' ) ).filter( ( status ) =>
		( STATUSES as readonly string[] ).includes( status )
	);
	const has = many( filter( 'has' ) );
	const placedBy = one( filter( 'placed_by' ) );
	const paid = one( filter( 'paid' ) );
	const shipped = one( filter( 'shipped' ) );
	const placed = filter( 'placed_at' );
	const total = filter( 'total' );
	const delivery = filter( 'delivery' );
	const query: OrderQuery = {
		status: statuses.length > 0 ? statuses.join( ',' ) : undefined,
		attention: one( filter( 'attention' ) ) === 'yes' ? true : undefined,
		payment: one( filter( 'payment' ) ),
		placed_by:
			placedBy === 'account' || placedBy === 'guest'
				? placedBy
				: undefined,
		paid: PAID.includes( paid as Paid ) ? ( paid as Paid ) : undefined,
		shipped: shipped === 'yes' || shipped === 'no' ? shipped : undefined,
		shipping: one( filter( 'shipping' ) ),
		country: one( filter( 'country' ) ),
		has: has.length > 0 ? has.join( ',' ) : undefined,
		currency: one( filter( 'currency' ) ),
		source: one( filter( 'source' ) ),
		search: view.search === '' ? undefined : view.search,
		page: view.page ?? 1,
		per_page: view.perPage ?? 20,
	};
	const deliveryDays = pair( delivery );
	const deliveryDay = one( delivery );
	if ( delivery?.operator === 'between' && deliveryDays ) {
		query.delivery_from = deliveryDays[ 0 ];
		query.delivery_until = deliveryDays[ 1 ];
	} else if ( delivery?.operator === 'on' && deliveryDay ) {
		query.delivery_from = deliveryDay;
		query.delivery_until = deliveryDay;
	} else if ( delivery?.operator === 'after' && deliveryDay ) {
		query.delivery_from = nextDay( deliveryDay );
	} else if ( delivery?.operator === 'before' && deliveryDay ) {
		query.delivery_until = dayBefore( deliveryDay );
	}
	const days = pair( placed );
	if ( placed?.operator === 'between' && days ) {
		query.placed_from = startOf( days[ 0 ] );
		query.placed_before = startOf( nextDay( days[ 1 ] ) );
	} else if ( placed?.operator === 'on' && one( placed ) ) {
		query.placed_from = startOf( one( placed ) as string );
		query.placed_before = startOf( nextDay( one( placed ) as string ) );
	} else if ( placed?.operator === 'after' && one( placed ) ) {
		query.placed_from = startOf( nextDay( one( placed ) as string ) );
	} else if ( placed?.operator === 'before' && one( placed ) ) {
		query.placed_before = startOf( one( placed ) as string );
	}
	const amount =
		typeof total?.value === 'number' ? String( total.value ) : undefined;
	if ( total?.operator === 'greaterThanOrEqual' ) {
		query.min_total = amount;
	} else if ( total?.operator === 'lessThanOrEqual' ) {
		query.max_total = amount;
	}
	if ( view.sort?.field === 'total' || view.sort?.field === 'number' ) {
		query.order_by = view.sort.field;
		query.order = view.sort.direction;
	}
	return query;
}

/**
 * The view as the address keeps it: only what differs from the default list.
 * @param view The list's view.
 */
export function viewArgs( view: View ): Record< string, string > {
	const args: Record< string, string > = {};
	for ( const filter of view.filters ?? [] ) {
		const name = ARGS[ filter.field as keyof typeof ARGS ];
		if ( name === undefined || filter.value === undefined ) {
			continue;
		}
		const value = Array.isArray( filter.value )
			? filter.value.join( '..' )
			: String( filter.value );
		if ( ( MANY as readonly string[] ).includes( filter.field ) ) {
			const values = many( filter );
			if ( values.length > 0 ) {
				args[ name ] = values.join( ',' );
			}
			continue;
		}
		args[ name ] = ( COMPARED as readonly string[] ).includes(
			filter.field
		)
			? `${ filter.operator }:${ value }`
			: value;
	}
	if ( view.search ) {
		args[ ARGS.search ] = view.search;
	}
	if ( ( view.page ?? 1 ) > 1 ) {
		args[ ARGS.page ] = String( view.page );
	}
	if ( view.sort ) {
		args[ ARGS.sort ] = view.sort.field;
		args[ ARGS.direction ] = view.sort.direction;
	}
	return args;
}

/**
 * The view an address asks for, on top of the default one.
 * @param search   The address's query string.
 * @param defaults The list's default view.
 */
export function viewFromArgs( search: string, defaults: View ): View {
	const args = new URLSearchParams( search );
	const filters: Filter[] = [];
	for ( const field of [ ...MANY, ...SINGLE ] ) {
		const value = args.get( ARGS[ field ] );
		if ( ! value ) {
			continue;
		}
		if ( field === 'status' || field === 'has' ) {
			filters.push( {
				field,
				operator: field === 'has' ? 'isAll' : 'isAny',
				value: value.split( ',' ).filter( Boolean ),
			} );
		} else {
			filters.push( { field, operator: 'is', value } );
		}
	}
	for ( const field of COMPARED ) {
		const [ operator, value ] = ( args.get( ARGS[ field ] ) ?? '' ).split(
			':'
		);
		if ( ! operator || value === undefined || value === '' ) {
			continue;
		}
		if ( field === 'total' ) {
			filters.push( {
				field,
				operator,
				value: Number( value ),
			} as Filter );
		} else {
			filters.push( {
				field,
				operator,
				value: value.includes( '..' ) ? value.split( '..' ) : value,
			} as Filter );
		}
	}
	const sort = args.get( ARGS.sort );
	const direction = args.get( ARGS.direction );
	return {
		...defaults,
		filters,
		search: args.get( ARGS.search ) ?? '',
		page: Math.max( 1, Number( args.get( ARGS.page ) ?? '1' ) || 1 ),
		...( ( sort === 'number' || sort === 'total' ) &&
		( direction === 'asc' || direction === 'desc' )
			? { sort: { field: sort, direction } }
			: {} ),
	};
}

/**
 * Where the next or the previous page goes on from: the order the list showed last, or first. The server then reads
 * only that page, however deep in the list (PLAN 1179). A page picked by its number, or any other change of the
 * view, has none: the server counts it from the nearer end of the list.
 */
export interface PageCursor {
	/** The list the cursor belongs to: its query without the page. */
	list: string;
	page: number;
	after?: number;
	before?: number;
}

const listOf = ( query: OrderQuery ): string =>
	JSON.stringify( { ...query, page: 0 } );

/**
 * The cursor for moving from the view shown to the next one: only to the page just after or before the one shown,
 * with the same filters, search, sort and page size.
 *
 * @param shown The view shown.
 * @param next  The view asked for.
 * @param page  The page the server answered for the view shown; null while none has come.
 */
export function cursorTo(
	shown: View,
	next: View,
	page: OrderPage | null
): PageCursor | null {
	const from = ordersQuery( shown );
	const to = ordersQuery( next );
	const first = page?.orders[ 0 ];
	const last = page?.orders[ page.orders.length - 1 ];
	if (
		page?.page !== from.page ||
		first === undefined ||
		last === undefined ||
		listOf( from ) !== listOf( to )
	) {
		return null;
	}
	const list = listOf( to );
	if ( to.page === from.page + 1 ) {
		return { list, page: to.page, after: last.number };
	}
	if ( to.page === from.page - 1 && to.page > 1 ) {
		return { list, page: to.page, before: first.number };
	}
	return null;
}

/**
 * The query, going on from the cursor when it is the cursor's list and page.
 *
 * @param query  The view's query.
 * @param cursor The cursor kept from the last move.
 */
export function withCursor(
	query: OrderQuery,
	cursor: PageCursor | null
): OrderQuery {
	if (
		cursor === null ||
		cursor.page !== query.page ||
		cursor.list !== listOf( query )
	) {
		return query;
	}
	return cursor.after === undefined
		? { ...query, before: cursor.before }
		: { ...query, after: cursor.after };
}
