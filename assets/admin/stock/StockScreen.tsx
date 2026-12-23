import {
	Button,
	ComboboxControl,
	Flex,
	FlexItem,
	Notice,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { searchProducts } from '../catalog/products';
import { errorMessage } from '../shared/api';
import {
	changeLevels,
	changedLevels,
	fetchCategories,
	fetchStockSheet,
	type StockItemRef,
	type StockSheetQuery,
} from './api';
import { reload, useSearch, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { Badge, SaveBar, Section, Skeleton } from '../shared/ui';

const MODES: Record< string, string > = {
	tracked: __( 'Counted', 'orillacart' ),
	always_available: __( 'Always available', 'orillacart' ),
	unavailable: __( 'Not for sale', 'orillacart' ),
};

/**
 * A changed cell: the typed text, '' for "no level"; the level the screen showed when it was typed (sent as `was`,
 * so a sale made meanwhile is not overwritten), and the item's name, for saying which cell moved.
 */
type Edits = Record<
	string,
	{ change: StockItemRef; text: string; was: number | null; name: string }
>;

/** Cells whose level moved since they were loaded, as they are now, by cell. */
type Moved = Record< string, number | null >;

const NO_EDITS: Edits = {};
const FORM = 'orillacart-stock-sheet';
const NO_CATEGORIES: { id: number; name: string; depth: number }[] = [];
const NO_PARENTS: { id: number; title: string }[] = [];
const SHEETS = [ 'stock-sheet' ];

const cellKey = ( kind: string, id: number, stockroom: number ) =>
	`${ kind }:${ id }:${ stockroom }`;

/**
 * Shop → Stock: every product and variation, or every attribute option, with what each stockroom holds; the
 * shop counts and corrects many at once. Changes are kept while paging and filtering until they are saved.
 */
export function StockScreen() {
	const [ query, setQuery ] = useState< StockSheetQuery >( {
		kind: 'items',
		stockroom: null,
		category: null,
		search: '',
		parent: null,
		page: 1,
	} );
	const [ search, setSearch ] = useState( '' );
	const [ parentSearch, setParentSearch ] = useState( '' );
	const [ status, setStatus ] = useState<
		| { kind: 'idle' | 'saved' }
		| { kind: 'error'; message: string }
		| { kind: 'moved'; message: string; moved: Moved }
	>( { kind: 'idle' } );
	const failed = ( error: unknown ) =>
		setStatus( { kind: 'error', message: errorMessage( error ) } );
	const form = useForm< Edits >( NO_EDITS, {
		onError: ( error ) => {
			const changedNow = changedLevels( error );
			if ( changedNow === null ) {
				failed( error );
				return;
			}
			// Nothing was saved: what was typed stays, the cells that moved say what they hold now, and the sheet
			// shows the levels as they are.
			setStatus( {
				kind: 'moved',
				message: errorMessage( error ),
				moved: Object.fromEntries(
					changedNow.map( ( level ) => [
						cellKey( level.kind, level.id, level.stockroom_id ),
						level.quantity,
					] )
				),
			} );
			void reload( SHEETS );
		},
	} );
	const edits = form.draft;

	// Without categories the filter offers none; the sheet works without it.
	const categories =
		useServer( [ 'stock-categories' ], fetchCategories ).data ??
		NO_CATEGORIES;
	const parents =
		useSearch( [ 'stock-parents' ], parentSearch, searchProducts, {
			delay: 250,
		} ).data ?? NO_PARENTS;

	// The search waits for a pause in typing.
	useEffect( () => {
		const timer = window.setTimeout(
			() =>
				setQuery( ( current ) =>
					current.search === search
						? current
						: { ...current, search, page: 1 }
				),
			300
		);
		return () => window.clearTimeout( timer );
	}, [ search ] );

	const sheet =
		useServer( [ ...SHEETS, query ], () => fetchStockSheet( query ), {
			onError: failed,
		} ).data ?? null;

	const filter = ( change: Partial< StockSheetQuery > ) =>
		setQuery( ( current ) => ( {
			...current,
			...change,
			page: change.page ?? 1,
		} ) );

	const changed = Object.keys( edits ).length;
	const invalid = Object.values( edits ).some(
		( edit ) => edit.text !== '' && ! /^\d+$/.test( edit.text )
	);

	/**
	 * Saves the cells typed; what is typed while the save runs stays, not saved yet.
	 *
	 * @param moved The levels that moved, which the owner saw and saves over.
	 */
	const save = ( moved: Moved = {} ) => {
		setStatus( { kind: 'idle' } );
		void form
			.save(
				( sending ) =>
					// The answer has no body: true says it was saved.
					changeLevels(
						Object.entries( sending ).map( ( [ key, edit ] ) => ( {
							...edit.change,
							quantity:
								edit.text === '' ? null : Number( edit.text ),
							was:
								key in moved
									? ( moved[ key ] ?? null )
									: edit.was,
						} ) )
					).then( () => true ),
				{ form: () => NO_EDITS }
			)
			.then( ( answer ) => {
				if ( answer !== undefined ) {
					setStatus( { kind: 'saved' } );
					void reload( SHEETS );
				}
			} );
	};

	const stockroomName = ( id: number ) =>
		sheet?.stockrooms.find( ( stockroom ) => stockroom.id === id )?.name ??
		`#${ id }`;

	return (
		<>
			{ status.kind === 'error' && (
				<Notice status="error" isDismissible={ false }>
					{ status.message }
				</Notice>
			) }
			{ status.kind === 'moved' && (
				<Notice status="warning" isDismissible={ false }>
					<p>{ status.message }</p>
					<ul>
						{ Object.entries( status.moved ).map(
							( [ key, now ] ) => {
								const edit = edits[ key ];
								const stockroom = Number(
									key.split( ':' )[ 2 ]
								);
								return (
									<li key={ key }>
										{ sprintf(
											/* translators: 1: item name, 2: stockroom name, 3: the level now, 4: what was typed */
											__(
												'%1$s in %2$s now holds %3$s; you typed %4$s.',
												'orillacart'
											),
											edit?.name ?? key,
											stockroomName( stockroom ),
											now === null
												? __( 'none', 'orillacart' )
												: String( now ),
											edit === undefined ||
												edit.text === ''
												? __( 'none', 'orillacart' )
												: edit.text
										) }
									</li>
								);
							}
						) }
					</ul>
					<Button
						variant="secondary"
						onClick={ () => save( status.moved ) }
					>
						{ __( 'Save what I typed anyway', 'orillacart' ) }
					</Button>
				</Notice>
			) }
			{ status.kind === 'saved' && (
				<Notice status="success" isDismissible={ false }>
					{ __( 'Stock saved.', 'orillacart' ) }
				</Notice>
			) }

			<Section
				description={ __(
					'Leave a field empty where the stockroom does not hold the item. To sell an item without limit, make it Always available on its own page.',
					'orillacart'
				) }
			>
				<Flex
					className="orillacart-stock__filters"
					align="flex-end"
					wrap
				>
					<FlexItem>
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Show', 'orillacart' ) }
							value={ query.kind }
							options={ [
								{
									label: __(
										'Products and variations',
										'orillacart'
									),
									value: 'items',
								},
								{
									label: __(
										'Attribute options',
										'orillacart'
									),
									value: 'options',
								},
							] }
							onChange={ ( kind ) =>
								filter( {
									kind,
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
								{
									label: __( 'All stockrooms', 'orillacart' ),
									value: '',
								},
								...( sheet?.stockrooms ?? [] ).map(
									( stockroom ) => ( {
										label: stockroom.name,
										value: String( stockroom.id ),
									} )
								),
							] }
							onChange={ ( value ) =>
								filter( {
									stockroom:
										value === '' ? null : Number( value ),
								} )
							}
						/>
					</FlexItem>
					{ query.kind === 'items' && (
						<>
							<FlexItem>
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Category', 'orillacart' ) }
									value={
										query.category === null
											? ''
											: String( query.category )
									}
									options={ [
										{
											label: __(
												'All categories',
												'orillacart'
											),
											value: '',
										},
										...categories.map( ( category ) => ( {
											label: `${ '— '.repeat( category.depth ) }${ category.name }`,
											value: String( category.id ),
										} ) ),
									] }
									onChange={ ( value ) =>
										filter( {
											category:
												value === ''
													? null
													: Number( value ),
										} )
									}
								/>
							</FlexItem>
							<FlexItem>
								<ComboboxControl
									__next40pxDefaultSize
									label={ __( 'One product', 'orillacart' ) }
									value={
										query.parent === null
											? null
											: String( query.parent )
									}
									options={ parents.map( ( product ) => ( {
										label: product.title,
										value: String( product.id ),
									} ) ) }
									onFilterValueChange={ setParentSearch }
									onChange={ ( value ) =>
										filter( {
											parent: value
												? Number( value )
												: null,
										} )
									}
								/>
							</FlexItem>
						</>
					) }
					<FlexItem isBlock>
						<SearchControl
							__nextHasNoMarginBottom
							label={
								query.kind === 'items'
									? __(
											'Search by name, SKU or ID',
											'orillacart'
										)
									: __(
											'Search by option, attribute or set',
											'orillacart'
										)
							}
							value={ search }
							onChange={ setSearch }
						/>
					</FlexItem>
				</Flex>

				{ sheet === null ? (
					status.kind !== 'error' && (
						<Skeleton
							lines={ 3 }
							widths={ [ '60%', '90%', '40%' ] }
						/>
					)
				) : (
					<form
						id={ FORM }
						className="orillacart-stock__sheet"
						onSubmit={ ( event ) => {
							event.preventDefault();
							if ( ! invalid ) {
								save();
							}
						} }
					>
						<div className="oc-table-wrap">
							<table className="oc-table oc-table--rows orillacart-stock__table">
								<thead>
									<tr>
										<th scope="col">
											{ query.kind === 'items'
												? __( 'Product', 'orillacart' )
												: __( 'Option', 'orillacart' ) }
										</th>
										<th scope="col">
											{ query.kind === 'items'
												? __( 'Stock', 'orillacart' )
												: __(
														'Belongs to',
														'orillacart'
													) }
										</th>
										{ sheet.stockrooms.map(
											( stockroom ) => (
												<th
													scope="col"
													key={ stockroom.id }
													className="orillacart-stock__amount"
												>
													{ stockroom.name }
												</th>
											)
										) }
									</tr>
								</thead>
								<tbody>
									{ sheet.rows.length === 0 && (
										<tr>
											<td
												colSpan={
													2 + sheet.stockrooms.length
												}
											>
												{ __(
													'Nothing matches.',
													'orillacart'
												) }
											</td>
										</tr>
									) }
									{ sheet.rows.map( ( row ) => (
										<tr key={ `${ row.kind }:${ row.id }` }>
											<td>
												{ row.product_id === null ? (
													row.name
												) : (
													<a
														href={ `post.php?post=${ row.product_id }&action=edit` }
													>
														{ row.name }
													</a>
												) }
												{ query.kind === 'items' && (
													<small className="orillacart-stock__code">
														{ row.sku ??
															sprintf(
																/* translators: %d: a product's or variation's id */
																__(
																	'ID %d',
																	'orillacart'
																),
																row.id
															) }
													</small>
												) }
											</td>
											<td>
												{ query.kind === 'options' ? (
													row.owner
												) : (
													<StockState
														mode={ row.stock_mode }
														none={
															query.stockroom ===
																null &&
															Object.values(
																row.levels
															).every(
																( level ) =>
																	level === 0
															)
														}
													/>
												) }
											</td>
											{ sheet.stockrooms.map(
												( stockroom ) => {
													const key = cellKey(
														row.kind,
														row.id,
														stockroom.id
													);
													const saved =
														row.levels[
															String(
																stockroom.id
															)
														];
													const text =
														edits[ key ]?.text ??
														( saved === undefined
															? ''
															: String( saved ) );
													return (
														<td
															key={ stockroom.id }
															className="orillacart-stock__amount"
															data-label={
																stockroom.name
															}
														>
															<input
																type="number"
																min={ 0 }
																step={ 1 }
																inputMode="numeric"
																placeholder="—"
																className={
																	edits[ key ]
																		? 'is-changed'
																		: undefined
																}
																aria-label={ sprintf(
																	/* translators: 1: item name, 2: stockroom name */
																	__(
																		'%1$s in %2$s',
																		'orillacart'
																	),
																	row.name,
																	stockroom.name
																) }
																value={ text }
																onChange={ (
																	event
																) => {
																	const value =
																		event.target.value.trim();
																	form.set(
																		(
																			current
																		) => {
																			const next =
																				{
																					...current,
																				};
																			if (
																				value ===
																				( saved ===
																				undefined
																					? ''
																					: String(
																							saved
																						) )
																			) {
																				delete next[
																					key
																				];
																			} else {
																				next[
																					key
																				] =
																					{
																						change: {
																							kind: row.kind,
																							id: row.id,
																							stockroom_id:
																								stockroom.id,
																						},
																						text: value,
																						// What the screen showed when first typed.
																						was:
																							current[
																								key
																							]
																								?.was ??
																							saved ??
																							null,
																						name: row.name,
																					};
																			}
																			return next;
																		}
																	);
																} }
															/>
														</td>
													);
												}
											) }
										</tr>
									) ) }
								</tbody>
							</table>
						</div>

						<Flex
							className="orillacart-stock__footer"
							justify="space-between"
						>
							<span
								className="orillacart-stock__invalid"
								role="status"
							>
								{ invalid &&
									__(
										'Amounts are whole numbers of 0 or more.',
										'orillacart'
									) }
							</span>
							<Flex justify="flex-end" expanded={ false }>
								<Button
									variant="secondary"
									disabled={ sheet.page <= 1 }
									onClick={ () =>
										filter( { page: sheet.page - 1 } )
									}
								>
									{ __( 'Previous', 'orillacart' ) }
								</Button>
								<span>
									{ sprintf(
										/* translators: 1: the page, 2: how many pages */
										__( 'Page %1$d of %2$d', 'orillacart' ),
										sheet.page,
										sheet.pages
									) }
								</span>
								<Button
									variant="secondary"
									disabled={ sheet.page >= sheet.pages }
									onClick={ () =>
										filter( { page: sheet.page + 1 } )
									}
								>
									{ __( 'Next', 'orillacart' ) }
								</Button>
							</Flex>
						</Flex>
						<SaveBar
							dirty={ changed > 0 }
							busy={ form.busy }
							form={ FORM }
							label={ sprintf(
								/* translators: %d: number of changed amounts */
								_n(
									'Save %d change',
									'Save %d changes',
									changed,
									'orillacart'
								),
								changed
							) }
							onUndo={ () => form.set( NO_EDITS ) }
						/>
					</form>
				) }
			</Section>
		</>
	);
}

/**
 * How an item's stock stands: how it is counted, or that none is left.
 *
 * @param props
 * @param props.mode How its stock is kept.
 * @param props.none Whether every stockroom holds none.
 */
function StockState( { mode, none }: { mode: string; none: boolean } ) {
	return mode === 'tracked' && none ? (
		<Badge tone="warning">{ __( 'None left', 'orillacart' ) }</Badge>
	) : (
		<>{ MODES[ mode ] ?? mode }</>
	);
}
