import {
	Button,
	ComboboxControl,
	Flex,
	FlexItem,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import { fetchStockrooms, STOCKROOMS } from '../inventory/api';
import { searchProducts } from '../catalog/products';
import { errorMessage } from '../shared/api';
import { fromLocal, when } from '../shared/dates';
import { useSearch, useServer } from '../shared/query';
import {
	fetchStockHistory,
	type StockHistory,
	type StockHistoryQuery,
	type StockReason,
} from './api';
import { type Column, DataTable, Section, Skeleton } from '../shared/ui';

const NO_ROOMS: { id: number; name: string }[] = [];
const NO_PRODUCTS: { id: number; title: string }[] = [];

export const REASONS: Record< StockReason, string > = {
	sale: __( 'Sold', 'orillacart' ),
	release: __( 'Given back by an order', 'orillacart' ),
	return: __( 'Returned', 'orillacart' ),
	count: __( 'Counted', 'orillacart' ),
	import: __( 'Imported', 'orillacart' ),
	bulk_edit: __( 'Bulk edit', 'orillacart' ),
};

const TOTALS: Column< StockHistory[ 'totals' ][ number ] >[] = [
	{
		id: 'stockroom',
		label: __( 'Stockroom', 'orillacart' ),
		render: ( total ) => total.stockroom,
	},
	{
		id: 'why',
		label: __( 'Why', 'orillacart' ),
		render: ( total ) => REASONS[ total.reason ],
	},
	{
		id: 'in',
		label: __( 'In', 'orillacart' ),
		align: 'end',
		render: ( total ) => total.in,
	},
	{
		id: 'out',
		label: __( 'Out', 'orillacart' ),
		align: 'end',
		render: ( total ) => total.out,
	},
];

const MOVEMENTS: Column< StockHistory[ 'movements' ][ number ] >[] = [
	{
		id: 'item',
		label: __( 'Item', 'orillacart' ),
		render: ( movement ) => (
			<>
				{ movement.name }
				{ movement.sku !== null && (
					<small className="orillacart-stock__code">
						{ movement.sku }
					</small>
				) }
			</>
		),
	},
	{
		id: 'when',
		label: __( 'When', 'orillacart' ),
		nowrap: true,
		render: ( movement ) => when( movement.at ),
	},
	{
		id: 'stockroom',
		label: __( 'Stockroom', 'orillacart' ),
		render: ( movement ) => movement.stockroom,
	},
	{
		id: 'why',
		label: __( 'Why', 'orillacart' ),
		render: ( movement ) => (
			<span>
				{ REASONS[ movement.reason ] }
				{ movement.order_id !== null && (
					<>
						{ ' ' }
						<a
							href={ addQueryArgs( 'admin.php', {
								page: 'orillacart-orders',
								s: movement.order_id,
							} ) }
						>
							{ sprintf(
								/* translators: %d: order number */
								__( '#%d', 'orillacart' ),
								movement.order_id
							) }
						</a>
					</>
				) }
			</span>
		),
	},
	{
		id: 'who',
		label: __( 'Who', 'orillacart' ),
		render: ( movement ) => movement.user ?? '',
	},
	{
		id: 'change',
		label: __( 'Change', 'orillacart' ),
		align: 'end',
		render: ( movement ) =>
			movement.delta > 0 ? `+${ movement.delta }` : movement.delta,
	},
	{
		id: 'then',
		label: __( 'Then', 'orillacart' ),
		align: 'end',
		render: ( movement ) => movement.after,
	},
];

/**
 * The stock history: every move of a level, newest first, by product, stockroom, reason and time, with what
 * moved in and out in all for the time looked at.
 */
export function HistoryTab() {
	const [ query, setQuery ] = useState< StockHistoryQuery >( {
		product: null,
		stockroom: null,
		reason: null,
		from: null,
		before: null,
		page: 1,
	} );
	const [ days, setDays ] = useState( { from: '', before: '' } );
	const [ error, setError ] = useState< string | null >( null );
	const [ words, setWords ] = useState( '' );
	// Without them the filters offer none; the history works without.
	const rooms = useServer( STOCKROOMS, fetchStockrooms ).data ?? NO_ROOMS;
	const products =
		useSearch( [ 'stock-history-products' ], words.trim(), searchProducts, {
			enabled: words.trim().length > 1,
		} ).data ?? NO_PRODUCTS;
	const history: StockHistory | null =
		useServer(
			[ 'stock-history', query ],
			() => fetchStockHistory( query ),
			{ onError: ( reason ) => setError( errorMessage( reason ) ) }
		).data ?? null;

	const change = ( changes: Partial< StockHistoryQuery > ) =>
		setQuery( { ...query, ...changes, page: 1 } );
	const day = ( value: string ) =>
		value === '' ? null : fromLocal( `${ value }T00:00` );

	return (
		<Section>
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<Flex align="flex-end" justify="flex-start" wrap>
				<FlexItem>
					<ComboboxControl
						__next40pxDefaultSize
						label={ __( 'Product', 'orillacart' ) }
						value={
							query.product === null
								? null
								: String( query.product )
						}
						options={ products.map( ( found ) => ( {
							value: String( found.id ),
							label: found.title,
						} ) ) }
						onFilterValueChange={ setWords }
						onChange={ ( value ) =>
							change( {
								product:
									value === null || value === undefined
										? null
										: Number( value ),
							} )
						}
					/>
				</FlexItem>
				<FlexItem>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Stockroom', 'orillacart' ) }
						value={
							query.stockroom === null
								? ''
								: String( query.stockroom )
						}
						options={ [
							{ value: '', label: __( 'All', 'orillacart' ) },
							...rooms.map( ( room ) => ( {
								value: String( room.id ),
								label: room.name,
							} ) ),
						] }
						onChange={ ( value ) =>
							change( {
								stockroom:
									value === '' ? null : Number( value ),
							} )
						}
					/>
				</FlexItem>
				<FlexItem>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Why', 'orillacart' ) }
						value={ query.reason ?? '' }
						options={ [
							{ value: '', label: __( 'All', 'orillacart' ) },
							...Object.entries( REASONS ).map(
								( [ value, label ] ) => ( { value, label } )
							),
						] }
						onChange={ ( value ) =>
							change( {
								reason:
									value === ''
										? null
										: ( value as StockReason ),
							} )
						}
					/>
				</FlexItem>
				<FlexItem>
					<TextControl
						__next40pxDefaultSize
						type="date"
						label={ __( 'From', 'orillacart' ) }
						value={ days.from }
						onChange={ ( value ) => {
							setDays( { ...days, from: value } );
							change( { from: day( value ) } );
						} }
					/>
				</FlexItem>
				<FlexItem>
					<TextControl
						__next40pxDefaultSize
						type="date"
						label={ __( 'Before', 'orillacart' ) }
						value={ days.before }
						onChange={ ( value ) => {
							setDays( { ...days, before: value } );
							change( { before: day( value ) } );
						} }
					/>
				</FlexItem>
			</Flex>
			{ history === null ? (
				<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
			) : (
				<>
					{ history.totals.length > 0 && (
						<div className="orillacart-stock-totals">
							<DataTable
								caption={ __(
									'In and out in all',
									'orillacart'
								) }
								columns={ TOTALS }
								rows={ history.totals }
								rowKey={ ( total ) =>
									`${ total.stockroomId }:${ total.reason }`
								}
							/>
						</div>
					) }
					<DataTable
						caption={ __( 'Every change', 'orillacart' ) }
						columns={ MOVEMENTS }
						rows={ history.movements }
						rowKey={ ( movement ) => movement.id }
						empty={ __(
							'Nothing moved in this time.',
							'orillacart'
						) }
					/>
					<Flex justify="flex-end">
						<Button
							variant="tertiary"
							disabled={ history.page <= 1 }
							onClick={ () =>
								setQuery( { ...query, page: query.page - 1 } )
							}
						>
							{ __( 'Newer', 'orillacart' ) }
						</Button>
						<Button
							variant="tertiary"
							disabled={ history.page >= history.pages }
							onClick={ () =>
								setQuery( { ...query, page: query.page + 1 } )
							}
						>
							{ __( 'Older', 'orillacart' ) }
						</Button>
					</Flex>
				</>
			) }
		</Section>
	);
}
