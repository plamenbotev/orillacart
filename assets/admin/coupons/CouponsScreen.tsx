import { Button } from '@wordpress/components';
import {
	DataViews,
	type Field as ListField,
	type View,
} from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { tag } from '@wordpress/icons';

import { errorMessage } from '../shared/api';
import { shopDateTime } from '../shared/dates';
import { useConfirm } from '../shared/useConfirm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { Badge, EmptyState, notify, Page } from '../shared/ui';
import { reload, useServer } from '../shared/query';
import { type Coupon, couponKeys, deleteCoupon, fetchCoupons } from './api';
import {
	CouponForm,
	couponFields,
	discountLabel,
} from '../discounts/CouponForm';

const FIELDS: ListField< Coupon >[] = [
	{
		id: 'code',
		label: __( 'Code', 'orillacart' ),
		enableHiding: false,
		enableSorting: false,
	},
	{
		id: 'discount',
		label: __( 'Discount', 'orillacart' ),
		enableSorting: false,
		getValue: ( { item } ) => discountLabel( item ),
	},
	{
		id: 'description',
		label: __( 'Description', 'orillacart' ),
		enableSorting: false,
	},
	{
		id: 'made_by',
		label: __( 'Made by', 'orillacart' ),
		enableSorting: false,
		getValue: ( { item } ) =>
			item.made_by ?? __( 'The shop', 'orillacart' ),
	},
	{
		id: 'uses',
		label: __( 'Used', 'orillacart' ),
		enableSorting: false,
		getValue: ( { item } ) =>
			item.usage_limit === null
				? String( item.uses )
				: `${ item.uses } / ${ item.usage_limit }`,
	},
	{
		id: 'ends_at',
		label: __( 'Ends', 'orillacart' ),
		enableSorting: false,
		getValue: ( { item } ) =>
			item.ends_at === null ? '—' : shopDateTime( item.ends_at ),
	},
	{
		id: 'active',
		label: __( 'Status', 'orillacart' ),
		enableSorting: false,
		getValue: ( { item } ) =>
			item.active
				? __( 'Active', 'orillacart' )
				: __( 'Off', 'orillacart' ),
		render: ( { item } ) => (
			<Badge tone={ item.active ? 'success' : 'neutral' }>
				{ item.active
					? __( 'Active', 'orillacart' )
					: __( 'Off', 'orillacart' ) }
			</Badge>
		),
	},
];

/**
 * The Shop → Coupons screen: the codes customers enter at the cart or checkout, what each takes off, on which
 * items, when and for whom it holds, and how often it may be used.
 */
export function CouponsScreen() {
	const [ confirmation, confirm ] = useConfirm();
	const [ view, setView ] = useState< View >( {
		type: 'table',
		page: 1,
		perPage: 20,
		search: '',
		fields: [ 'discount', 'description', 'uses', 'ends_at', 'active' ],
		titleField: 'code',
		layout: {},
	} );
	const [ editing, setEditingNow ] = useState< Coupon | 'new' | null >(
		null
	);
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setEditing = ( next: Parameters< typeof setEditingNow >[ 0 ] ) =>
		next !== editing && guard( () => setEditingNow( next ) );
	const [ error, setError ] = useState< string | null >( null );

	const fail = ( failure: unknown ) =>
		setError( errorMessage( failure, couponFields() ) );
	const query = {
		search: view.search === '' ? undefined : view.search,
		page: view.page ?? 1,
		per_page: view.perPage ?? 20,
	};
	// Only the answer for the search typed last shows, not an older one that came back late.
	const page = useServer(
		couponKeys.list( query ),
		() => fetchCoupons( query ),
		{ keepPrevious: true, onError: fail }
	).data;
	const load = () => void reload( couponKeys.lists );

	const add = (
		<Button variant="primary" onClick={ () => setEditing( 'new' ) }>
			{ __( 'Add a coupon', 'orillacart' ) }
		</Button>
	);

	return (
		<Page
			title={ __( 'Coupons', 'orillacart' ) }
			description={ __(
				'Codes customers enter at the cart or checkout: what each takes off, on which items, when and for whom it holds.',
				'orillacart'
			) }
			actions={ editing === null && add }
			error={ error }
			onDismissError={ () => setError( null ) }
		>
			{ confirmation }
			{ leaving }
			{ editing !== null && (
				<Guarded>
					<CouponForm
						key={ editing === 'new' ? 'new' : editing.id }
						coupon={ editing === 'new' ? null : editing }
						onClose={ () => setEditing( null ) }
						onSaved={ ( saved ) => {
							setEditingNow( null );
							load();
							notify(
								sprintf(
									/* translators: %s: coupon code */
									__(
										'The coupon %s was saved.',
										'orillacart'
									),
									saved.code
								)
							);
						} }
						onError={ fail }
					/>
				</Guarded>
			) }
			<DataViews< Coupon >
				view={ view }
				onChangeView={ setView }
				fields={ FIELDS }
				data={ page?.coupons ?? [] }
				getItemId={ ( item ) => String( item.id ) }
				isLoading={ page === undefined }
				paginationInfo={ {
					totalItems: page?.total ?? 0,
					totalPages: page?.pages ?? 1,
				} }
				defaultLayouts={ { table: {} } }
				searchLabel={ __(
					'Search codes, those add-ons made too',
					'orillacart'
				) }
				onClickItem={ setEditing }
				isItemClickable={ () => true }
				actions={ [
					{
						id: 'edit',
						label: __( 'Edit', 'orillacart' ),
						isPrimary: true,
						callback: ( [ item ] ) => setEditing( item ?? null ),
					},
					{
						id: 'delete',
						label: __( 'Delete', 'orillacart' ),
						callback: ( [ item ] ) => {
							if ( item ) {
								confirm(
									sprintf(
										/* translators: %s: coupon code */
										__(
											'Delete the coupon %s? Orders that used it keep their discount.',
											'orillacart'
										),
										item.code
									),
									() =>
										deleteCoupon( item.id )
											.then( load )
											.catch( fail )
								);
							}
						},
					},
				] }
				empty={
					<EmptyState
						icon={ tag }
						title={ __( 'No coupons yet.', 'orillacart' ) }
						description={ __(
							'A coupon is a code customers enter for a discount, free shipping or a gift.',
							'orillacart'
						) }
						action={ add }
					/>
				}
			/>
		</Page>
	);
}
