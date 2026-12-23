import {
	Button,
	CheckboxControl,
	Flex,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { useUnsavedChanges } from '../shared/useUnsavedChanges';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { useIntent } from '../shared/useIntent';
import { type Address, EMPTY_ADDRESS } from '../shared/address';
import { AddressFields } from '../shared/AddressFields';
import {
	adjustStoreCredit,
	fetchStoreCredit,
	giftCardKeys,
} from '../gift-cards/api';
import { AdjustForm, BalanceEntries } from '../balances/BalanceCard';
import { useConfirm } from '../shared/useConfirm';
import { money } from '../shared/money';
import {
	addNote,
	type Customer,
	type CustomerGroup,
	type CustomerNote,
	customerKeys,
	fetchNotes,
	removeAddress,
	removeNote,
	type SavedAddress,
	saveAddress,
	setCustomerGroups,
} from './api';
import { CustomerOrders } from './CustomerOrders';
import { TaxExemptions } from './TaxExemptions';
import { shopDateTime, shopDate } from '../shared/dates';
import { Badge, Columns, Section } from '../shared/ui';
import { ExtensionFieldsSection } from '../shared/ExtensionFields';
import { may } from '../shared/rights';

interface CustomerCardProps {
	groups: CustomerGroup[];
	customer: Customer;
	onSaved: ( customer: Customer ) => void;
	onError: ( error: unknown ) => void;
}

/**
 * One customer: what they ordered and are worth to the shop, its notes about them, their store credit and tax
 * exemptions, their groups and their address book.
 * @param props
 * @param props.groups
 * @param props.customer
 * @param props.onSaved
 * @param props.onError
 */
export function CustomerCard( {
	groups,
	customer,
	onSaved,
	onError,
}: CustomerCardProps ) {
	// What the owner ticked, sent whole, one request after another: a quick second tick is not undone by the first.
	const [ member, change ] = useIntent(
		customer.group_ids,
		( ids ) =>
			setCustomerGroups( customer.id, ids ).then(
				( saved ) => saved.group_ids
			),
		{
			onSaved: ( ids ) =>
				remember< Customer >(
					customerKeys.record( customer.id ),
					( shown ) => shown && { ...shown, group_ids: ids }
				),
			onError,
		}
	);

	return (
		<Columns
			side={
				<>
					<Section title={ __( 'Customer', 'orillacart' ) }>
						<p className="oc-section__description">
							<a href={ `mailto:${ customer.email }` }>
								{ customer.email }
							</a>
							{ customer.test && (
								<>
									{ ' ' }
									<Badge tone="neutral">
										{ __( 'Test customer', 'orillacart' ) }
									</Badge>
								</>
							) }
						</p>
						<Value customer={ customer } />
						{ groups.length > 0 && (
							<>
								<h3>
									{ __( 'Customer groups', 'orillacart' ) }
								</h3>
								{ groups.map( ( group ) => (
									<CheckboxControl
										key={ group.id }
										label={ group.name }
										checked={ member.includes( group.id ) }
										onChange={ ( on ) =>
											change( ( ids ) =>
												on
													? [ ...ids, group.id ]
													: ids.filter(
															( id ) =>
																id !== group.id
														)
											)
										}
									/>
								) ) }
							</>
						) }
					</Section>
					<Section title={ __( 'Addresses', 'orillacart' ) }>
						<AddressBook
							customer={ customer }
							onSaved={ onSaved }
							onError={ onError }
						/>
					</Section>
				</>
			}
		>
			{ may( 'orillacart_view_orders' ) && (
				<CustomerOrders
					customerId={ customer.id }
					onError={ onError }
				/>
			) }
			<Section title={ __( 'Notes', 'orillacart' ) }>
				<Notes customer={ customer } onError={ onError } />
			</Section>
			<StoreCredit customer={ customer } onError={ onError } />
			<TaxExemptions customerId={ customer.id } onError={ onError } />
			<ExtensionFieldsSection
				kind="customers"
				id={ customer.id }
				values={ customer.extensions }
				onError={ onError }
			/>
		</Columns>
	);
}

/**
 * What the customer has to spend in the shop, and every change of it; the shop adds to it or takes off it.
 * @param props
 * @param props.customer
 * @param props.onError
 */
function StoreCredit( {
	customer,
	onError,
}: Pick< CustomerCardProps, 'customer' | 'onError' > ) {
	const key = giftCardKeys.storeCredit( customer.id );
	const credit =
		useServer( key, () => fetchStoreCredit( customer.id ), { onError } )
			.data ?? null;
	const [ changing, setChanging ] = useState( false );
	if ( credit === null ) {
		return null;
	}
	return (
		<Section
			title={ sprintf(
				/* translators: %s: an amount of money */
				__( 'Store credit: %s', 'orillacart' ),
				money( credit.card.balance, credit.card.currency )
			) }
			description={ __(
				'The customer pays with it at checkout, logged in. Refunds can go to it.',
				'orillacart'
			) }
			action={
				may( 'orillacart_refunds' ) && (
					<Button
						variant="tertiary"
						size="compact"
						aria-expanded={ changing }
						onClick={ () => setChanging( ! changing ) }
					>
						{ changing
							? __( 'Cancel', 'orillacart' )
							: __( 'Add or take off', 'orillacart' ) }
					</Button>
				)
			}
		>
			{ changing && (
				<AdjustForm
					onAdjust={ ( change ) =>
						adjustStoreCredit( customer.id, change )
							.then( ( adjusted ) => {
								remember( key, adjusted );
								setChanging( false );
							} )
							.catch( ( failure: unknown ) => {
								onError( failure );
								throw failure;
							} )
					}
				/>
			) }
			<BalanceEntries detail={ credit } />
		</Section>
	);
}

const NO_NOTES: CustomerNote[] = [];

function day( at: string | null ): string {
	return at === null ? '—' : shopDate( at );
}

/**
 * The customer's lifetime value: what they paid less what went back, over how many paid orders.
 * @param props
 * @param props.customer
 */
function Value( { customer }: { customer: Customer } ) {
	const value = customer.lifetime_value;
	if ( value === null ) {
		return null;
	}
	return (
		<dl className="orillacart-facts">
			<dt>{ __( 'Spent', 'orillacart' ) }</dt>
			<dd>{ money( value.spent, value.currency ) }</dd>
			<dt>{ __( 'Paid orders', 'orillacart' ) }</dt>
			<dd>{ value.paid_orders }</dd>
			<dt>{ __( 'Average order', 'orillacart' ) }</dt>
			<dd>{ money( value.average, value.currency ) }</dd>
			<dt>{ __( 'First order', 'orillacart' ) }</dt>
			<dd>{ day( value.first_order_at ) }</dd>
			<dt>{ __( 'Last order', 'orillacart' ) }</dt>
			<dd>{ day( value.last_order_at ) }</dd>
			<dt>{ __( 'Newsletter', 'orillacart' ) }</dt>
			<dd>
				{ customer.newsletter?.subscribed
					? sprintf(
							/* translators: %s: the day they signed up */
							__( 'Subscribed since %s', 'orillacart' ),
							day( customer.newsletter.subscribed_at )
						)
					: __( 'Not subscribed', 'orillacart' ) }
			</dd>
		</dl>
	);
}

/**
 * What the shop noted about the customer, newest first; the customer never sees them.
 * @param props
 * @param props.customer
 * @param props.onError
 */
function Notes( {
	customer,
	onError,
}: Pick< CustomerCardProps, 'customer' | 'onError' > ) {
	const key = customerKeys.notes( customer.id );
	const notes =
		useServer( key, () => fetchNotes( customer.id ), { onError } ).data ??
		NO_NOTES;
	const [ text, setText ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	useUnsavedChanges( text.trim() !== '' );
	const [ confirmation, confirm ] = useConfirm();

	return (
		<>
			{ confirmation }
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Note for the shop', 'orillacart' ) }
				help={ __( 'The customer does not see it.', 'orillacart' ) }
				value={ text }
				onChange={ setText }
			/>
			<Button
				variant="secondary"
				isBusy={ busy }
				disabled={ busy || text.trim() === '' }
				onClick={ () => {
					setBusy( true );
					addNote( customer.id, text )
						.then( ( note ) => {
							remember< CustomerNote[] >( key, ( shown ) => [
								note,
								...( shown ?? [] ),
							] );
							setText( '' );
						} )
						.catch( onError )
						.finally( () => setBusy( false ) );
				} }
			>
				{ __( 'Add note', 'orillacart' ) }
			</Button>
			<ul className="orillacart-notes">
				{ notes.map( ( note ) => (
					<li key={ note.id }>
						<p>{ note.text }</p>
						<small>
							{ [ shopDateTime( note.created_at ), note.author ]
								.filter( Boolean )
								.join( ', ' ) }
						</small>{ ' ' }
						<Button
							variant="link"
							isDestructive
							onClick={ () =>
								confirm(
									__( 'Delete this note?', 'orillacart' ),
									() =>
										void removeNote( customer.id, note.id )
											.then( () =>
												remember< CustomerNote[] >(
													key,
													( shown ) =>
														shown?.filter(
															( other ) =>
																other.id !==
																note.id
														)
												)
											)
											.catch( onError )
								)
							}
						>
							{ __( 'Delete', 'orillacart' ) }
						</Button>
					</li>
				) ) }
			</ul>
		</>
	);
}

/**
 * The customer's saved addresses: checkout fills one in for billing and one for shipping, and offers the others.
 * @param props
 * @param props.customer
 * @param props.onSaved
 * @param props.onError
 */
function AddressBook( {
	customer,
	onSaved,
	onError,
}: Pick< CustomerCardProps, 'customer' | 'onSaved' | 'onError' > ) {
	// The id of the address being edited; '' for a new one.
	const [ editing, setEditing ] = useState< string | null >( null );
	const [ confirmation, confirm ] = useConfirm();
	const saved = customer.addresses ?? [];

	return (
		<>
			<p>
				{ __(
					'Checkout fills these in for the customer and saves the addresses they order with.',
					'orillacart'
				) }
			</p>
			{ confirmation }
			{ saved.length === 0 && (
				<p>{ __( 'No saved addresses.', 'orillacart' ) }</p>
			) }
			{ saved.map( ( entry ) =>
				editing === entry.id ? (
					<AddressForm
						key={ entry.id }
						saved={ entry }
						onSave={ ( address, uses ) =>
							saveAddress( customer.id, entry.id, address, uses )
								.then( ( next ) => {
									setEditing( null );
									onSaved( next );
								} )
								.catch( onError )
						}
						onCancel={ () => setEditing( null ) }
					/>
				) : (
					<Flex
						key={ entry.id }
						className="orillacart-saved-address"
						justify="space-between"
					>
						<span>
							{ oneLine( entry.address ) }{ ' ' }
							{ entry.billing && (
								<Badge tone="neutral">
									{ __( 'Billing', 'orillacart' ) }
								</Badge>
							) }{ ' ' }
							{ entry.shipping && (
								<Badge tone="neutral">
									{ __( 'Shipping', 'orillacart' ) }
								</Badge>
							) }
						</span>
						<span>
							<Button
								variant="link"
								onClick={ () => setEditing( entry.id ) }
							>
								{ __( 'Edit', 'orillacart' ) }
							</Button>{ ' ' }
							<Button
								variant="link"
								isDestructive
								onClick={ () =>
									confirm(
										__(
											'Remove this address from the customer’s address book?',
											'orillacart'
										),
										() =>
											void removeAddress(
												customer.id,
												entry.id
											)
												.then( onSaved )
												.catch( onError ),
										__( 'Remove', 'orillacart' )
									)
								}
							>
								{ __( 'Remove', 'orillacart' ) }
							</Button>
						</span>
					</Flex>
				)
			) }
			{ editing === '' ? (
				<AddressForm
					saved={ null }
					onSave={ ( address, uses ) =>
						saveAddress( customer.id, null, address, uses )
							.then( ( next ) => {
								setEditing( null );
								onSaved( next );
							} )
							.catch( onError )
					}
					onCancel={ () => setEditing( null ) }
				/>
			) : (
				<Button variant="secondary" onClick={ () => setEditing( '' ) }>
					{ __( 'Add an address', 'orillacart' ) }
				</Button>
			) }
		</>
	);
}

function AddressForm( {
	saved,
	onSave,
	onCancel,
}: {
	saved: SavedAddress | null;
	onSave: (
		address: Address,
		uses: { billing: boolean; shipping: boolean }
	) => Promise< void >;
	onCancel: () => void;
} ) {
	const form = useForm(
		{
			address: saved?.address ?? EMPTY_ADDRESS,
			billing: saved?.billing ?? false,
			shipping: saved?.shipping ?? false,
		},
		// The address book says what went wrong.
		{ onError: () => undefined }
	);
	const { draft, busy } = form;

	return (
		<div className="orillacart-saved-address">
			<AddressFields
				address={ draft.address }
				onChange={ ( address ) => form.edit( 'address', address ) }
			/>
			<CheckboxControl
				label={ __( 'Checkout uses it for billing', 'orillacart' ) }
				checked={ draft.billing }
				disabled={ saved?.billing ?? false }
				onChange={ ( on ) => form.edit( 'billing', on ) }
			/>
			<CheckboxControl
				label={ __( 'Checkout uses it for shipping', 'orillacart' ) }
				checked={ draft.shipping }
				disabled={ saved?.shipping ?? false }
				onChange={ ( on ) => form.edit( 'shipping', on ) }
			/>
			<Button
				variant="primary"
				isBusy={ busy }
				disabled={ busy }
				onClick={ () =>
					void form.save(
						( sent ) =>
							onSave( sent.address, {
								billing: sent.billing,
								shipping: sent.shipping,
							} ).then( () => sent ),
						{ form: ( sent ) => sent }
					)
				}
			>
				{ __( 'Save address', 'orillacart' ) }
			</Button>{ ' ' }
			<Button variant="tertiary" onClick={ onCancel }>
				{ __( 'Cancel', 'orillacart' ) }
			</Button>
		</div>
	);
}

function oneLine( address: Address ): string {
	return [
		`${ address.first_name } ${ address.last_name }`,
		address.street,
		`${ address.postcode } ${ address.city }`,
		address.country,
	]
		.filter( ( part ) => part.trim() !== '' )
		.join( ', ' );
}
