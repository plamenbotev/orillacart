import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Flex,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import {
	fetchTerms,
	ProductTokens,
	TermTokens,
	type Named,
} from '../shared/CatalogTokens';
import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { useForm } from '../shared/useForm';
import {
	deleteForm,
	fetchForms,
	saveForm,
	type FormInput,
	type Placement,
	type ShopForm,
} from './api';
import { draftsOf, FieldsEditor, type FieldDraft } from './FieldsEditor';
import { Page, Skeleton } from '../shared/ui';
import { termsKey } from '../shared/catalogChoices';

type Message = { status: 'success' | 'error'; text: string } | null;

const NEW = 'new';
const FORMS = [ 'forms' ];
const CATEGORIES = termsKey( 'orillacart_category' );
const NO_CATEGORIES: Named[] = [];

const PLACES: Record< Placement, string > = {
	product: __( 'Product page', 'orillacart' ),
	checkout: __( 'Checkout', 'orillacart' ),
};

/**
 * The Shop → Forms screen: questions asked on the product page, answered for the item bought (an engraving, a
 * logo to print), or at checkout, answered for the order.
 */
export function FormsScreen() {
	const [ selected, setSelectedNow ] = useState< number | typeof NEW | null >(
		null
	);
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setSelected = ( next: number | typeof NEW | null ) =>
		next !== selected && guard( () => setSelectedNow( next ) );
	const [ message, setMessage ] = useState< Message >( null );

	const fail = ( error: unknown ) => {
		setMessage( { status: 'error', text: errorMessage( error ) } );
	};

	const forms =
		useServer( FORMS, fetchForms, { onError: fail } ).data ?? null;
	const setForms = ( next: ShopForm[] ) => remember( FORMS, next );
	const categories =
		useServer( CATEGORIES, () => fetchTerms( 'orillacart_category' ), {
			onError: fail,
		} ).data ?? NO_CATEGORIES;

	const notice = message !== null && (
		<Notice status={ message.status } onRemove={ () => setMessage( null ) }>
			{ message.text }
		</Notice>
	);

	if ( forms === null ) {
		return (
			<Page title={ __( 'Forms', 'orillacart' ) }>
				{ notice || (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				) }
			</Page>
		);
	}

	const form = forms.find( ( candidate ) => candidate.id === selected );
	const forWhom = ( candidate: ShopForm ) => {
		if ( candidate.scope === 'categories' ) {
			return candidate.category_ids
				.map(
					( id ) =>
						categories.find( ( term ) => term.id === id )?.name ??
						`#${ id }`
				)
				.join( ', ' );
		}
		if ( candidate.scope === 'products' ) {
			return sprintf(
				/* translators: %d: how many products */
				_n(
					'%d product',
					'%d products',
					candidate.product_ids.length,
					'orillacart'
				),
				candidate.product_ids.length
			);
		}
		return __( 'All products', 'orillacart' );
	};

	return (
		<Page
			title={ __( 'Forms', 'orillacart' ) }
			description={ __(
				'Questions for shoppers. On the product page, the answers go with the item bought and can add to its price: an engraving, a name to print, a logo. At checkout, they go with the order: a purchase order number, a delivery note.',
				'orillacart'
			) }
		>
			{ leaving }
			{ notice }
			<Card className="orillacart-card">
				<CardBody>
					{ forms.length === 0 ? (
						<p>{ __( 'No forms yet.', 'orillacart' ) }</p>
					) : (
						<table className="oc-table">
							<thead>
								<tr>
									<th>{ __( 'Name', 'orillacart' ) }</th>
									<th>{ __( 'Asked on', 'orillacart' ) }</th>
									<th>{ __( 'For', 'orillacart' ) }</th>
									<th>{ __( 'Questions', 'orillacart' ) }</th>
									<th>{ __( 'State', 'orillacart' ) }</th>
									<th>
										<span className="screen-reader-text">
											{ __( 'Actions', 'orillacart' ) }
										</span>
									</th>
								</tr>
							</thead>
							<tbody>
								{ forms.map( ( candidate ) => (
									<tr key={ candidate.id }>
										<td>{ candidate.name }</td>
										<td>
											{ PLACES[ candidate.placement ] }
										</td>
										<td>{ forWhom( candidate ) }</td>
										<td>{ candidate.fields.length }</td>
										<td>
											{ candidate.active
												? __( 'On', 'orillacart' )
												: __( 'Off', 'orillacart' ) }
										</td>
										<td>
											<Button
												variant="secondary"
												size="small"
												onClick={ () =>
													setSelected( candidate.id )
												}
											>
												{ __( 'Edit', 'orillacart' ) }
											</Button>
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					) }
					<p>
						<Button
							variant="primary"
							onClick={ () => setSelected( NEW ) }
						>
							{ __( 'Add form', 'orillacart' ) }
						</Button>
					</p>
				</CardBody>
			</Card>
			{ ( form !== undefined || selected === NEW ) && (
				<Guarded>
					<FormCard
						key={ form?.id ?? NEW }
						form={ form ?? null }
						categories={ categories }
						onSaved={ ( saved ) => {
							setForms(
								[
									...forms.filter(
										( candidate ) =>
											candidate.id !== saved.id
									),
									saved,
								].sort(
									( a, b ) =>
										a.position - b.position || a.id - b.id
								)
							);
							setSelectedNow( saved.id );
							setMessage( {
								status: 'success',
								text: __( 'Form saved.', 'orillacart' ),
							} );
						} }
						onDeleted={ ( id ) => {
							setForms(
								forms.filter(
									( candidate ) => candidate.id !== id
								)
							);
							setSelectedNow( null );
							setMessage( {
								status: 'success',
								text: __( 'Form deleted.', 'orillacart' ),
							} );
						} }
						onClose={ () => setSelected( null ) }
						onError={ fail }
					/>
				</Guarded>
			) }
		</Page>
	);
}

interface FormCardProps {
	/** Null for a form not created yet. */
	form: ShopForm | null;
	categories: Named[];
	onSaved: ( form: ShopForm ) => void;
	onDeleted: ( id: number ) => void;
	onClose: () => void;
	onError: ( error: unknown ) => void;
}

type CardDraft = Omit< FormInput, 'fields' > & { fields: FieldDraft[] };

/**
 * A form as its card edits it; an empty one for a form not created yet.
 *
 * @param form The form as saved.
 */
const cardOf = ( form: ShopForm | null ): CardDraft => ( {
	name: form?.name ?? '',
	placement: form?.placement ?? 'product',
	active: form?.active ?? true,
	position: form?.position ?? 0,
	scope: form?.scope ?? 'all',
	category_ids: form?.category_ids ?? [],
	product_ids: form?.product_ids ?? [],
	fields: draftsOf( form?.fields ?? [] ),
} );

function FormCard( {
	form,
	categories,
	onSaved,
	onDeleted,
	onClose,
	onError,
}: FormCardProps ) {
	// The form and its questions as they are edited: guarded until saved, and what is typed during a save stays.
	const card = useForm( cardOf( form ), { onError } );
	const { draft, busy: saving } = card;
	const fields = draft.fields;
	const [ confirming, setConfirming ] = useState( false );
	const set = ( changes: Partial< CardDraft > ) =>
		card.set( ( current ) => ( { ...current, ...changes } ) );

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		void card
			.save(
				( sent ) =>
					saveForm( form?.id ?? null, {
						...sent,
						fields: sent.fields.map( ( field ) => field.field ),
					} ),
				{ form: ( saved ) => cardOf( saved ) }
			)
			.then( ( saved ) => {
				if ( saved !== undefined ) {
					onSaved( saved );
				}
			} );
	};

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ form?.name ?? __( 'New form', 'orillacart' ) }</h2>
				{ form !== null &&
					( confirming ? (
						<Flex justify="flex-end" expanded={ false }>
							<Button
								variant="primary"
								isDestructive
								onClick={ () =>
									deleteForm( form.id )
										.then( () => onDeleted( form.id ) )
										.catch( onError )
								}
							>
								{ __( 'Delete the form', 'orillacart' ) }
							</Button>
							<Button
								variant="tertiary"
								onClick={ () => setConfirming( false ) }
							>
								{ __( 'Keep it', 'orillacart' ) }
							</Button>
						</Flex>
					) : (
						<Button
							variant="tertiary"
							isDestructive
							onClick={ () => setConfirming( true ) }
						>
							{ __( 'Delete', 'orillacart' ) }
						</Button>
					) ) }
			</CardHeader>
			<CardBody>
				<form onSubmit={ submit }>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Name', 'orillacart' ) }
						help={ __(
							'For you; shoppers see the questions.',
							'orillacart'
						) }
						value={ draft.name }
						maxLength={ 100 }
						required
						onChange={ ( name ) => set( { name } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Asked on', 'orillacart' ) }
						value={ draft.placement }
						disabled={ form !== null }
						help={
							form !== null
								? __(
										'A form stays where it is asked.',
										'orillacart'
									)
								: undefined
						}
						options={ [
							{
								value: 'product',
								label: __(
									'The product page: answers go with the item',
									'orillacart'
								),
							},
							{
								value: 'checkout',
								label: __(
									'Checkout: answers go with the order',
									'orillacart'
								),
							},
						] }
						onChange={ ( placement ) => set( { placement } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'For', 'orillacart' ) }
						value={ draft.scope }
						help={
							draft.placement === 'checkout'
								? __(
										'Asked when the cart holds one of these products.',
										'orillacart'
									)
								: undefined
						}
						options={ [
							{
								value: 'all',
								label: __( 'All products', 'orillacart' ),
							},
							{
								value: 'categories',
								label: __(
									'Products in some categories',
									'orillacart'
								),
							},
							{
								value: 'products',
								label: __( 'Some products', 'orillacart' ),
							},
						] }
						onChange={ ( scope ) => set( { scope } ) }
					/>
					{ draft.scope === 'categories' && (
						<TermTokens
							label={ __( 'Categories', 'orillacart' ) }
							help={ __(
								'Their subcategories too.',
								'orillacart'
							) }
							terms={ categories }
							ids={ draft.category_ids }
							onChange={ ( ids ) => set( { category_ids: ids } ) }
						/>
					) }
					{ draft.scope === 'products' && (
						<ProductTokens
							label={ __( 'Products', 'orillacart' ) }
							ids={ draft.product_ids }
							onChange={ ( ids ) => set( { product_ids: ids } ) }
							onError={ onError }
						/>
					) }
					<TextControl
						__next40pxDefaultSize
						type="number"
						label={ __( 'Order', 'orillacart' ) }
						help={ __(
							'Forms with lower numbers are asked first.',
							'orillacart'
						) }
						value={ String( draft.position ) }
						onChange={ ( position ) =>
							set( { position: Number( position ) || 0 } )
						}
					/>
					<ToggleControl
						label={ __( 'Asked', 'orillacart' ) }
						checked={ draft.active }
						onChange={ ( active ) => set( { active } ) }
					/>
					<h3>{ __( 'Questions', 'orillacart' ) }</h3>
					<FieldsEditor
						placement={ draft.placement }
						drafts={ fields }
						onChange={ ( changed ) => set( { fields: changed } ) }
					/>
					<Flex justify="flex-start" style={ { marginTop: 16 } }>
						<Button
							variant="primary"
							type="submit"
							isBusy={ saving }
							disabled={ saving }
						>
							{ __( 'Save form', 'orillacart' ) }
						</Button>
						<Button variant="tertiary" onClick={ onClose }>
							{ __( 'Close', 'orillacart' ) }
						</Button>
					</Flex>
				</form>
			</CardBody>
		</Card>
	);
}
