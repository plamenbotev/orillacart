import { Button, Notice } from '@wordpress/components';
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { useLeaveGuard } from '../shared/useLeaveGuard';
import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { useConfirm } from '../shared/useConfirm';
import { FilterModal } from './FilterModal';
import {
	deleteFilter,
	fetchAttributeNames,
	fetchFilters,
	filterKeys,
	type SearchFilter,
} from './filters';
import { EmptyState, notify, Section, Skeleton } from '../shared/ui';

const NO_NAMES: string[] = [];

/**
 * In the shop's order, as the storefront lists them.
 * @param filters
 */
const ordered = ( filters: SearchFilter[] ): SearchFilter[] =>
	[ ...filters ].sort(
		( a, b ) => a.position - b.position || a.label.localeCompare( b.label )
	);

/**
 * The filters shoppers see on the shop page, beside brand, price and stock. Attributes belong to one product
 * or one attribute set, so a filter names the attributes it covers; their options are matched by name. Each is
 * edited in a dialog and saved there.
 */
export function FiltersSection() {
	const [ error, setError ] = useState< string | null >( null );
	const fail = ( reason: unknown ) => setError( errorMessage( reason ) );
	const loaded = useServer( filterKeys.filters, fetchFilters, {
		onError: fail,
	} ).data;
	const filters = loaded === undefined ? null : ordered( loaded );
	const names =
		useServer( filterKeys.attributeNames, fetchAttributeNames, {
			onError: fail,
		} ).data ?? NO_NAMES;
	const setFilters = ( next: SearchFilter[] ) =>
		remember( filterKeys.filters, next );
	/** The filter being edited, null for a new one; undefined when the dialog is closed. */
	const [ editing, setEditingNow ] = useState< SearchFilter | null >();
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setEditing = ( next: Parameters< typeof setEditingNow >[ 0 ] ) =>
		next !== editing && guard( () => setEditingNow( next ) );
	const [ confirmation, confirm ] = useConfirm();

	return (
		<Section
			title={ __( 'Shop filters', 'orillacart' ) }
			description={ createInterpolateElement(
				/* translators: <a>: a link to the categories */
				__(
					'Shoppers narrow the shop page by these, with how many products each choice leaves. A filter shows only where the products in view have values for it. Every category offers these, in this order, unless it chooses its own on its edit screen: <a>Products → Categories</a>.',
					'orillacart'
				),
				{
					a: (
						<Button
							variant="link"
							href="edit-tags.php?taxonomy=orillacart_category&post_type=orillacart_product"
						/>
					),
				}
			) }
			action={
				<Button
					variant="secondary"
					disabled={ filters === null }
					onClick={ () => setEditing( null ) }
				>
					{ __( 'Add filter', 'orillacart' ) }
				</Button>
			}
		>
			{ confirmation }
			{ leaving }
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			{ filters === null && error === null && (
				<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
			) }
			{ filters !== null && filters.length === 0 && (
				<EmptyState
					title={ __( 'No filters yet', 'orillacart' ) }
					description={ __(
						'Shoppers can narrow by brand, price and stock. Add a filter over an attribute, such as size or colour.',
						'orillacart'
					) }
				/>
			) }
			{ filters !== null && filters.length > 0 && (
				<table className="oc-table orillacart-filters">
					<thead>
						<tr>
							<th>{ __( 'Filter', 'orillacart' ) }</th>
							<th>
								{ __( 'Attributes it covers', 'orillacart' ) }
							</th>
							<th className="num">
								{ __( 'Order', 'orillacart' ) }
							</th>
							<th>
								<span className="screen-reader-text">
									{ __( 'Actions', 'orillacart' ) }
								</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ filters.map( ( filter ) => (
							<tr key={ filter.id }>
								<td>
									<strong>{ filter.label }</strong>
									<br />
									<code>{ `f[${ filter.key }]` }</code>
								</td>
								<td>{ filter.attributes.join( ', ' ) }</td>
								<td className="num">{ filter.position }</td>
								<td className="orillacart-filters__actions">
									<Button
										variant="link"
										onClick={ () => setEditing( filter ) }
									>
										{ __( 'Edit', 'orillacart' ) }
									</Button>
									<Button
										variant="link"
										isDestructive
										onClick={ () =>
											confirm(
												sprintf(
													/* translators: %s: filter label */
													__(
														'Remove the %s filter? Links that use it show every product again.',
														'orillacart'
													),
													filter.label
												),
												async () => {
													try {
														await deleteFilter(
															filter.id
														);
														remember<
															SearchFilter[]
														>(
															filterKeys.filters,
															( list ) =>
																list?.filter(
																	(
																		current
																	) =>
																		current.id !==
																		filter.id
																)
														);
													} catch ( reason ) {
														fail( reason );
													}
												},
												__( 'Remove', 'orillacart' )
											)
										}
									>
										{ __( 'Remove', 'orillacart' ) }
									</Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
			{ editing !== undefined && filters !== null && (
				<Guarded>
					<FilterModal
						filter={ editing }
						names={ names }
						nextPosition={
							filters.reduce(
								( highest, filter ) =>
									Math.max( highest, filter.position ),
								0
							) + 1
						}
						onClose={ () => setEditing( undefined ) }
						onSaved={ ( saved ) => {
							setFilters(
								ordered( [
									...filters.filter(
										( current ) => current.id !== saved.id
									),
									saved,
								] )
							);
							setEditingNow( undefined );
							notify(
								editing === null
									? __( 'Filter added.', 'orillacart' )
									: __( 'Filter saved.', 'orillacart' )
							);
						} }
					/>
				</Guarded>
			) }
		</Section>
	);
}
