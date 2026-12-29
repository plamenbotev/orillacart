import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	ComboboxControl,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { type Customer, fetchCustomers } from '../customers/api';
import { type Address, EMPTY_ADDRESS } from '../shared/address';
import { AddressFields } from '../shared/AddressFields';
import { errorMessage } from '../shared/api';
import {
	createOrder,
	orderKeys,
	type OrderQuote,
	type QuoteQuery,
	quoteOrder,
} from './api';
import { type ItemRow, ItemRows } from './ItemRows';
import { money } from '../shared/money';
import { useSearch, useServer, useSettled } from '../shared/query';
import { useForm } from '../shared/useForm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { Page } from '../shared/ui';

interface NewOrderProps {
	onCreated: ( id: number ) => void;
	onBack: () => void;
}

/** What the shop enters for the order. */
interface Draft {
	customerId: number | null;
	email: string;
	billing: Address;
	shipping: Address | null;
	rows: ItemRow[];
	shippingOption: string | null;
	payment: string;
	paid: boolean;
	emailCustomer: boolean;
	test: boolean;
	pickupPoint: string;
	note: string;
	vatNumber: string;
}

const EMPTY: Draft = {
	customerId: null,
	email: '',
	billing: EMPTY_ADDRESS,
	shipping: null,
	rows: [],
	shippingOption: null,
	payment: '',
	paid: false,
	emailCustomer: false,
	test: false,
	pickupPoint: '',
	note: '',
	vatNumber: '',
};

/**
 * The shop takes an order itself, as on the phone: for a customer's account or a guest, priced as checkout
 * prices it while the items and addresses are entered. Leaving with something entered asks first.
 *
 * @param props           What to do when the order is created, or when the shop goes back.
 * @param props.onCreated Receives the new order's number.
 * @param props.onBack    Goes back to the list.
 */
export function NewOrder( { onCreated, onBack }: NewOrderProps ) {
	const [ error, setError ] = useState< string | null >( null );
	const [ leaving, guard, , scope ] = useLeaveGuard();
	const form = useForm( EMPTY, {
		onError: ( reason ) => setError( errorMessage( reason ) ),
		scope,
	} );
	const { draft, edit } = form;
	const {
		customerId,
		email,
		billing,
		shipping,
		rows,
		shippingOption,
		payment,
		paid,
		emailCustomer,
		test,
		pickupPoint,
		note,
	} = draft;
	const vat = draft.vatNumber.trim() === '' ? null : draft.vatNumber.trim();
	const [ search, setSearch ] = useState( '' );
	// Only the answer for the words typed last shows.
	const customers: Customer[] =
		useSearch(
			orderKeys.customerSearch,
			search,
			( words ) =>
				fetchCustomers( {
					search: words || undefined,
					page: 1,
					per_page: 20,
				} ),
			{ delay: 250 }
		).data?.customers ?? [];

	const items = rows.map( ( row ) => row.item );
	const shipsTo = shipping ?? billing;
	const asked: QuoteQuery = {
		items,
		billing_country: billing.country || null,
		billing_state: billing.state,
		billing_postcode: billing.postcode || null,
		shipping_country: shipsTo.country || null,
		shipping_state: shipsTo.state,
		shipping_postcode: shipsTo.postcode || null,
		shipping_city: shipsTo.city || null,
		shipping_option: shippingOption,
		customer_id: customerId,
		email: email || null,
		payment: payment === '' ? null : payment,
		vat_number: vat,
	};
	// Priced once the inputs have been still a moment; only the quote of the latest inputs is used: an older one
	// arriving late would price other items.
	const settled = useSettled( JSON.stringify( asked ), 300 );
	const quoted = useServer(
		orderKeys.quote( settled ),
		() => quoteOrder( JSON.parse( settled ) as QuoteQuery ),
		{ enabled: items.length > 0, keepPrevious: true }
	);
	const quote: OrderQuote | null =
		items.length === 0 ? null : ( quoted.data ?? null );
	const quoteError =
		items.length > 0 && quoted.error !== null
			? errorMessage( quoted.error )
			: null;

	const chooseCustomer = ( id: number | null ) => {
		const customer = customers.find( ( found ) => found.id === id );
		form.set( ( current ) =>
			customer === undefined
				? { ...current, customerId: id }
				: {
						...current,
						customerId: id,
						email: customer.email,
						billing: customer.billing ?? EMPTY_ADDRESS,
						shipping: customer.shipping_address,
					}
		);
	};

	const create = () => {
		setError( null );
		void form
			.save(
				( sent ) =>
					createOrder( {
						email: sent.email,
						billing: sent.billing,
						shipping_address: sent.shipping,
						items: sent.rows.map( ( row ) => row.item ),
						customer_id: sent.customerId,
						shipping_option: quote?.needs_shipping
							? quote.shipping_option
							: null,
						payment: sent.payment === '' ? null : sent.payment,
						paid: sent.paid,
						note: sent.note,
						// A test order emails no one, whatever was ticked before.
						email_customer: sent.emailCustomer && ! sent.test,
						pickup_point:
							( quote?.pickup_points.length ?? 0 ) > 0 &&
							sent.pickupPoint !== ''
								? sent.pickupPoint
								: null,
						vat_number:
							sent.vatNumber.trim() === ''
								? null
								: sent.vatNumber.trim(),
						test: sent.test,
					} ),
				// Created: what was entered is saved, and leaving asks nothing.
				{ form: ( _order, sent ) => sent }
			)
			.then( ( order ) => {
				if ( order !== undefined ) {
					onCreated( order.number );
				}
			} );
	};
	const shownError = error ?? quoteError;

	return (
		<Page
			title={ __( 'New order', 'orillacart' ) }
			back={ {
				label: __( 'All orders', 'orillacart' ),
				onClick: () => guard( onBack ),
			} }
		>
			{ leaving }
			{ shownError !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ shownError }
				</Notice>
			) }
			<Card className="orillacart-card">
				<CardHeader>
					<h2>{ __( 'Customer', 'orillacart' ) }</h2>
				</CardHeader>
				<CardBody>
					<ComboboxControl
						__next40pxDefaultSize
						label={ __( 'Account', 'orillacart' ) }
						help={ __(
							'Empty for a guest’s order. Choosing an account fills in its email and addresses.',
							'orillacart'
						) }
						value={
							customerId === null ? null : String( customerId )
						}
						options={ customers.map( ( customer ) => ( {
							label: `${ customer.first_name } ${ customer.last_name } <${ customer.email }>`.trim(),
							value: String( customer.id ),
						} ) ) }
						onFilterValueChange={ setSearch }
						onChange={ ( value ) =>
							chooseCustomer( value ? Number( value ) : null )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						type="email"
						label={ __( 'Email', 'orillacart' ) }
						value={ email }
						onChange={ ( value ) => edit( 'email', value ) }
					/>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'VAT number', 'orillacart' ) }
						help={ __(
							'A business’s, for the reverse charge within the EU. Empty for none.',
							'orillacart'
						) }
						maxLength={ 20 }
						value={ draft.vatNumber }
						onChange={ ( value ) => edit( 'vatNumber', value ) }
					/>
					<h3>{ __( 'Billing address', 'orillacart' ) }</h3>
					<AddressFields
						address={ billing }
						onChange={ ( value ) => edit( 'billing', value ) }
					/>
					<CheckboxControl
						label={ __(
							'Ship to a different address',
							'orillacart'
						) }
						checked={ shipping !== null }
						onChange={ ( checked ) =>
							edit( 'shipping', checked ? EMPTY_ADDRESS : null )
						}
					/>
					{ shipping !== null && (
						<>
							<h3>{ __( 'Shipping address', 'orillacart' ) }</h3>
							<AddressFields
								address={ shipping }
								onChange={ ( value ) =>
									edit( 'shipping', value )
								}
							/>
						</>
					) }
				</CardBody>
			</Card>
			<Card className="orillacart-card">
				<CardHeader>
					<h2>{ __( 'Items', 'orillacart' ) }</h2>
				</CardHeader>
				<CardBody>
					<ItemRows
						rows={ rows }
						onChange={ ( value ) => edit( 'rows', value ) }
					/>
				</CardBody>
			</Card>
			{ quote !== null && (
				<Card className="orillacart-card">
					<CardHeader>
						<h2>{ __( 'Shipping and payment', 'orillacart' ) }</h2>
					</CardHeader>
					<CardBody>
						{ quote.needs_shipping &&
							( quote.shipping_options.length === 0 ? (
								<p>
									{ __(
										'No rate ships these items to this address.',
										'orillacart'
									) }
								</p>
							) : (
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Ships by', 'orillacart' ) }
									value={ quote.shipping_option ?? '' }
									options={ quote.shipping_options.map(
										( rate ) => ( {
											label: `${ rate.carrier }: ${ rate.name } (${ money( rate.total, quote.currency ) })`,
											value: rate.id,
										} )
									) }
									onChange={ ( value ) =>
										edit( 'shippingOption', value )
									}
								/>
							) ) }
						{ quote.pickup_points.length > 0 && (
							<SelectControl
								__next40pxDefaultSize
								label={ __( 'Pickup point', 'orillacart' ) }
								value={ pickupPoint }
								options={ [
									{
										label: __( '— Choose —', 'orillacart' ),
										value: '',
									},
									...quote.pickup_points.map( ( point ) => ( {
										label: `${ point.name }, ${ point.address }`,
										value: point.id,
									} ) ),
								] }
								onChange={ ( value ) =>
									edit( 'pickupPoint', value )
								}
							/>
						) }
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Payment method', 'orillacart' ) }
							value={ payment }
							options={ [
								{
									label: __( 'None', 'orillacart' ),
									value: '',
								},
								...quote.payment_options.map( ( option ) => ( {
									label: option.name,
									value: option.gateway,
								} ) ),
							] }
							onChange={ ( value ) => edit( 'payment', value ) }
						/>
						<CheckboxControl
							label={ __( 'Already paid', 'orillacart' ) }
							help={ __(
								'A paid order starts processing; otherwise it waits on hold for the payment.',
								'orillacart'
							) }
							checked={ paid }
							onChange={ ( value ) => edit( 'paid', value ) }
						/>
						<CheckboxControl
							label={ __( 'A test order', 'orillacart' ) }
							help={ __(
								'To try the shop out: it sends no email, takes no invoice number and is left out of the reports. It cannot be made a real order later. Test orders are removed together, under System → Status.',
								'orillacart'
							) }
							checked={ test }
							onChange={ ( value ) => edit( 'test', value ) }
						/>
						{ ! test && (
							<CheckboxControl
								label={ __(
									'Email the customer',
									'orillacart'
								) }
								help={ __(
									'They get the order received or confirmed email, as after checkout. You can also send it later from the order.',
									'orillacart'
								) }
								checked={ emailCustomer }
								onChange={ ( value ) =>
									edit( 'emailCustomer', value )
								}
							/>
						) }
						<TextareaControl
							label={ __(
								'Note from the customer',
								'orillacart'
							) }
							value={ note }
							onChange={ ( value ) => edit( 'note', value ) }
						/>
						<p>
							{ sprintf(
								/* translators: 1: items, 2: their tax, 3: shipping with its tax, 4: total */
								__(
									'Items %1$s, their tax %2$s, shipping %3$s with its tax. Total %4$s.',
									'orillacart'
								),
								money( quote.subtotal, quote.currency ),
								money( quote.items_tax, quote.currency ),
								money(
									String(
										Number( quote.shipping ) +
											Number( quote.shipping_tax )
									),
									quote.currency
								),
								money( quote.total, quote.currency )
							) }
						</p>
						{ quote.fees.map( ( fee ) => (
							<p key={ fee.label }>
								{ sprintf(
									/* translators: 1: what the fee is for, 2: its amount */
									__( '%1$s: %2$s.', 'orillacart' ),
									fee.label,
									money( fee.amount, quote.currency )
								) }
							</p>
						) ) }
						{ quote.reverse_charge === true && (
							<p>
								{ __(
									'Reverse charge: the customer accounts for the VAT, which the order does not charge.',
									'orillacart'
								) }
							</p>
						) }
						{ vat !== null &&
							! quote.reverse_charge &&
							( quote.vat_message ?? '' ) !== '' && (
								<Notice
									status="warning"
									isDismissible={ false }
								>
									{ quote.vat_message }
								</Notice>
							) }
						{ quote.discounts.map( ( discount ) => (
							<p key={ discount.code }>
								{ sprintf(
									/* translators: 1: what the discount is, 2: how much it takes off */
									__( '%1$s: %2$s off.', 'orillacart' ),
									discount.description,
									money( discount.amount, quote.currency )
								) }
							</p>
						) ) }
						<Button
							variant="primary"
							isBusy={ form.busy }
							disabled={ form.busy || email === '' }
							onClick={ create }
						>
							{ __( 'Create the order', 'orillacart' ) }
						</Button>
					</CardBody>
				</Card>
			) }
		</Page>
	);
}
