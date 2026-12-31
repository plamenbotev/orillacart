import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	DropdownMenu,
	Flex,
	FlexItem,
	MenuGroup,
	MenuItem,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { moreVertical } from '@wordpress/icons';

import type { Address } from '../shared/address';
import { AddressFields } from '../shared/AddressFields';
import { errorMessage } from '../shared/api';
import { orderUploadUrl } from '../shared/exports';
import { useBusy } from '../shared/useBusy';
import { useConfirm } from '../shared/useConfirm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { differs, useUnsavedChanges } from '../shared/useUnsavedChanges';
import {
	addCharge,
	adjustPrice,
	removeCharge,
	addNote,
	anonymiseOrder,
	changeContact,
	changeStatus,
	deleteOrder,
	editItems,
	EMAILS,
	fetchOrder,
	fetchOrderActions,
	keepOrder,
	orderKeys,
	reloadOrder,
	fetchPickupPoints,
	fetchInvoices,
	fetchShippingOptions,
	type Invoice,
	markHandled,
	markPaid,
	removeAdjustment,
	restockOrder,
	type EmailSent,
	type Order,
	type PickupPoint,
	type OrderAction,
	runOrderAction,
	sendEmail,
	type ShippingOption,
	type Status,
} from './api';
import { EMAIL_LABELS, STATUS_LABELS } from './labels';
import { AGENT, sourceLabel } from './source';
import { money } from '../shared/money';
import { when } from '../shared/dates';
import { AccountCard, DownloadsCard, ShipmentsCard } from './OrderCards';
import { ReturnsCard } from './ReturnsCard';
import { type ItemRow, ItemRows } from './ItemRows';
import { RefundsCard } from './RefundsCard';
import { fetchGroups, type TaxGroup } from '../tax/api';
import { useOtherLanguages } from '../shared/Translations';
import { Badge, Columns, Dot, Page, Section, Skeleton } from '../shared/ui';
import { AddressText } from '../shared/AddressText';
import { ExtensionFieldsSection } from '../shared/ExtensionFields';
import { may } from '../shared/rights';
import { MoneyControl } from '../shared/MoneyControl';
import { useForm } from '../shared/useForm';
import { useServer } from '../shared/query';

type Message = { status: 'success' | 'error'; text: string } | null;

const NO_RATES: ShippingOption[] = [];
const NO_POINTS: PickupPoint[] = [];
const NO_ACTIONS: OrderAction[] = [];

interface OrderDetailProps {
	id: number;
	onBack: () => void;
}

/**
 * Why the shop has to look at the order, such as a payment disputed after it was paid, and a way to say it did.
 * @param props
 * @param props.order
 * @param props.onHandled
 * @param props.onError
 */
function AttentionNotice( {
	order,
	onHandled,
	onError,
}: {
	order: Order;
	onHandled: ( saved: Order ) => void;
	onError: ( error: unknown ) => void;
} ) {
	const [ busy, setBusy ] = useState( false );

	return (
		<Notice status="warning" isDismissible={ false }>
			<strong>
				{ __( 'This order needs your attention.', 'orillacart' ) }
			</strong>
			<p className="orillacart-orders__attention-reason">
				{ order.attention }
			</p>
			<Button
				variant="secondary"
				isBusy={ busy }
				disabled={ busy }
				onClick={ () => {
					setBusy( true );
					markHandled( order.number )
						.then( onHandled )
						.catch( onError )
						.finally( () => setBusy( false ) );
				} }
			>
				{ __( 'Mark as handled', 'orillacart' ) }
			</Button>
		</Notice>
	);
}

/**
 * When the order was placed, how it is paid and whether it is, in a sentence or two.
 *
 * @param order The order.
 */
function whereItStands( order: Order ): string {
	const free = order.payment_name === '';
	return [
		free
			? sprintf(
					/* translators: %s: date and time */
					__( 'Placed %s, nothing to pay.', 'orillacart' ),
					when( order.placed_at )
				)
			: sprintf(
					/* translators: 1: date and time, 2: payment method */
					__( 'Placed %1$s, paying by %2$s.', 'orillacart' ),
					when( order.placed_at ),
					order.payment_name
				),
		order.paid_at === null
			? __( 'Not paid yet.', 'orillacart' )
			: sprintf(
					/* translators: %s: date and time */
					__( 'Paid %s.', 'orillacart' ),
					when( order.paid_at )
				),
		order.transaction_id === null
			? ''
			: sprintf(
					/* translators: %s: the payment provider's number of the payment */
					__( 'Transaction %s.', 'orillacart' ),
					order.transaction_id
				),
	]
		.filter( Boolean )
		.join( ' ' );
}

/**
 * One order: what was bought, by whom, its history, and what the shop can do with it next.
 *
 * @param props        The order to show and how to leave it.
 * @param props.id     The order number.
 * @param props.onBack Goes back to the list.
 */
export function OrderDetail( { id, onBack }: OrderDetailProps ) {
	const [ message, setMessage ] = useState< Message >( null );
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// The part of the order being changed: one at a time, and none as the order opens (design 88).
	const [ changing, setChanging ] = useState<
		'items' | 'charges' | 'price' | null
	>( null );
	// Closing it, or opening another part, asks about what was typed in it alone.
	const [ closing, guardChange, Changing ] = useLeaveGuard();
	const open = ( part: typeof changing ) =>
		guardChange( () => setChanging( part ) );
	const close = () => open( null );

	const fail = ( error: unknown ) =>
		setMessage( { status: 'error', text: errorMessage( error ) } );
	// The order under its record's key: a save anywhere on the page shows here, and here shows everywhere.
	const server = useServer( orderKeys.order( id ), () => fetchOrder( id ), {
		onError: fail,
	} );
	const order = server.data ?? null;
	const say = ( text: string ) => setMessage( { status: 'success', text } );
	const done = ( text: string ) => ( saved: Order ) => {
		keepOrder( saved );
		say( text );
	};

	const back = {
		label: __( 'All orders', 'orillacart' ),
		onClick: () => guard( onBack ),
	};
	const notice = message !== null && (
		<Notice status={ message.status } onRemove={ () => setMessage( null ) }>
			{ message.text }
		</Notice>
	);

	if ( order === null ) {
		return (
			<Page title={ __( 'Order', 'orillacart' ) } back={ back }>
				{ message !== null ? (
					notice
				) : (
					<Skeleton
						lines={ 4 }
						widths={ [ '50%', '90%', '70%', '30%' ] }
					/>
				) }
			</Page>
		);
	}

	const reload = () => void reloadOrder( order.number );
	// Its items and prices can change while it waits for its payment.
	const changeable = order.status === 'on_hold' && may( 'orillacart_orders' );

	return (
		<Page
			title={ sprintf(
				/* translators: 1: order number, 2: status */
				__( 'Order #%1$d — %2$s', 'orillacart' ),
				order.number,
				STATUS_LABELS[ order.status ]
			) }
			description={
				<>
					{ order.test && (
						<>
							<Badge tone="neutral">
								{ __( 'Test order', 'orillacart' ) }
							</Badge>{ ' ' }
						</>
					) }
					{ whereItStands( order ) }
				</>
			}
			back={ back }
			sticky
			actions={
				may( 'orillacart_orders' ) && (
					<HeaderActions
						order={ order }
						unpaid={ order.unpaid && may( 'orillacart_refunds' ) }
						onSaved={ done }
						onErased={ ( text ) => {
							say( text );
							void reloadOrder( order.number );
						} }
						onDeleted={ onBack }
						onError={ fail }
					/>
				)
			}
		>
			{ leaving }
			{ closing }
			<Guarded>
				{ notice }
				{ order.attention !== null && (
					<AttentionNotice
						order={ order }
						onHandled={ done(
							__(
								'The order is marked as handled.',
								'orillacart'
							)
						) }
						onError={ fail }
					/>
				) }
				<Columns
					side={
						<>
							<ContactCard
								key={ JSON.stringify( [
									order.email,
									order.billing,
									order.shipping_address,
									order.fields,
								] ) }
								order={ order }
								onSaved={ done(
									__(
										'The customer’s details were saved.',
										'orillacart'
									)
								) }
								onError={ fail }
							/>
							<AccountCard
								order={ order }
								onSaved={ done(
									__(
										'The order’s account was changed.',
										'orillacart'
									)
								) }
								onError={ fail }
							/>
							{ order.downloads.length > 0 && (
								<DownloadsCard
									order={ order }
									onSaved={ done(
										__(
											'The downloads were changed.',
											'orillacart'
										)
									) }
									onError={ fail }
								/>
							) }
							<EmailCard
								order={ order }
								onSent={ ( { sent, reason } ) =>
									setMessage(
										sent
											? {
													status: 'success',
													text: __(
														'The email was sent.',
														'orillacart'
													),
												}
											: {
													status: 'error',
													text:
														reason ??
														__(
															'The email could not be sent; see the site’s error log.',
															'orillacart'
														),
												}
									)
								}
								onError={ fail }
							/>
							<ActionsCard
								order={ order }
								onRan={ ( result, label ) =>
									done( result.message || label )(
										result.order
									)
								}
								onError={ fail }
							/>
						</>
					}
				>
					{ changing !== 'items' && (
						<Summary
							order={ order }
							action={
								changeable && (
									<>
										<Button
											variant="secondary"
											size="compact"
											onClick={ () => open( 'items' ) }
										>
											{ __(
												'Change the items',
												'orillacart'
											) }
										</Button>
										<Button
											variant="tertiary"
											size="compact"
											onClick={ () => open( 'charges' ) }
										>
											{ __( 'Charges', 'orillacart' ) }
										</Button>
										<Button
											variant="tertiary"
											size="compact"
											onClick={ () => open( 'price' ) }
										>
											{ __(
												'Price changes',
												'orillacart'
											) }
										</Button>
									</>
								)
							}
						/>
					) }
					<Changing>
						{ changeable && changing === 'items' && (
							<ItemsCard
								onClose={ close }
								// Seeded from the order: a fresh one, from another card or a refund, seeds it again.
								key={ JSON.stringify( [
									order.lines,
									order.shipping_option,
									order.pickup_point,
								] ) }
								order={ order }
								onSaved={ ( saved ) => {
									setChanging( null );
									done(
										__(
											'The items were changed.',
											'orillacart'
										)
									)( saved );
								} }
								onError={ fail }
							/>
						) }
						{ changeable && changing === 'charges' && (
							<ChargesCard
								onClose={ close }
								order={ order }
								onSaved={ done(
									__(
										'The charges were changed.',
										'orillacart'
									)
								) }
								onError={ fail }
							/>
						) }
						{ changeable && changing === 'price' && (
							<PriceChangesCard
								onClose={ close }
								order={ order }
								onSaved={ done(
									__( 'The price was changed.', 'orillacart' )
								) }
								onError={ fail }
							/>
						) }
					</Changing>
					{ order.lines.some( ( line ) => line.restockable > 0 ) && (
						<RestockCard
							order={ order }
							onSaved={ done(
								__(
									'The items went back in stock.',
									'orillacart'
								)
							) }
							onError={ fail }
						/>
					) }
					<InvoicesList order={ order } />
					<ReturnsCard
						order={ order }
						onChanged={ reload }
						onError={ fail }
					/>
					<RefundsCard
						// What was refunded changes when a return is refunded: the card loads its refunds again.
						key={ order.refunded_total }
						order={ order }
						onRefunded={ ( text ) =>
							reloadOrder( order.number )
								.then( () => say( text ) )
								.catch( fail )
						}
						onError={ fail }
					/>
					{ order.shipping !== null && (
						<ShipmentsCard
							order={ order }
							onError={ fail }
							onChanged={ reload }
						/>
					) }
					<NotesCard
						order={ order }
						onSaved={ done(
							__( 'The note was added.', 'orillacart' )
						) }
						onError={ fail }
					/>
					<ExtensionFieldsSection
						kind="orders"
						id={ order.number }
						values={ order.extensions }
						onError={ fail }
					/>
				</Columns>
			</Guarded>
		</Page>
	);
}

/**
 * The order's actions, in its header: mark it as paid, move it along, and under "More" the rare ones, erasing
 * the customer's details and deleting it.
 *
 * @param props
 * @param props.order     The order.
 * @param props.unpaid    Whether "Mark as paid" is offered: to who may handle money, for an unpaid order.
 * @param props.onSaved   Makes the handler of a saved order, given what to say.
 * @param props.onErased  Says the customer's details were erased when the answer has no order to show.
 * @param props.onDeleted What to do once the order is gone.
 * @param props.onError   Receives a failed call.
 */
function HeaderActions( {
	order,
	unpaid,
	onSaved,
	onErased,
	onDeleted,
	onError,
}: {
	order: Order;
	unpaid: boolean;
	onSaved: ( text: string ) => ( saved: Order ) => void;
	onErased: ( text: string ) => void;
	onDeleted: () => void;
	onError: ( error: unknown ) => void;
} ) {
	const [ paying, setPaying ] = useState( false );
	const [ moving, setMoving ] = useState( false );
	const [ confirmation, confirm ] = useConfirm();
	const [ busy, run ] = useBusy();

	return (
		<>
			{ confirmation }
			{ unpaid && (
				<Button variant="primary" onClick={ () => setPaying( true ) }>
					{ __( 'Mark as paid', 'orillacart' ) }
				</Button>
			) }
			{ order.next_statuses.length > 0 && (
				<Button
					variant={ unpaid ? 'secondary' : 'primary' }
					onClick={ () => setMoving( true ) }
				>
					{ __( 'Change status', 'orillacart' ) }
				</Button>
			) }
			<DropdownMenu
				icon={ moreVertical }
				label={ __( 'More', 'orillacart' ) }
				toggleProps={ { variant: 'secondary' } }
			>
				{ ( { onClose } ) => (
					<MenuGroup>
						{ ! order.anonymised && (
							<MenuItem
								onClick={ () => {
									onClose();
									confirm(
										__(
											'The customer’s name, email, addresses, phone, note and downloads go from this order for good. What was bought and paid stays, for the books.',
											'orillacart'
										),
										() =>
											run( () =>
												anonymiseOrder( order.number )
													.then( ( erased ) => {
														const text = __(
															'The customer’s details were erased from the order.',
															'orillacart'
														);
														if ( erased !== null ) {
															onSaved( text )(
																erased
															);
															return;
														}
														// Erased by someone who may not look at orders: the list shows it.
														onErased( text );
													} )
													.catch( onError )
											),
										__( 'Erase', 'orillacart' )
									);
								} }
							>
								{ __(
									'Erase the customer’s details',
									'orillacart'
								) }
							</MenuItem>
						) }
						{ order.paid_at === null &&
							[ 'cancelled', 'failed' ].includes(
								order.status
							) && (
								<MenuItem
									isDestructive
									onClick={ () => {
										onClose();
										confirm(
											__(
												'The order and its history go for good.',
												'orillacart'
											),
											() =>
												run( () =>
													deleteOrder( order.number )
														.then( onDeleted )
														.catch( onError )
												),
											__( 'Delete', 'orillacart' )
										);
									} }
								>
									{ __(
										'Delete this order for good',
										'orillacart'
									) }
								</MenuItem>
							) }
					</MenuGroup>
				) }
			</DropdownMenu>
			{ paying && (
				<MarkPaidModal
					order={ order }
					onClose={ () => setPaying( false ) }
					onSaved={ ( saved ) => {
						setPaying( false );
						onSaved(
							__( 'The order is marked as paid.', 'orillacart' )
						)( saved );
					} }
					onError={ onError }
				/>
			) }
			{ moving && (
				<ChangeStatusModal
					order={ order }
					onClose={ () => setMoving( false ) }
					onSaved={ ( saved ) => {
						setMoving( false );
						onSaved(
							__( 'The status was changed.', 'orillacart' )
						)( saved );
					} }
					onError={ onError }
				/>
			) }
			{ busy && <Spinner /> }
		</>
	);
}

interface ModalProps {
	order: Order;
	onClose: () => void;
	onSaved: ( saved: Order ) => void;
	onError: ( error: unknown ) => void;
}

/**
 * The shop says the money came, apart from moving the order along: a bank transfer that arrived, or the cash of
 * an order paid on delivery.
 * @param props
 * @param props.order
 * @param props.onClose
 * @param props.onSaved
 * @param props.onError
 */
function MarkPaidModal( { order, onClose, onSaved, onError }: ModalProps ) {
	const [ note, setNote ] = useState( '' );
	const [ busy, run ] = useBusy();

	return (
		<Modal
			title={ __( 'Mark as paid', 'orillacart' ) }
			size="medium"
			onRequestClose={ onClose }
		>
			<form
				className="oc-modal-form"
				onSubmit={ ( event ) => {
					event.preventDefault();
					run( () =>
						markPaid( order.number, note )
							.then( onSaved )
							.catch( onError )
					);
				} }
			>
				<p>
					{ [ 'pending_payment', 'on_hold' ].includes( order.status )
						? __(
								'The money came: the order is then fulfilled.',
								'orillacart'
							)
						: __(
								'The order is being fulfilled before its payment, as for cash on delivery.',
								'orillacart'
							) }
				</p>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'How the money came (optional)',
						'orillacart'
					) }
					value={ note }
					onChange={ setNote }
				/>
				<div className="oc-modal-form__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'orillacart' ) }
					</Button>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Mark as paid', 'orillacart' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

function ChangeStatusModal( { order, onClose, onSaved, onError }: ModalProps ) {
	const [ status, setStatus ] = useState< Status >(
		order.next_statuses[ 0 ] ?? order.status
	);
	const [ note, setNote ] = useState( '' );
	const [ busy, run ] = useBusy();

	return (
		<Modal
			title={ __( 'Change the status', 'orillacart' ) }
			size="medium"
			onRequestClose={ onClose }
		>
			<form
				className="oc-modal-form"
				onSubmit={ ( event ) => {
					event.preventDefault();
					run( () =>
						changeStatus( order.number, status, note )
							.then( onSaved )
							.catch( onError )
					);
				} }
			>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Move the order to', 'orillacart' ) }
					value={ status }
					options={ order.next_statuses.map( ( next ) => ( {
						value: next,
						label: STATUS_LABELS[ next ],
					} ) ) }
					onChange={ ( value ) => setStatus( value ) }
				/>
				{ status === 'cancelled' && (
					<p>
						{ __(
							'Cancelling puts the items back in stock.',
							'orillacart'
						) }
					</p>
				) }
				{ status === 'completed' && order.paid_at === null && (
					<p>
						{ __(
							'Completing it records the payment, as when the courier hands over the cash.',
							'orillacart'
						) }
					</p>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Note for the history (optional)',
						'orillacart'
					) }
					value={ note }
					onChange={ setNote }
				/>
				<div className="oc-modal-form__actions">
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'orillacart' ) }
					</Button>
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
		</Modal>
	);
}

function Summary( { order, action }: { order: Order; action?: ReactNode } ) {
	return (
		<Section title={ __( 'Items', 'orillacart' ) } action={ action }>
			<div className="oc-table-wrap">
				<table className="oc-table">
					<thead>
						<tr>
							<th>{ __( 'Item', 'orillacart' ) }</th>
							<th className="oc-table__end">
								{ __( 'Quantity', 'orillacart' ) }
							</th>
							<th className="oc-table__end">
								{ __( 'Price', 'orillacart' ) }
							</th>
							<th className="oc-table__end">
								{ __( 'Total', 'orillacart' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ order.lines.map( ( line, index ) => (
							<tr key={ index }>
								<td>
									{ line.name }
									{ line.given_by && (
										<div>
											<small>
												{ sprintf(
													/* translators: %s: the discount that gave the item, by its description or code. */
													__(
														'Free with %s',
														'orillacart'
													),
													line.given_by.description ||
														line.given_by.code
												) }
											</small>
										</div>
									) }
									{ line.add_on?.label && (
										<div>
											<small>{ line.add_on.label }</small>
										</div>
									) }
									{ line.options.map( ( option ) => (
										<div key={ option.attribute }>
											<small>
												{ option.attribute }:{ ' ' }
												{ option.option }
											</small>
										</div>
									) ) }
									{ ( line.personalisation ?? [] )
										.filter(
											( answer ) => answer.answer !== ''
										)
										.map( ( answer ) => (
											<div key={ answer.id }>
												<small>
													{ answer.label }:{ ' ' }
													{ answer.upload_id !==
													null ? (
														<a
															href={ orderUploadUrl(
																order.number,
																answer.upload_id
															) }
															download
														>
															{ answer.answer }
														</a>
													) : (
														answer.answer
													) }
												</small>
											</div>
										) ) }
									{ line.sku !== null && (
										<div>
											<small>SKU { line.sku }</small>
										</div>
									) }
									{ ( line.adjustments ?? [] )
										.filter(
											( adjustment ) =>
												adjustment.kind === 'manual' ||
												adjustment.kind === 'add_on' ||
												adjustment.kind === 'adjuster'
										)
										.map( ( adjustment, place ) => (
											<div key={ place }>
												<small>
													{ adjustment.label }:{ ' ' }
													{ money(
														adjustment.amount,
														order.currency
													) }
													{ adjustment.reason !==
														null &&
														` (${ adjustment.reason })` }
												</small>
											</div>
										) ) }
									{ ( line.contents ?? [] ).length > 0 && (
										<div>
											<small>
												{ sprintf(
													/* translators: %s: the items in a bundle, such as "2 × Mug, 1 × Lamp" */
													__(
														'Holds: %s',
														'orillacart'
													),
													( line.contents ?? [] )
														.map(
															( item ) =>
																`${ item.quantity } × ${ item.name }`
														)
														.join( ', ' )
												) }
											</small>
										</div>
									) }
									{ line.backordered > 0 && (
										<div className="orillacart-backorder">
											<small>
												{ sprintf(
													/* translators: %d: how many of the item */
													__(
														'%d on backorder',
														'orillacart'
													),
													line.backordered
												) }
											</small>
										</div>
									) }
								</td>
								<td className="oc-table__end">
									{ line.quantity }
								</td>
								<td className="oc-table__end">
									{ money( line.unit_price, order.currency ) }
								</td>
								<td className="oc-table__end">
									{ money( line.total, order.currency ) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			<dl className="oc-totals">
				<dt>{ __( 'Subtotal', 'orillacart' ) }</dt>
				<dd>{ money( order.subtotal, order.currency ) }</dd>
				{ order.discounts.map( ( discount ) => (
					<FragmentRow
						key={ discount.code }
						label={
							discount.automatic
								? discount.description
								: sprintf(
										/* translators: 1: coupon code, 2: its description */
										__( 'Coupon %1$s %2$s', 'orillacart' ),
										discount.code,
										discount.description
									).trim()
						}
						value={
							discount.free_shipping
								? __( 'Free shipping', 'orillacart' )
								: `−${ money( discount.amount, order.currency ) }`
						}
					/>
				) ) }
				{ order.shipping !== null && (
					<>
						<dt>
							{ order.shipping }
							{ order.pickup_point !== null && (
								<>
									<br />
									<small>{ order.pickup_point }</small>
								</>
							) }
						</dt>
						<dd>
							{ money( order.shipping_total, order.currency ) }
						</dd>
					</>
				) }
				{ order.fees.map( ( fee ) => (
					<FragmentRow
						key={ fee.label }
						label={ fee.label }
						value={ money( fee.amount, order.currency ) }
					/>
				) ) }
				{ ! order.prices_include_tax &&
					order.taxes.map( ( tax ) => (
						<FragmentRow
							key={ tax.name + tax.percent }
							label={ `${ tax.name } (${ tax.percent } %)` }
							value={ money( tax.amount, order.currency ) }
						/>
					) ) }
				<dt className="oc-totals__sum">
					{ __( 'Total', 'orillacart' ) }
				</dt>
				<dd className="oc-totals__sum">
					{ money( order.total, order.currency ) }
				</dd>
				{ order.prices_include_tax &&
					order.taxes.map( ( tax ) => (
						<FragmentRow
							key={ tax.name + tax.percent }
							label={ sprintf(
								/* translators: 1: tax name, 2: its rate */
								__( 'Includes %1$s (%2$s %%)', 'orillacart' ),
								tax.name,
								tax.percent
							) }
							value={ money( tax.amount, order.currency ) }
						/>
					) ) }
				{ ( order.gift_cards ?? [] ).map( ( card, index ) => (
					<FragmentRow
						key={ `${ card.label }-${ index }` }
						label={ card.label }
						value={ `−${ money( card.amount, order.currency ) }` }
					/>
				) ) }
				{ ( order.gift_cards ?? [] ).length > 0 && (
					<FragmentRow
						label={ __( 'Paid the way chosen', 'orillacart' ) }
						value={ money(
							order.amount_due ?? order.total,
							order.currency
						) }
					/>
				) }
			</dl>
			{ order.tax_exemption && (
				<p>
					{ sprintf(
						/* translators: 1: why the customer buys without tax, 2: their certificate's number */
						__(
							'Sold without tax: %1$s, certificate %2$s.',
							'orillacart'
						),
						order.tax_exemption.reason,
						order.tax_exemption.certificate
					) }
				</p>
			) }
			<TaxByJurisdiction order={ order } />
			<OrderLanguage locale={ order.locale ?? null } />
			{ typeof order.source === 'string' && (
				<p>
					{ order.source.startsWith( `${ AGENT }:` )
						? sprintf(
								/* translators: %s: the host name of the AI agent's platform */
								__(
									'Prepared by an AI agent: %s. The customer checked it and paid at the shop’s checkout.',
									'orillacart'
								),
								order.source.slice( AGENT.length + 1 )
							)
						: sprintf(
								/* translators: %s: where the order came from */
								__( 'Came from %s.', 'orillacart' ),
								sourceLabel( order.source )
							) }
				</p>
			) }
			{ order.delivery_date !== null && (
				<p>
					{ sprintf(
						/* translators: 1: the day, 2: the time of day, or nothing */
						__( 'Delivery on %1$s%2$s.', 'orillacart' ),
						new Date(
							`${ order.delivery_date }T12:00:00Z`
						).toLocaleDateString( undefined, {
							weekday: 'long',
							year: 'numeric',
							month: 'long',
							day: 'numeric',
							timeZone: 'UTC',
						} ),
						order.delivery_slot === null
							? ''
							: `, ${ order.delivery_slot }`
					) }
				</p>
			) }
			{ order.vat_number !== null && (
				<p>
					{ sprintf(
						/* translators: %s: VAT number */
						__( 'VAT number %s.', 'orillacart' ),
						order.vat_number
					) }{ ' ' }
					{ order.reverse_charge &&
						__(
							'Reverse charge: sold without VAT.',
							'orillacart'
						) }
				</p>
			) }
			{ order.import_scheme && order.import_number && (
				<p>
					{ sprintf(
						/* translators: 1: import scheme, such as IOSS, 2: the shop's number in it */
						__(
							'Import VAT or GST collected under %1$s, number %2$s, which the carrier gives to customs.',
							'orillacart'
						),
						order.import_scheme.toUpperCase(),
						order.import_number
					) }
				</p>
			) }
			{ order.anonymised && (
				<p>
					{ __(
						'The customer’s details were erased, as a privacy request asked.',
						'orillacart'
					) }
				</p>
			) }
			{ order.note !== '' && (
				<p>
					<strong>{ __( 'Customer’s note:', 'orillacart' ) }</strong>{ ' ' }
					{ order.note }
				</p>
			) }
		</Section>
	);
}

/**
 * The order's invoice and credit notes, each opening its printable page.
 * @param props
 * @param props.order
 */
function InvoicesList( { order }: { order: Order } ) {
	// Read anew when the order is paid or refunded: each makes an invoice or a credit note. None while they load,
	// or when they could not be read.
	const loaded = useServer(
		orderKeys.part(
			order.number,
			'invoices',
			order.paid_at,
			order.refunded_total
		),
		() => fetchInvoices( order.number )
	).data;
	const invoices: Invoice[] = Array.isArray( loaded ) ? loaded : [];

	if ( invoices.length === 0 ) {
		return null;
	}

	return (
		<p className="orillacart-orders__invoices">
			{ invoices.map( ( invoice, index ) => (
				<span key={ invoice.number }>
					{ index > 0 && ' · ' }
					<a href={ invoice.url } target="_blank" rel="noreferrer">
						{ invoice.kind === 'credit_note'
							? sprintf(
									/* translators: %s: the invoice or credit note number */
									__( 'Credit note %s', 'orillacart' ),
									invoice.number
								)
							: sprintf(
									/* translators: %s: the invoice or credit note number */
									__( 'Invoice %s', 'orillacart' ),
									invoice.number
								) }
					</a>
					{ invoice.xml_url !== null && (
						<>
							{ ' ' }
							<a href={ invoice.xml_url }>
								{ __( '(XML)', 'orillacart' ) }
							</a>
						</>
					) }
				</span>
			) ) }
		</p>
	);
}

/**
 * The order's tax by who it is owed to, as returns are filed: each jurisdiction's taxable amount, tax and what
 * refunds gave back, over the items, the shipping and the fees.
 * @param props
 * @param props.order
 */
function TaxByJurisdiction( { order }: { order: Order } ) {
	const rows = new Map<
		string,
		{
			name: string;
			level: string;
			taxable: number;
			amount: number;
			refunded: number;
		}
	>();
	for ( const line of [ ...order.lines, ...( order.charges ?? [] ) ] ) {
		for ( const tax of line.taxes ?? [] ) {
			const key = `${ tax.code }|${ tax.percent }`;
			const row = rows.get( key ) ?? {
				name: `${ tax.jurisdiction } (${ tax.percent } %)`,
				level: tax.level,
				taxable: 0,
				amount: 0,
				refunded: 0,
			};
			row.taxable += Number( tax.taxable );
			row.amount += Number( tax.amount );
			row.refunded += Number( tax.refunded );
			rows.set( key, row );
		}
	}
	if ( rows.size === 0 ) {
		return null;
	}
	const LEVELS: Record< string, string > = {
		country: __( 'Country', 'orillacart' ),
		region: __( 'State', 'orillacart' ),
		local: __( 'Local', 'orillacart' ),
	};
	const amount = ( value: number ) =>
		money( value.toFixed( 4 ), order.currency );
	return (
		<details className="orillacart-tax-jurisdictions">
			<summary>{ __( 'Tax by jurisdiction', 'orillacart' ) }</summary>
			<table className="oc-table">
				<thead>
					<tr>
						<th>{ __( 'Jurisdiction', 'orillacart' ) }</th>
						<th>{ __( 'Code', 'orillacart' ) }</th>
						<th>{ __( 'Taxable', 'orillacart' ) }</th>
						<th>{ __( 'Tax', 'orillacart' ) }</th>
						<th>{ __( 'Refunded', 'orillacart' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ [ ...rows.entries() ].map( ( [ key, row ] ) => (
						<tr key={ key }>
							<td>
								{ row.name }
								<br />
								<small>
									{ LEVELS[ row.level ] ?? row.level }
								</small>
							</td>
							<td>{ key.split( '|' )[ 0 ] }</td>
							<td>{ amount( row.taxable ) }</td>
							<td>{ amount( row.amount ) }</td>
							<td>{ amount( row.refunded ) }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</details>
	);
}

function FragmentRow( { label, value }: { label: string; value: string } ) {
	return (
		<>
			<dt>{ label }</dt>
			<dd>{ value }</dd>
		</>
	);
}

interface CardProps {
	order: Order;
	onSaved: ( order: Order ) => void;
	onError: ( error: unknown ) => void;
}

/** A card that opens to change something, and closes again. */
interface ClosableCardProps extends CardProps {
	onClose: () => void;
}

function CloseButton( { onClose }: { onClose: () => void } ) {
	return (
		<Button variant="tertiary" size="compact" onClick={ onClose }>
			{ __( 'Close', 'orillacart' ) }
		</Button>
	);
}

/** A charge not typed yet. tax: '' for the shop's default tax group, 'none' for no tax, else a group's id. */
const NEW_CHARGE = { label: '', amount: '', quantity: '1', tax: '' };

/**
 * Prices of their own on an order on hold, with no product: the shop's (gift wrapping) to add and take off, and
 * those an add-on kept in the cart.
 * @param props
 * @param props.order
 * @param props.onClose
 * @param props.onSaved
 * @param props.onError
 */
function ChargesCard( {
	order,
	onSaved,
	onError,
	onClose,
}: ClosableCardProps ) {
	const [ removing, run ] = useBusy();
	const [ confirmation, confirm ] = useConfirm();
	// A charge half typed asks before the order is left.
	const form = useForm( NEW_CHARGE, { onError } );
	const { label, amount, quantity, tax } = form.draft;
	const busy = removing || form.busy;
	// Without them the charge takes the shop's default group or none.
	const found = useServer< TaxGroup[] >(
		orderKeys.taxGroups,
		fetchGroups
	).data;
	const groups = Array.isArray( found ) ? found : [];
	const charges = ( order.charges ?? [] ).filter(
		( line ) => line.type === 'charge'
	);
	const valid =
		label.trim() !== '' &&
		/^\d{1,11}(\.\d{1,4})?$/.test( amount.trim() ) &&
		Number( amount ) > 0 &&
		Number.isInteger( Number( quantity ) ) &&
		Number( quantity ) >= 1;

	return (
		<Card className="oc-section orillacart-card">
			{ confirmation }
			<CardHeader>
				<h2>{ __( 'Charges', 'orillacart' ) }</h2>
				<CloseButton onClose={ onClose } />
			</CardHeader>
			<CardBody>
				{ charges.map( ( charge ) => (
					<Flex key={ charge.position } justify="space-between">
						<FlexItem>
							{ charge.quantity } × { charge.name }:{ ' ' }
							{ money( charge.total, order.currency ) }
						</FlexItem>
						<FlexItem>
							{ charge.charge?.source === 'shop' ? (
								<Button
									variant="tertiary"
									isDestructive
									disabled={ busy }
									onClick={ () =>
										confirm(
											sprintf(
												/* translators: %s: the charge's label */
												__(
													'Take "%s" off the order? The taxes are worked out again.',
													'orillacart'
												),
												charge.name
											),
											() =>
												run( () =>
													removeCharge(
														order.number,
														charge.position ?? 0
													)
														.then( onSaved )
														.catch( onError )
												),
											__( 'Take off', 'orillacart' )
										)
									}
								>
									{ __( 'Take off', 'orillacart' ) }
								</Button>
							) : (
								<small>
									{ __( 'Kept by an add-on', 'orillacart' ) }
								</small>
							) }
						</FlexItem>
					</Flex>
				) ) }
				<p>
					{ __(
						'Add a price of its own, with no product: gift wrapping, a rush fee. So much each, as the customer pays it; the taxes follow.',
						'orillacart'
					) }
				</p>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'What the customer sees', 'orillacart' ) }
					value={ label }
					maxLength={ 100 }
					onChange={ ( value ) => form.edit( 'label', value ) }
				/>
				<MoneyControl
					label={ __( 'Each', 'orillacart' ) }
					decimals={ 4 }
					value={ amount }
					onChange={ ( value ) => form.edit( 'amount', value ) }
				/>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'How many', 'orillacart' ) }
					type="number"
					min={ 1 }
					value={ quantity }
					onChange={ ( value ) => form.edit( 'quantity', value ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					label={ __( 'Tax', 'orillacart' ) }
					value={ tax }
					options={ [
						{
							label: __(
								'The shop’s default tax group',
								'orillacart'
							),
							value: '',
						},
						...groups.map( ( group ) => ( {
							label: group.name,
							value: String( group.id ),
						} ) ),
						{
							label: __( 'Not taxed', 'orillacart' ),
							value: 'none',
						},
					] }
					onChange={ ( value ) => form.edit( 'tax', value ) }
				/>
				<Button
					variant="secondary"
					isBusy={ form.busy }
					disabled={ busy || ! valid }
					onClick={ () =>
						void form
							.save(
								( sent ) =>
									addCharge( order.number, {
										label: sent.label.trim(),
										amount: sent.amount.trim(),
										quantity: Number( sent.quantity ),
										taxable: sent.tax !== 'none',
										tax_group_id:
											sent.tax === '' ||
											sent.tax === 'none'
												? null
												: Number( sent.tax ),
									} ),
								// Added, the fields are empty again for the next one.
								{ form: () => NEW_CHARGE }
							)
							.then( ( saved ) => {
								if ( saved !== undefined ) {
									onSaved( saved );
								}
							} )
					}
				>
					{ __( 'Add the charge', 'orillacart' ) }
				</Button>
			</CardBody>
		</Card>
	);
}

/** A price change not typed yet. line: '' for the whole order, else the item's place. */
const NEW_PRICE_CHANGE = { amount: '', label: '', line: '', reason: '' };

/**
 * The shop's and add-ons' changes to the price of an order on hold, and a form to add one, for the whole order
 * (spread over its items) or one item: taxes are worked out again.
 * @param props
 * @param props.order
 * @param props.onClose
 * @param props.onSaved
 * @param props.onError
 */
function PriceChangesCard( {
	order,
	onSaved,
	onError,
	onClose,
}: ClosableCardProps ) {
	const [ removing, run ] = useBusy();
	const [ confirmation, confirm ] = useConfirm();
	// A price change half typed asks before the order is left.
	const form = useForm( NEW_PRICE_CHANGE, { onError } );
	const { amount, label, line, reason } = form.draft;
	const busy = removing || form.busy;
	const valid =
		/^-?\d{1,11}(\.\d{1,4})?$/.test( amount.trim() ) &&
		Number( amount ) !== 0 &&
		label.trim() !== '';

	return (
		<Card className="oc-section orillacart-card">
			{ confirmation }
			<CardHeader>
				<h2>{ __( 'Price changes', 'orillacart' ) }</h2>
				<CloseButton onClose={ onClose } />
			</CardHeader>
			<CardBody>
				{ ( order.price_changes ?? [] ).map( ( change ) => (
					<Flex key={ change.change } justify="space-between">
						<FlexItem>
							{ change.label }:{ ' ' }
							{ money( change.amount, order.currency ) }{ ' ' }
							<small>
								{ change.line === null
									? __( 'whole order', 'orillacart' )
									: order.lines[ change.line ]?.name }
								{ change.kind !== 'manual' &&
									` · ${ change.source }` }
								{ change.reason !== null &&
									change.reason !== '' &&
									` · ${ change.reason }` }
							</small>
						</FlexItem>
						<FlexItem>
							{ change.removable ? (
								<Button
									variant="tertiary"
									isDestructive
									disabled={ busy }
									onClick={ () =>
										confirm(
											sprintf(
												/* translators: %s: the change's label */
												__(
													'Take "%s" off the price? The taxes are worked out again.',
													'orillacart'
												),
												change.label
											),
											() =>
												run( () =>
													removeAdjustment(
														order.number,
														change.change
													)
														.then( onSaved )
														.catch( onError )
												),
											__( 'Take off', 'orillacart' )
										)
									}
								>
									{ __( 'Take off', 'orillacart' ) }
								</Button>
							) : (
								<small>
									{ __(
										'Worked out by the add-on',
										'orillacart'
									) }
								</small>
							) }
						</FlexItem>
					</Flex>
				) ) }
				<p>
					{ __(
						'Lower or raise the price before the order is paid: below zero lowers it. The taxes follow.',
						'orillacart'
					) }
				</p>
				<MoneyControl
					label={ __( 'Amount', 'orillacart' ) }
					help={ __( 'Such as -5.00 or 2.50.', 'orillacart' ) }
					decimals={ 4 }
					negative
					value={ amount }
					onChange={ ( value ) => form.edit( 'amount', value ) }
				/>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'What the customer sees', 'orillacart' ) }
					value={ label }
					maxLength={ 100 }
					onChange={ ( value ) => form.edit( 'label', value ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					label={ __( 'On', 'orillacart' ) }
					value={ line }
					options={ [
						{
							label: __(
								'The whole order, spread over its items',
								'orillacart'
							),
							value: '',
						},
						...order.lines.map( ( orderLine, index ) => ( {
							label: `${ orderLine.quantity } × ${ orderLine.name }`,
							value: String( index ),
						} ) ),
					] }
					onChange={ ( value ) => form.edit( 'line', value ) }
				/>
				<TextControl
					__next40pxDefaultSize
					label={ __( 'Why (for the shop’s records)', 'orillacart' ) }
					value={ reason }
					maxLength={ 200 }
					onChange={ ( value ) => form.edit( 'reason', value ) }
				/>
				<Button
					variant="secondary"
					isBusy={ form.busy }
					disabled={ busy || ! valid }
					onClick={ () =>
						void form
							.save(
								( sent ) =>
									adjustPrice( order.number, {
										amount: sent.amount.trim(),
										label: sent.label.trim(),
										line:
											sent.line === ''
												? null
												: Number( sent.line ),
										reason: sent.reason.trim(),
									} ),
								// Made, the fields are empty again for the next one.
								{ form: () => NEW_PRICE_CHANGE }
							)
							.then( ( saved ) => {
								if ( saved !== undefined ) {
									onSaved( saved );
								}
							} )
					}
				>
					{ __( 'Change the price', 'orillacart' ) }
				</Button>
			</CardBody>
		</Card>
	);
}

/**
 * Items of an order refunded by amount, which kept their stock: once they come back, they go back in stock.
 * @param props
 * @param props.order
 * @param props.onSaved
 * @param props.onError
 */
function RestockCard( { order, onSaved, onError }: CardProps ) {
	const [ busy, run ] = useBusy();
	const [ quantities, setQuantities ] = useState< Record< number, string > >(
		{}
	);
	const lines = order.lines
		.map( ( line, index ) => ( { line, index } ) )
		.filter( ( { line } ) => line.restockable > 0 );
	const chosen = lines
		.map( ( { index } ) => ( {
			line: index,
			quantity: Number( quantities[ index ] ?? '0' ),
		} ) )
		.filter(
			( item ) => Number.isInteger( item.quantity ) && item.quantity > 0
		);

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'Items that came back', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'The money went back without these items. Once they come back, put them back in stock.',
						'orillacart'
					) }
				</p>
				{ lines.map( ( { line, index } ) => (
					<TextControl
						key={ index }
						__next40pxDefaultSize
						type="number"
						min={ 0 }
						max={ line.restockable }
						label={ sprintf(
							/* translators: 1: item name, 2: how many can go back */
							__( '%1$s (up to %2$d)', 'orillacart' ),
							line.name,
							line.restockable
						) }
						value={ quantities[ index ] ?? '' }
						onChange={ ( value ) =>
							setQuantities( ( current ) => ( {
								...current,
								[ index ]: value,
							} ) )
						}
					/>
				) ) }
				<Button
					variant="secondary"
					isBusy={ busy }
					disabled={ busy || chosen.length === 0 }
					onClick={ () =>
						run( () =>
							restockOrder( order.number, chosen )
								.then( ( saved ) => {
									setQuantities( {} );
									onSaved( saved );
								} )
								.catch( onError )
						)
					}
				>
					{ __( 'Put back in stock', 'orillacart' ) }
				</Button>
			</CardBody>
		</Card>
	);
}

function NotesCard( { order, onSaved, onError }: CardProps ) {
	const [ busy, run ] = useBusy();
	const [ text, setText ] = useState( '' );
	const [ forCustomer, setForCustomer ] = useState( false );
	useUnsavedChanges( text.trim() !== '' );

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'History', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<TextareaControl
					label={ __( 'Add a note', 'orillacart' ) }
					rows={ 2 }
					value={ text }
					onChange={ setText }
				/>
				<CheckboxControl
					label={ __( 'Email it to the customer', 'orillacart' ) }
					checked={ forCustomer }
					onChange={ setForCustomer }
				/>
				<Button
					variant="secondary"
					isBusy={ busy }
					disabled={ busy || text.trim() === '' }
					onClick={ () =>
						run( () =>
							addNote( order.number, text, forCustomer )
								.then( ( saved ) => {
									setText( '' );
									setForCustomer( false );
									onSaved( saved );
								} )
								.catch( onError )
						)
					}
				>
					{ __( 'Add note', 'orillacart' ) }
				</Button>
				<ol className="oc-timeline oc-timeline--under">
					{ [ ...order.notes ].reverse().map( ( note, index ) => (
						<li
							key={ index }
							className={
								note.for_customer
									? 'oc-timeline__entry oc-timeline__entry--customer'
									: 'oc-timeline__entry'
							}
						>
							<span className="oc-timeline__when">
								{ when( note.created_at ) }
								{ note.for_customer && (
									<>
										<Dot />
										{ __(
											'to the customer',
											'orillacart'
										) }
									</>
								) }
							</span>
							<p className="oc-timeline__text">{ note.text }</p>
						</li>
					) ) }
				</ol>
			</CardBody>
		</Card>
	);
}

function ItemsCard( { order, onSaved, onError, onClose }: ClosableCardProps ) {
	const [ busy, run ] = useBusy();
	const [ rows, setRows ] = useState< ItemRow[] >(
		order.lines.map( ( line, index ) => ( {
			item: {
				product_id: line.product_id,
				option_ids: line.option_ids,
				bundle_choices: line.bundle_choices ?? [],
				quantity: line.quantity,
				unit_price: line.unit_price,
				line: index,
			},
			name: line.name,
		} ) )
	);
	const items = rows.map( ( row ) => row.item );
	const [ shippingOption, setShippingOption ] = useState(
		order.shipping_option
	);
	const rates =
		useServer< ShippingOption[] >(
			orderKeys.part( order.number, 'shipping-options' ),
			() => fetchShippingOptions( order.number ),
			{ enabled: order.shipping_option !== null }
		).data ?? NO_RATES;
	const [ pickupPoint, setPickupPoint ] = useState(
		order.pickup_point_id ?? ''
	);
	// The card opens anew with each saved change (its key), so what it opened with is what is saved.
	const [ opened ] = useState( () => [ rows, shippingOption, pickupPoint ] );
	useUnsavedChanges(
		differs( [ rows, shippingOption, pickupPoint ], opened )
	);
	const toPickupPoint =
		rates.find( ( rate ) => rate.id === shippingOption )
			?.to_pickup_point === true;
	// Keyed on the option chosen: an earlier option's points arriving late never show under this one.
	const fetched = useServer< PickupPoint[] >(
		orderKeys.part( order.number, 'pickup-points', shippingOption ),
		() => fetchPickupPoints( order.number, shippingOption ?? '' ),
		{ enabled: toPickupPoint && shippingOption !== null }
	).data;
	const points =
		toPickupPoint && shippingOption !== null
			? ( fetched ?? NO_POINTS )
			: NO_POINTS;

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'Change the items', 'orillacart' ) }</h2>
				<CloseButton onClose={ onClose } />
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'The order waits for its payment, so its items can still change. Taxes, shipping and stock follow; the customer is not emailed — send the "order received" email again if they should know.',
						'orillacart'
					) }
				</p>
				<ItemRows rows={ rows } onChange={ setRows } />
				{ rates.length > 0 && (
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Ships by', 'orillacart' ) }
						value={ shippingOption ?? '' }
						options={ rates.map( ( rate ) => ( {
							label: `${ rate.carrier }: ${ rate.name } (${ money( rate.total, order.currency ) })`,
							value: rate.id,
						} ) ) }
						onChange={ setShippingOption }
					/>
				) }
				{ points.length > 0 && (
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Pickup point', 'orillacart' ) }
						value={ pickupPoint }
						options={ [
							{
								label: __( '— Choose —', 'orillacart' ),
								value: '',
							},
							...points.map( ( point ) => ( {
								label: `${ point.name }, ${ point.address }`,
								value: point.id,
							} ) ),
						] }
						onChange={ setPickupPoint }
					/>
				) }
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy || items.length === 0 }
					onClick={ () =>
						run( () =>
							editItems(
								order.number,
								items,
								shippingOption,
								toPickupPoint && pickupPoint !== ''
									? pickupPoint
									: null
							)
								.then( onSaved )
								.catch( onError )
						)
					}
				>
					{ __( 'Save the items', 'orillacart' ) }
				</Button>
			</CardBody>
		</Card>
	);
}

/**
 * Who the order is for and where it goes, as text; "Edit" opens the form that corrects it.
 *
 * @param props
 * @param props.order
 * @param props.onSaved
 * @param props.onError
 */
function ContactCard( { order, onSaved, onError }: CardProps ) {
	const [ editing, setEditing ] = useState( false );
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	const same =
		order.shipping_address !== null &&
		! differs( order.shipping_address, order.billing );

	if ( editing ) {
		return (
			<>
				{ leaving }
				<Guarded>
					<ContactForm
						order={ order }
						onSaved={ ( saved ) => {
							setEditing( false );
							onSaved( saved );
						} }
						onError={ onError }
						onClose={ () => guard( () => setEditing( false ) ) }
					/>
				</Guarded>
			</>
		);
	}

	return (
		<Section
			title={ __( 'Customer', 'orillacart' ) }
			action={
				may( 'orillacart_orders' ) && (
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => setEditing( true ) }
					>
						{ __( 'Edit', 'orillacart' ) }
					</Button>
				)
			}
		>
			<p className="oc-fact">
				<a href={ `mailto:${ order.email }` }>{ order.email }</a>
			</p>
			<h3>
				{ same
					? __( 'Billing and shipping address', 'orillacart' )
					: __( 'Billing address', 'orillacart' ) }
			</h3>
			<AddressText address={ order.billing } />
			{ order.shipping_address !== null && ! same && (
				<>
					<h3>{ __( 'Shipping address', 'orillacart' ) }</h3>
					<AddressText address={ order.shipping_address } />
				</>
			) }
			{ order.fields.some( ( field ) => field.answer !== '' ) && (
				<>
					<h3>{ __( 'Other details', 'orillacart' ) }</h3>
					<dl className="oc-facts">
						{ order.fields
							.filter( ( field ) => field.answer !== '' )
							.map( ( field ) => (
								<FragmentRow
									key={ field.id }
									label={ field.label }
									value={ field.answer }
								/>
							) ) }
					</dl>
				</>
			) }
		</Section>
	);
}

function ContactForm( {
	order,
	onSaved,
	onError,
	onClose,
}: ClosableCardProps ) {
	const [ busy, run ] = useBusy();
	const [ email, setEmail ] = useState( order.email );
	const [ billing, setBilling ] = useState< Address >( order.billing );
	const [ shipping, setShipping ] = useState< Address | null >(
		order.shipping_address
	);
	const [ answers, setAnswers ] = useState< Record< string, string > >(
		Object.fromEntries(
			order.fields.map( ( field ) => [ field.id, field.answer ] )
		)
	);
	const [ opened ] = useState( () => [ email, billing, shipping, answers ] );
	useUnsavedChanges(
		differs( [ email, billing, shipping, answers ], opened )
	);

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'Customer', 'orillacart' ) }</h2>
				<CloseButton onClose={ onClose } />
			</CardHeader>
			<CardBody>
				<TextControl
					__next40pxDefaultSize
					type="email"
					label={ __( 'Email', 'orillacart' ) }
					value={ email }
					onChange={ setEmail }
				/>
				<h3>{ __( 'Billing address', 'orillacart' ) }</h3>
				<AddressFields address={ billing } onChange={ setBilling } />
				{ shipping !== null && (
					<>
						<h3>{ __( 'Shipping address', 'orillacart' ) }</h3>
						<AddressFields
							address={ shipping }
							onChange={ setShipping }
						/>
					</>
				) }
				{ order.fields.length > 0 && (
					<>
						<h3>{ __( 'Other details', 'orillacart' ) }</h3>
						{ order.fields.map( ( field ) => (
							<TextControl
								key={ field.id }
								__next40pxDefaultSize
								label={ field.label }
								value={ answers[ field.id ] ?? '' }
								onChange={ ( value ) =>
									setAnswers( ( current ) => ( {
										...current,
										[ field.id ]: value,
									} ) )
								}
							/>
						) ) }
					</>
				) }
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ () =>
						run( () =>
							changeContact(
								order.number,
								email,
								billing,
								shipping,
								answers
							)
								.then( onSaved )
								.catch( onError )
						)
					}
				>
					{ __( 'Save the customer’s details', 'orillacart' ) }
				</Button>
			</CardBody>
		</Card>
	);
}

/**
 * The buttons add-ons put on the order screen, such as sending it to an accounting system. Hidden when no add-on
 * offers one for this order.
 *
 * @param props         The order and what to do with an action's result.
 * @param props.order   The order.
 * @param props.onRan   Receives the action's answer and the order with it in its history.
 * @param props.onError Receives a failed call.
 */
function ActionsCard( {
	order,
	onRan,
	onError,
}: {
	order: Order;
	onRan: ( result: { message: string; order: Order }, label: string ) => void;
	onError: ( error: unknown ) => void;
} ) {
	// Read again with each save of the order (its parts), as what may be done follows its status.
	const actions =
		useServer< OrderAction[] >(
			orderKeys.part( order.number, 'actions' ),
			() => fetchOrderActions( order.number )
		).data ?? NO_ACTIONS;
	const [ running, setRunning ] = useState< string | null >( null );

	if ( actions.length === 0 ) {
		return null;
	}

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'Actions', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<Flex justify="flex-start" wrap>
					{ actions.map( ( action ) => (
						<FlexItem key={ action.id }>
							<Button
								variant="secondary"
								isBusy={ running === action.id }
								disabled={ running !== null }
								onClick={ () => {
									setRunning( action.id );
									runOrderAction( order.number, action.id )
										.then( ( result ) =>
											onRan( result, action.label )
										)
										.catch( onError )
										.finally( () => setRunning( null ) );
								} }
							>
								{ action.label }
							</Button>
						</FlexItem>
					) ) }
				</Flex>
			</CardBody>
		</Card>
	);
}

function EmailCard( {
	order,
	onSent,
	onError,
}: {
	order: Order;
	onSent: ( result: EmailSent ) => void;
	onError: ( error: unknown ) => void;
} ) {
	const [ kind, setKind ] = useState< ( typeof EMAILS )[ number ] >(
		EMAILS[ 0 ]
	);
	const [ busy, run ] = useBusy();

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'Emails', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<Flex align="flex-end">
					<FlexItem isBlock>
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Send again', 'orillacart' ) }
							value={ kind }
							options={ EMAILS.map( ( value ) => ( {
								value,
								label: EMAIL_LABELS[ value ] ?? value,
							} ) ) }
							onChange={ setKind }
						/>
					</FlexItem>
					<FlexItem>
						<Button
							variant="secondary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ () =>
								run( () =>
									sendEmail( order.number, kind )
										.then( ( result ) => onSent( result ) )
										.catch( onError )
								)
							}
						>
							{ __( 'Send', 'orillacart' ) }
						</Button>
					</FlexItem>
				</Flex>
			</CardBody>
		</Card>
	);
}

/**
 * Which of the site's other languages the customer ordered in: the shop reads the order in its own words, and the
 * customer's emails and invoices are in theirs. Nothing for an order in the site's language.
 *
 * @param props        The line's properties.
 * @param props.locale The order's language.
 */
function OrderLanguage( { locale }: { locale: string | null } ) {
	const language = useOtherLanguages().find(
		( other ) => other.locale === locale
	);
	if ( language === undefined ) {
		return null;
	}
	return (
		<p>
			{ sprintf(
				/* translators: %s: a language, such as "Deutsch" */
				__(
					'Ordered in %s: the customer’s emails and invoices are in it, with the names they read.',
					'orillacart'
				),
				language.name
			) }
		</p>
	);
}
