import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import {
	type Action,
	DataViews,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { addQueryArgs } from '@wordpress/url';

import { fetchPaymentMethods } from '../payments/api';
import { errorMessage } from '../shared/api';
import {
	changeStatus,
	deleteOrder,
	fetchOrderFacets,
	fetchOrders,
	orderKeys,
	type OrderFacets,
	type OrderSummary,
	PAID,
	type Paid,
	type Status,
	STATUSES,
} from './api';
import {
	cursorTo,
	ordersQuery,
	type PageCursor,
	viewArgs,
	viewFromArgs,
	withCursor,
} from './listView';
import { AGENT, sourceLabel } from './source';
import { STATUS_LABELS } from './labels';
import { countryName } from '../shared/countryName';
import { money } from '../shared/money';
import { NewOrder } from './NewOrder';
import { OrderDetail } from './OrderDetail';
import { reload, useServer } from '../shared/query';
import { ExportDialog } from '../shared/ExportDialog';
import {
	Badge,
	Chips,
	EmptyState,
	Page,
	StatusBadge,
	notify,
} from '../shared/ui';
import { shopDay, when } from '../shared/dates';
import { may } from '../shared/rights';

type Payments = { value: string; label: string }[];

const NO_FACETS: OrderFacets = {
	shipping: [],
	countries: [],
	currencies: [],
	sources: [],
	has: [],
};

const PAID_LABELS: Record< Paid, string > = {
	unpaid: __( 'Not paid', 'orillacart' ),
	paid: __( 'Paid', 'orillacart' ),
	partly_refunded: __( 'Partly refunded', 'orillacart' ),
	refunded: __( 'Refunded', 'orillacart' ),
};

/** What an order may have, as the shop reads it; an add-on's own marks keep the label it gives. */
const HAS_LABELS: Record< string, string > = {
	gift_card: __( 'Paid with a gift card', 'orillacart' ),
	backorder: __( 'Backordered items', 'orillacart' ),
	personalised: __( 'Personalised items', 'orillacart' ),
	note: __( 'A note from the customer', 'orillacart' ),
	downloads: __( 'Downloads', 'orillacart' ),
	coupon: __( 'Used a coupon', 'orillacart' ),
	return: __( 'An open return', 'orillacart' ),
};

/** Fields the list filters by but does not show as columns. */
const filterOnly = {
	enableHiding: false,
	enableSorting: false,
	render: () => null,
} as const;

const fields = (
	payments: Payments,
	facets: OrderFacets
): Field< OrderSummary >[] => [
	{
		id: 'number',
		label: __( 'Order', 'orillacart' ),
		enableHiding: false,
		render: ( { item } ) => <strong>#{ item.number }</strong>,
	},
	{
		id: 'placed_at',
		label: __( 'Placed', 'orillacart' ),
		type: 'date',
		enableSorting: false,
		filterBy: { operators: [ 'on', 'before', 'after', 'between' ] },
		render: ( { item } ) => when( item.placed_at ),
	},
	{
		id: 'customer',
		label: __( 'Customer', 'orillacart' ),
		enableSorting: false,
		render: ( { item } ) => (
			<div className="oc-two-lines">
				<span>{ item.customer }</span>
				<small>{ item.email }</small>
			</div>
		),
	},
	{
		id: 'status',
		label: __( 'Status', 'orillacart' ),
		enableSorting: false,
		elements: STATUSES.map( ( status ) => ( {
			value: status,
			label: STATUS_LABELS[ status ],
		} ) ),
		filterBy: { operators: [ 'isAny' ] },
		render: ( { item } ) => (
			<div className="oc-badges">
				<StatusBadge
					status={ item.status }
					label={ STATUS_LABELS[ item.status ] }
				/>
				{ item.needs_attention && (
					<Badge tone="danger">
						{ __( 'Needs attention', 'orillacart' ) }
					</Badge>
				) }
				{ item.test && (
					<Badge tone="neutral">{ __( 'Test', 'orillacart' ) }</Badge>
				) }
			</div>
		),
	},
	{
		...filterOnly,
		id: 'attention',
		label: __( 'Attention', 'orillacart' ),
		elements: [
			{ value: 'yes', label: __( 'Needs attention', 'orillacart' ) },
		],
		filterBy: { operators: [ 'is' ] },
	},
	{
		id: 'total',
		label: __( 'Total', 'orillacart' ),
		type: 'number',
		getValue: ( { item } ) => Number( item.total ),
		filterBy: { operators: [ 'greaterThanOrEqual', 'lessThanOrEqual' ] },
		render: ( { item } ) => (
			<span className="oc-num">
				{ money( item.total, item.currency ) }
			</span>
		),
	},
	{
		id: 'payment',
		label: __( 'Payment', 'orillacart' ),
		enableSorting: false,
		elements: payments,
		filterBy: { operators: [ 'is' ] },
		getValue: ( { item } ) => item.payment_name,
		render: ( { item } ) => item.payment_name,
	},
	{
		id: 'placed_by',
		label: __( 'Placed by', 'orillacart' ),
		enableSorting: false,
		elements: [
			{ value: 'account', label: __( 'A customer', 'orillacart' ) },
			{ value: 'guest', label: __( 'A guest', 'orillacart' ) },
		],
		filterBy: { operators: [ 'is' ] },
		render: ( { item } ) =>
			item.customer_id === null
				? __( 'A guest', 'orillacart' )
				: __( 'A customer', 'orillacart' ),
	},
	{
		...filterOnly,
		id: 'paid',
		label: __( 'Paid', 'orillacart' ),
		elements: PAID.map( ( value ) => ( {
			value,
			label: PAID_LABELS[ value ],
		} ) ),
		filterBy: { operators: [ 'is' ] },
	},
	{
		...filterOnly,
		id: 'shipped',
		label: __( 'Shipped', 'orillacart' ),
		elements: [
			{ value: 'yes', label: __( 'Shipped', 'orillacart' ) },
			{ value: 'no', label: __( 'Not shipped yet', 'orillacart' ) },
		],
		filterBy: { operators: [ 'is' ] },
	},
	{
		...filterOnly,
		id: 'shipping',
		label: __( 'Shipping', 'orillacart' ),
		elements: facets.shipping.map( ( name ) => ( {
			value: name,
			label: name,
		} ) ),
		filterBy: { operators: [ 'is' ] },
	},
	{
		...filterOnly,
		id: 'country',
		label: __( 'Country', 'orillacart' ),
		elements: facets.countries.map( ( code ) => ( {
			value: code,
			label: countryName( code ),
		} ) ),
		filterBy: { operators: [ 'is' ] },
	},
	{
		...filterOnly,
		id: 'delivery',
		label: __( 'Delivery day', 'orillacart' ),
		type: 'date',
		filterBy: { operators: [ 'on', 'before', 'after', 'between' ] },
	},
	{
		...filterOnly,
		id: 'has',
		label: __( 'Details', 'orillacart' ),
		elements: facets.has.map( ( { value, label } ) => ( {
			value,
			label: HAS_LABELS[ value ] ?? label,
		} ) ),
		filterBy: { operators: [ 'isAll' ] },
	},
	// A column and a filter once an order came from somewhere else than the shop's own pages.
	...( facets.sources.length > 0
		? [
				{
					id: 'source',
					label: __( 'Source', 'orillacart' ),
					enableSorting: false,
					elements: [ AGENT, ...facets.sources ].map(
						( source ) => ( {
							value: source,
							label: sourceLabel( source ),
						} )
					),
					filterBy: { operators: [ 'is' as const ] },
					getValue: ( { item }: { item: OrderSummary } ) =>
						item.source ?? '',
					render: ( { item }: { item: OrderSummary } ) =>
						typeof item.source === 'string'
							? sourceLabel( item.source )
							: null,
				},
			]
		: [] ),
	...( facets.currencies.length > 1
		? [
				{
					...filterOnly,
					id: 'currency',
					label: __( 'Currency', 'orillacart' ),
					elements: facets.currencies.map( ( code ) => ( {
						value: code,
						label: code,
					} ) ),
					filterBy: { operators: [ 'is' as const ] },
				},
			]
		: [] ),
];

const DEFAULT_VIEW: View = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	filters: [],
	fields: [ 'placed_at', 'customer', 'status', 'total', 'payment' ],
	titleField: 'number',
	layout: { styles: { customer: { width: '35%' } } },
};

type Filters = NonNullable< View[ 'filters' ] >;

/** The quick views above the list: each a set of filters. */
const QUICK_VIEWS: { id: string; label: string; filters: () => Filters }[] = [
	{ id: 'all', label: __( 'All', 'orillacart' ), filters: () => [] },
	{
		id: 'attention',
		label: __( 'Needs attention', 'orillacart' ),
		filters: () => [ { field: 'attention', operator: 'is', value: 'yes' } ],
	},
	{
		id: 'on_hold',
		label: __( 'On hold', 'orillacart' ),
		filters: () => [
			{ field: 'status', operator: 'isAny', value: [ 'on_hold' ] },
		],
	},
	{
		id: 'ship',
		label: __( 'To ship', 'orillacart' ),
		filters: () => [
			{ field: 'status', operator: 'isAny', value: [ 'processing' ] },
		],
	},
	{
		id: 'today',
		label: __( 'Today', 'orillacart' ),
		filters: () => [
			{
				field: 'placed_at',
				operator: 'on',
				value: shopDay(),
			},
		],
	},
];

/**
 * How many orders each quick view holds that asks for work; "All" says its own under the list. Counted by the list
 * itself, so that the figure is what a click shows.
 */
const fetchCounts = async (): Promise< Record< string, number > > =>
	Object.fromEntries(
		await Promise.all(
			QUICK_VIEWS.filter( ( { id } ) => id !== 'all' ).map(
				async ( { id, filters } ) => [
					id,
					(
						await fetchOrders(
							ordersQuery( {
								...DEFAULT_VIEW,
								perPage: 1,
								filters: filters(),
							} )
						)
					).total,
				]
			)
		)
	);

/**
 * Which quick view the filters are, or null for a view of one's own.
 *
 * @param filters The filters as set.
 */
function quickViewOf( filters: Filters | undefined ): string | null {
	const current = JSON.stringify( filters ?? [] );
	return (
		QUICK_VIEWS.find(
			( item ) => JSON.stringify( item.filters() ) === current
		)?.id ?? null
	);
}

/**
 * The Shop → Orders screen: every order, newest first, and one order at a time to work on.
 */
export function OrdersScreen() {
	const [ view, setView ] = useState< View >( () =>
		viewFromArgs( window.location.search, DEFAULT_VIEW )
	);
	// The filters work without them: a failure leaves their choices out.
	const methods = useServer(
		orderKeys.paymentMethods,
		fetchPaymentMethods
	).data;
	const payments: Payments = useMemo(
		() =>
			( methods ?? [] ).map( ( method ) => ( {
				value: method.gateway,
				label: method.name,
			} ) ),
		[ methods ]
	);
	const facets =
		useServer( orderKeys.facets, fetchOrderFacets ).data ?? NO_FACETS;
	const fieldList = useMemo(
		() => fields( payments, facets ),
		[ payments, facets ]
	);
	// A link can open one order (?order=165) or the new order form (?new=1): the Home screen's do.
	const [ selected, setSelected ] = useState< number | null >( () => {
		const number = Number(
			new URLSearchParams( window.location.search ).get( 'order' )
		);
		return Number.isInteger( number ) && number > 0 ? number : null;
	} );
	const [ creating, setCreating ] = useState(
		() => new URLSearchParams( window.location.search ).get( 'new' ) === '1'
	);
	const [ exporting, setExporting ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const quickView = quickViewOf( view.filters );
	// The next or previous page goes on from the order shown last or first (PLAN 1179).
	const [ cursor, setCursor ] = useState< PageCursor | null >( null );
	const query = withCursor( ordersQuery( view ), cursor );
	// Only the page of the view asked for last shows; the one before stays while it loads.
	const page =
		useServer( orderKeys.list( query ), () => fetchOrders( query ), {
			keepPrevious: true,
			onError: ( reason ) => setError( errorMessage( reason ) ),
		} ).data ?? null;

	const counts = useServer( orderKeys.counts, fetchCounts ).data;

	// The address keeps the list as it is, for a reload, the back button or a link to it.
	useEffect( () => {
		const adminPage = new URLSearchParams( window.location.search ).get(
			'page'
		);
		window.history.replaceState(
			null,
			'',
			addQueryArgs( window.location.pathname, {
				...( adminPage === null ? {} : { page: adminPage } ),
				...viewArgs( view ),
			} )
		);
	}, [ view ] );

	const load = () => {
		void reload( orderKeys.lists );
		void reload( orderKeys.facets );
	};

	if ( creating ) {
		return (
			<NewOrder
				onCreated={ ( id ) => {
					setCreating( false );
					setSelected( id );
				} }
				onBack={ () => setCreating( false ) }
			/>
		);
	}

	if ( selected !== null ) {
		return (
			<OrderDetail
				id={ selected }
				onBack={ () => {
					setSelected( null );
					load();
				} }
			/>
		);
	}

	return (
		<Page
			title={ __( 'Orders', 'orillacart' ) }
			actions={
				<>
					{ may( 'orillacart_orders' ) && (
						<Button
							variant="primary"
							onClick={ () => setCreating( true ) }
						>
							{ __( 'Add order', 'orillacart' ) }
						</Button>
					) }
					<Button
						variant="secondary"
						onClick={ () => setExporting( true ) }
					>
						{ __( 'Export', 'orillacart' ) }
					</Button>
				</>
			}
		>
			{ exporting && (
				<ExportDialog
					kind="orders"
					title={ __( 'Export the orders listed', 'orillacart' ) }
					query={ { ...ordersQuery( view ) } }
					formats={ [
						{
							value: 'csv',
							label: __( 'CSV (spreadsheet)', 'orillacart' ),
						},
						{ value: 'json', label: 'JSON' },
					] }
					onClose={ () => setExporting( false ) }
				/>
			) }
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<Chips
				label={ __( 'Quick views', 'orillacart' ) }
				items={ QUICK_VIEWS.map( ( { id, label } ) => {
					const count = counts?.[ id ];
					return {
						id,
						label,
						...( count !== undefined && { count } ),
					};
				} ) }
				selected={ quickView }
				onSelect={ ( id ) => {
					const chosen = QUICK_VIEWS.find(
						( item ) => item.id === id
					);
					if ( chosen ) {
						setView( {
							...view,
							page: 1,
							filters: chosen.filters(),
						} );
					}
				} }
			/>
			<DataViews< OrderSummary >
				view={ view }
				onChangeView={ ( next ) => {
					setCursor( cursorTo( view, next, page ) );
					setView( next );
				} }
				fields={ fieldList }
				data={ page?.orders ?? [] }
				getItemId={ ( item ) => String( item.number ) }
				isLoading={ page === null }
				paginationInfo={ {
					totalItems: page?.total ?? 0,
					totalPages: page?.pages ?? 1,
				} }
				defaultLayouts={ { table: {} } }
				searchLabel={ __(
					'Number, name, email, phone, address, SKU, tracking, invoice or coupon',
					'orillacart'
				) }
				onClickItem={ ( item ) => setSelected( item.number ) }
				isItemClickable={ () => true }
				actions={ (
					[
						{
							id: 'open',
							label: __( 'Open', 'orillacart' ),
							isPrimary: true,
							callback: ( [ item ] ) => {
								if ( item !== undefined ) {
									setSelected( item.number );
								}
							},
						},
						{
							id: 'status',
							label: __( 'Change status', 'orillacart' ),
							supportsBulk: true,
							modalHeader: __(
								'Change the status',
								'orillacart'
							),
							RenderModal: ( { items, closeModal } ) => (
								<ChangeStatus
									orders={ items }
									onDone={ ( failure, changed ) => {
										closeModal?.();
										if ( failure !== null ) {
											setError( failure );
										}
										if ( changed > 0 ) {
											notify(
												sprintf(
													/* translators: %d: how many orders */
													_n(
														'The status of %d order was changed.',
														'The status of %d orders was changed.',
														changed,
														'orillacart'
													),
													changed
												)
											);
										}
										load();
									} }
								/>
							),
						},
						{
							id: 'delete',
							label: __( 'Delete', 'orillacart' ),
							supportsBulk: true,
							isEligible: ( item ) =>
								! item.paid &&
								[ 'cancelled', 'failed' ].includes(
									item.status
								),
							modalHeader: __( 'Delete orders', 'orillacart' ),
							RenderModal: ( { items, closeModal } ) => (
								<DeleteOrders
									orders={ items }
									onDone={ ( failure ) => {
										closeModal?.();
										if ( failure !== null ) {
											setError( failure );
										}
										load();
									} }
								/>
							),
						},
					] as Action< OrderSummary >[]
				 ).filter(
					( action ) =>
						action.id === 'open' || may( 'orillacart_orders' )
				) }
				empty={
					<EmptyState
						title={ __( 'No orders found.', 'orillacart' ) }
						description={
							quickView === 'all' && view.search === ''
								? __(
										'Orders show here as customers place them, or when you add one.',
										'orillacart'
									)
								: __(
										'None match this view; try another, or clear the search.',
										'orillacart'
									)
						}
					/>
				}
			/>
		</Page>
	);
}

/**
 * Confirms and deletes orders that are not paid; those waiting for payment give their stock back.
 *
 * @param props        The orders and what to do afterwards.
 * @param props.orders The orders chosen.
 * @param props.onDone Receives the first failure, or null.
 */
function DeleteOrders( {
	orders,
	onDone,
}: {
	orders: OrderSummary[];
	onDone: ( failure: string | null ) => void;
} ) {
	const [ busy, setBusy ] = useState( false );
	const remove = async () => {
		setBusy( true );
		let failure: string | null = null;
		for ( const order of orders ) {
			try {
				await deleteOrder( order.number );
			} catch ( reason ) {
				failure ??= errorMessage( reason );
			}
		}
		onDone( failure );
	};

	return (
		<>
			<p>
				{ sprintf(
					/* translators: %s: order numbers */
					__( 'Delete %s for good?', 'orillacart' ),
					orders.map( ( order ) => `#${ order.number }` ).join( ', ' )
				) }
			</p>
			<Button
				variant="primary"
				isDestructive
				isBusy={ busy }
				disabled={ busy }
				onClick={ () => void remove() }
			>
				{ __( 'Delete', 'orillacart' ) }
			</Button>
		</>
	);
}

/**
 * Moves several orders to a status at once, with one note for their histories; an order the move is not allowed
 * for is reported and the rest go on.
 *
 * @param props        The orders and what to do afterwards.
 * @param props.orders The orders chosen.
 * @param props.onDone Receives the first failure, or null, and how many were changed.
 */
function ChangeStatus( {
	orders,
	onDone,
}: {
	orders: OrderSummary[];
	onDone: ( failure: string | null, changed: number ) => void;
} ) {
	const [ status, setStatus ] = useState< Status >( 'processing' );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const move = async () => {
		setBusy( true );
		let failure: string | null = null;
		let changed = 0;
		for ( const order of orders ) {
			try {
				await changeStatus( order.number, status, note );
				changed += 1;
			} catch ( reason ) {
				failure ??= errorMessage( reason );
			}
		}
		onDone( failure, changed );
	};

	return (
		<form
			className="oc-modal-form"
			onSubmit={ ( event ) => {
				event.preventDefault();
				void move();
			} }
		>
			<p>
				{ sprintf(
					/* translators: %d: how many orders */
					_n(
						'Move %d order to:',
						'Move %d orders to:',
						orders.length,
						'orillacart'
					),
					orders.length
				) }
			</p>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Status', 'orillacart' ) }
				value={ status }
				options={ STATUSES.map( ( value ) => ( {
					value,
					label: STATUS_LABELS[ value ],
				} ) ) }
				onChange={ ( value ) => setStatus( value ) }
			/>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Note for the history (optional)', 'orillacart' ) }
				value={ note }
				onChange={ setNote }
			/>
			<div className="oc-modal-form__actions">
				<Button
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy }
				>
					{ __( 'Change status', 'orillacart' ) }
				</Button>
			</div>
		</form>
	);
}
