import { DataViews, type Field, type View } from '@wordpress/dataviews';
import { useCallback, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import {
	type Customer,
	type CustomerGroup,
	customerKeys,
	fetchCustomer,
	fetchCustomers,
	fetchGroups,
} from './api';
import { CustomerCard } from './CustomerCard';
import { InvitationsSection } from './InvitationsSection';
import { money } from '../shared/money';
import { reload, remember, useServer } from '../shared/query';
import { shopDate } from '../shared/dates';
import { EmptyState, Page, Skeleton, notify } from '../shared/ui';

const NO_GROUPS: CustomerGroup[] = [];

const FIELDS: Field< Customer >[] = [
	{
		id: 'name',
		label: __( 'Customer', 'orillacart' ),
		enableHiding: false,
		enableSorting: false,
		getValue: ( { item } ) => `${ item.first_name } ${ item.last_name }`,
	},
	{ id: 'email', label: __( 'Email', 'orillacart' ), enableSorting: false },
	{ id: 'orders', label: __( 'Orders', 'orillacart' ), enableSorting: false },
	{
		id: 'spent',
		label: __( 'Spent', 'orillacart' ),
		enableSorting: false,
		render: ( { item } ) =>
			item.lifetime_value
				? money(
						item.lifetime_value.spent,
						item.lifetime_value.currency
					)
				: '',
	},
	{
		id: 'registered_at',
		label: __( 'Since', 'orillacart' ),
		enableSorting: false,
		render: ( { item } ) => shopDate( item.registered_at ),
	},
];

/** A customer known by their number alone, from the page's address. */
type Linked = Pick< Customer, 'id' >;

function linked(): Linked | null {
	const id = Number(
		new URLSearchParams( window.location.search ).get( 'customer' )
	);
	return Number.isInteger( id ) && id > 0 ? { id } : null;
}

/**
 * The Shop → Customers screen: the customers who made an account, and one at a time to work on.
 */
export function CustomersScreen() {
	const [ view, setView ] = useState< View >( {
		type: 'table',
		page: 1,
		perPage: 20,
		search: '',
		fields: [ 'email', 'orders', 'registered_at' ],
		titleField: 'name',
		layout: {},
	} );
	// The row opened; the customer shown is read whole under its key, the row's copy shown meanwhile.
	// An order links to its customer (?customer=2): the number alone, until the customer comes.
	const [ row, setRowNow ] = useState< Customer | Linked | null >( linked );
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setSelected = ( next: Customer | null ) =>
		next?.id !== row?.id && guard( () => setRowNow( next ) );
	const [ error, setError ] = useState< string | null >( null );

	const fail = useCallback(
		( failure: unknown ) => setError( errorMessage( failure ) ),
		[]
	);

	const groups =
		useServer( customerKeys.groups, fetchGroups, { onError: fail } ).data ??
		NO_GROUPS;
	const query = {
		search: view.search === '' ? undefined : view.search,
		page: view.page ?? 1,
		per_page: view.perPage ?? 20,
	};
	const page = useServer(
		customerKeys.list( query ),
		() => fetchCustomers( query ),
		{ keepPrevious: true, onError: fail }
	).data;
	// The list's rows have no extensions' fields, which only the record's own view carries.
	const whole = useServer(
		customerKeys.record( row?.id ?? 0 ),
		() => fetchCustomer( row?.id ?? 0 ),
		{ enabled: row !== null, onError: fail }
	).data;
	const selected = whole ?? ( row !== null && 'email' in row ? row : null );

	if ( row !== null && selected === null ) {
		return (
			<Page
				title={ __( 'Customer', 'orillacart' ) }
				back={ {
					label: __( 'All customers', 'orillacart' ),
					onClick: () => setRowNow( null ),
				} }
				error={ error }
			>
				{ error === null && <Skeleton lines={ 4 } /> }
			</Page>
		);
	}

	if ( row !== null && selected !== null ) {
		return (
			<Page
				title={
					`${ selected.first_name } ${ selected.last_name }`.trim() ||
					selected.email
				}
				back={ {
					label: __( 'All customers', 'orillacart' ),
					onClick: () => setSelected( null ),
				} }
				error={ error }
				onDismissError={ () => setError( null ) }
			>
				{ leaving }
				<Guarded>
					<CustomerCard
						key={ selected.id }
						customer={ selected }
						groups={ groups }
						onSaved={ ( saved ) => {
							// A save's answer without the extensions' fields keeps those shown.
							remember< Customer >(
								customerKeys.record( saved.id ),
								( shown ) => ( {
									...saved,
									extensions:
										saved.extensions ??
										shown?.extensions ??
										null,
								} )
							);
							void reload( customerKeys.lists );
							notify( __( 'Saved.', 'orillacart' ) );
						} }
						onError={ fail }
					/>
				</Guarded>
			</Page>
		);
	}

	return (
		<Page
			title={ __( 'Customers', 'orillacart' ) }
			error={ error }
			onDismissError={ () => setError( null ) }
		>
			{ leaving }
			<DataViews< Customer >
				view={ view }
				onChangeView={ setView }
				fields={ FIELDS }
				data={ page?.customers ?? [] }
				getItemId={ ( item ) => String( item.id ) }
				isLoading={ page === null }
				paginationInfo={ {
					totalItems: page?.total ?? 0,
					totalPages: page?.pages ?? 1,
				} }
				defaultLayouts={ { table: {} } }
				searchLabel={ __( 'Search by email or name', 'orillacart' ) }
				onClickItem={ setSelected }
				isItemClickable={ () => true }
				actions={ [
					{
						id: 'edit',
						label: __( 'Edit addresses', 'orillacart' ),
						isPrimary: true,
						callback: ( [ item ] ) => setSelected( item ?? null ),
					},
				] }
				empty={
					<EmptyState
						title={ __(
							'No customers have made an account yet.',
							'orillacart'
						) }
						description={ __(
							'Customers who make an account at checkout or in the shop show here; guests are on their orders.',
							'orillacart'
						) }
					/>
				}
			/>
			<InvitationsSection onError={ fail } />
		</Page>
	);
}
