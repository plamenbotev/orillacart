import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	RadioControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import {
	fetchRefunds,
	fetchRefundWorth,
	giveBackPayment,
	giveUpRefund,
	orderKeys,
	type Order,
	type OrderLine,
	type OrderRefunds,
	type Refund,
	type RefundWorth,
	type SurplusPayment,
	refundOrder,
	retryRefund,
} from './api';
import { amountDecimals, money, roundDecimal } from '../shared/money';
import { when } from '../shared/dates';
import { useConfirm } from '../shared/useConfirm';
import { reload, remember, useServer } from '../shared/query';
import { useUnsavedChanges } from '../shared/useUnsavedChanges';
import { MoneyControl } from '../shared/MoneyControl';
import { Dot, Skeleton } from '../shared/ui';
import { may } from '../shared/rights';

interface RefundsCardProps {
	order: Order;
	onRefunded: ( message: string ) => void;
	onError: ( error: unknown ) => void;
}

/**
 * @param value    An amount.
 * @param decimals The decimals the shop charges the order's currency in.
 * @return The amount to those decimals.
 */
const decimal = ( value: number, decimals: number ) =>
	// Through six decimals first, which a sum of prices fits, then exactly: 1.005 is 1.01, as checkout has it.
	roundDecimal( value.toFixed( 6 ), decimals ) ?? value.toFixed( decimals );

/**
 * The lines refunds name so many of, with their places: the items, then the charges (a deposit, gift wrapping).
 *
 * @param order The order.
 */
export function byQuantity(
	order: Order
): { line: OrderLine; position: number }[] {
	return [
		...order.lines.map( ( line, position ) => ( { line, position } ) ),
		...( order.charges ?? [] )
			.filter( ( line ) => line.type === 'charge' )
			.map( ( line ) => ( { line, position: line.position ?? 0 } ) ),
	];
}

/**
 * The items chosen without the charges set by hand: once the items change, the charges that go with them are the
 * server's to add again.
 *
 * @param order      The order.
 * @param quantities Lines to refund by position.
 */
function itemsAlone(
	order: Order,
	quantities: Record< number, number >
): Record< number, number > {
	const charges = chargePositions( order );
	return Object.fromEntries(
		Object.entries( quantities ).filter(
			( [ position ] ) => ! charges.includes( Number( position ) )
		)
	);
}

/**
 * The places of the order's charges (a deposit, gift wrapping).
 *
 * @param order The order.
 */
function chargePositions( order: Order ): number[] {
	return byQuantity( order )
		.filter( ( { line } ) => line.type === 'charge' )
		.map( ( { position } ) => position );
}

const METHOD_LABELS: Record< Refund[ 'method' ], string > = {
	provider: __( 'through the payment provider', 'orillacart' ),
	manual: __( 'made outside the shop', 'orillacart' ),
	external: __( 'made at the payment provider’s site', 'orillacart' ),
	store_credit: __( 'as store credit', 'orillacart' ),
};

/**
 * The order's refunds, and a form to give money back: chosen items (the amount follows, and the shop can change
 * it), the shipping, or an amount alone. Through the payment provider when it can refund, otherwise recorded as
 * made outside the shop.
 *
 * @param props            The card's properties.
 * @param props.order      The order refunded.
 * @param props.onRefunded Told of each refund made, with a message for the shop.
 * @param props.onError    Shows what went wrong.
 */
export function RefundsCard( {
	order,
	onRefunded,
	onError,
}: RefundsCardProps ) {
	// One of the order's parts: read again whenever the order is saved.
	const refundsKey = orderKeys.part( order.number, 'refunds' );
	const state =
		useServer< OrderRefunds >(
			refundsKey,
			() => fetchRefunds( order.number ),
			{ onError }
		).data ?? null;
	const [ quantities, setQuantities ] = useState< Record< number, number > >(
		{}
	);
	const [ shipping, setShipping ] = useState( false );
	const [ amount, setAmount ] = useState< string | null >( null );
	const [ reason, setReason ] = useState( '' );
	const [ restock, setRestock ] = useState( true );
	const [ how, setHow ] = useState< 'provider' | 'outside' | 'store_credit' >(
		'provider'
	);
	const outside = how === 'outside';
	const [ busy, setBusy ] = useState( false );
	const [ confirmation, confirm ] = useConfirm();
	// The form is a click away: most orders are never refunded (design 88).
	const [ open, setOpen ] = useState( false );

	// A refund begun and not made: leaving asks first.
	useUnsavedChanges(
		Object.values( quantities ).some( ( count ) => count > 0 ) ||
			shipping ||
			amount !== null ||
			reason.trim() !== ''
	);

	// The items chosen, and any charge set by hand, at 0 too: the server adds the charges that go with the items
	// unless they are named, so a charge set to 0 is sent as 0, to be kept back (PLAN 1158).
	const charges = chargePositions( order );
	const named = Object.entries( quantities )
		.filter(
			( [ position, count ] ) =>
				count > 0 || charges.includes( Number( position ) )
		)
		.map( ( [ line, count ] ) => ( {
			line: Number( line ),
			quantity: count,
		} ) );
	const items = named.some( ( { quantity } ) => quantity > 0 );
	const chosen = items || shipping;
	// What they are worth is the server's answer, as a return of them would give back (PLAN 1133).
	const worth = useServer< RefundWorth >(
		orderKeys.part( order.number, 'refund-worth', named, shipping ),
		() => fetchRefundWorth( order.number, { lines: named, shipping } ),
		{ enabled: chosen, keepPrevious: true, onError }
	).data;

	if ( state === null ) {
		return <Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />;
	}
	if ( ! state.paid && state.refunds.length === 0 ) {
		return null;
	}

	const refundable = Number( state.refundable );
	const decimals = amountDecimals( order.currency );
	let suggested = '0';
	if ( chosen ) {
		suggested =
			worth === undefined
				? ''
				: ( roundDecimal( worth.amount, decimals ) ?? worth.amount );
	}
	const value = amount ?? suggested;
	// What goes back of a line: as chosen, or for a charge not set by hand, as much as goes with its items.
	const going = ( position: number ) => {
		const set = quantities[ position ] ?? 0;
		if (
			set > 0 ||
			! chosen ||
			( position in quantities && charges.includes( position ) )
		) {
			return set;
		}
		return (
			worth?.lines.find( ( line ) => line.line === position )?.quantity ??
			0
		);
	};
	const throughProvider = state.provider !== null && how === 'provider';

	const clear = () => {
		setQuantities( {} );
		setShipping( false );
		setAmount( null );
		setReason( '' );
	};
	const run = ( work: Promise< OrderRefunds >, message: string ) => {
		setBusy( true );
		work.then( ( fresh ) => {
			remember( refundsKey, fresh );
			clear();
			setOpen( false );
			onRefunded( message );
		} )
			.catch( ( error: unknown ) => {
				// A refund that waits for the provider shows in the list.
				void reload( refundsKey );
				onError( error );
			} )
			.finally( () => setBusy( false ) );
	};
	const submit = () =>
		run(
			refundOrder( order.number, {
				amount: value,
				lines: named,
				shipping,
				restock: items && restock,
				reason,
				outside:
					outside ||
					( state.provider === null && how === 'provider' ),
				store_credit: how === 'store_credit',
			} ),
			sprintf(
				/* translators: %s: amount */
				__( '%s was refunded.', 'orillacart' ),
				money( value, order.currency )
			)
		);

	return (
		<Card className="oc-section orillacart-card">
			{ confirmation }
			<CardHeader>
				<h2>{ __( 'Refunds', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				{ state.refunds.length > 0 && (
					<ul className="orillacart-refunds">
						{ state.refunds.map( ( refund ) => (
							<li key={ refund.id }>
								<RefundRow
									refund={ refund }
									order={ order }
									provider={ state.provider }
								/>
								{ refund.status === 'pending' && (
									<Flex justify="flex-start">
										<Button
											variant="secondary"
											isBusy={ busy }
											disabled={ busy }
											onClick={ () =>
												run(
													retryRefund( refund.id ),
													__(
														'The refund went through.',
														'orillacart'
													)
												)
											}
										>
											{ __( 'Try again', 'orillacart' ) }
										</Button>
										<Button
											variant="tertiary"
											isDestructive
											disabled={ busy }
											onClick={ () =>
												run(
													giveUpRefund( refund.id ),
													__(
														'The refund was given up.',
														'orillacart'
													)
												)
											}
										>
											{ __(
												'Give up (it did not go through)',
												'orillacart'
											) }
										</Button>
									</Flex>
								) }
							</li>
						) ) }
					</ul>
				) }
				{ ( state.surplus ?? [] ).map( ( payment ) => (
					<SurplusRow
						key={ payment.id }
						payment={ payment }
						busy={ busy }
						onGiveBack={ () =>
							confirm(
								sprintf(
									/* translators: 1: amount, 2: payment method */
									__(
										'Give %1$s back to the customer through %2$s? The money leaves at once; the order stays as it is.',
										'orillacart'
									),
									money( payment.left, payment.currency ),
									payment.method
								),
								() =>
									run(
										giveBackPayment( payment.id ),
										__(
											'The second payment was given back.',
											'orillacart'
										)
									),
								__( 'Give it back', 'orillacart' )
							)
						}
					/>
				) ) }
				{ refundable > 0 &&
					state.paid &&
					may( 'orillacart_refunds' ) && (
						<>
							<Flex wrap>
								<FlexItem>
									{ sprintf(
										/* translators: %s: amount */
										__(
											'%s is left to refund.',
											'orillacart'
										),
										money(
											state.refundable,
											order.currency
										)
									) }
								</FlexItem>
								{ ! open && (
									<FlexItem>
										<Button
											variant="secondary"
											onClick={ () => setOpen( true ) }
										>
											{ __( 'Refund…', 'orillacart' ) }
										</Button>
									</FlexItem>
								) }
							</Flex>
							{ open && (
								<>
									{ byQuantity( order ).map(
										( { line, position } ) => {
											const left =
												line.quantity -
												line.refunded_quantity;
											if ( left <= 0 ) {
												return null;
											}
											return (
												<TextControl
													__next40pxDefaultSize
													key={ position }
													type="number"
													min={ 0 }
													max={ left }
													label={ sprintf(
														/* translators: 1: product, 2: items left to refund */
														__(
															'%1$s: items to refund (of %2$d)',
															'orillacart'
														),
														line.name,
														left
													) }
													value={ String(
														going( position )
													) }
													onChange={ ( count ) => {
														const changed = {
															...quantities,
															[ position ]:
																Math.max(
																	0,
																	Math.min(
																		left,
																		Math.floor(
																			Number(
																				count
																			) ||
																				0
																		)
																	)
																),
														};
														// An item's deposit follows it (the server adds it); a charge set
														// by hand stays as set until the items change again.
														setQuantities(
															line.type ===
																'charge'
																? changed
																: itemsAlone(
																		order,
																		changed
																	)
														);
														setAmount( null );
													} }
												/>
											);
										}
									) }
									{ order.shipping !== null &&
										! order.shipping_refunded && (
											<CheckboxControl
												label={ sprintf(
													/* translators: %s: shipping charge */
													__(
														'Refund the shipping (%s)',
														'orillacart'
													),
													money(
														decimal(
															Number(
																order.shipping_total
															) +
																( order.prices_include_tax
																	? 0
																	: Number(
																			order.shipping_tax
																		) ),
															decimals
														),
														order.currency
													)
												) }
												checked={ shipping }
												onChange={ ( on ) => {
													setShipping( on );
													setAmount( null );
												} }
											/>
										) }
									<MoneyControl
										label={ __(
											'Amount to refund',
											'orillacart'
										) }
										help={ __(
											'What the items and shipping you chose are worth, as a return of them would give back: tax, coupons and deposits included. Change it to keep a fee, or refund an amount alone as a goodwill gesture.',
											'orillacart'
										) }
										value={ value }
										decimals={ decimals }
										onChange={ setAmount }
									/>
									<TextControl
										__next40pxDefaultSize
										label={ __(
											'Reason (for the history)',
											'orillacart'
										) }
										value={ reason }
										onChange={ setReason }
									/>
									{ items && (
										<CheckboxControl
											label={ __(
												'Put the refunded items back in stock',
												'orillacart'
											) }
											checked={ restock }
											onChange={ setRestock }
										/>
									) }
									<RadioControl
										label={ __(
											'How the money goes back',
											'orillacart'
										) }
										selected={ how }
										options={ [
											state.provider !== null
												? {
														value: 'provider',
														label: sprintf(
															/* translators: %s: payment method, such as PayPal */
															__(
																'Through %s',
																'orillacart'
															),
															state.provider
														),
													}
												: {
														value: 'provider',
														label: sprintf(
															/* translators: %s: payment method */
															__(
																'I gave it back outside the shop, as %s cannot from here: only record it',
																'orillacart'
															),
															order.payment_name ||
																__(
																	'this payment method',
																	'orillacart'
																)
														),
													},
											...( state.provider !== null
												? [
														{
															value: 'outside',
															label: __(
																'I gave it back outside the shop: only record it',
																'orillacart'
															),
														},
													]
												: [] ),
											// A test order gives no money to spend in the shop (design 62).
											...( order.test
												? []
												: [
														{
															value: 'store_credit',
															label:
																order.customer_id !==
																null
																	? __(
																			'As store credit, to spend in the shop',
																			'orillacart'
																		)
																	: sprintf(
																			/* translators: %s: email address */
																			__(
																				'As a gift card, sent to %s',
																				'orillacart'
																			),
																			order.email
																		),
														},
													] ),
										] }
										onChange={ ( choice ) =>
											setHow( choice as typeof how )
										}
									/>
									<Button
										variant="primary"
										isBusy={ busy }
										disabled={
											busy ||
											! ( Number( value ) > 0 ) ||
											Number( value ) > refundable
										}
										onClick={ () => {
											const amountShown = money(
												value,
												order.currency
											);
											let question: string = sprintf(
												/* translators: %s: amount */
												__(
													'Record that %s was given back outside the shop? No money moves from here; the order shows it refunded.',
													'orillacart'
												),
												amountShown
											);
											if ( throughProvider ) {
												question = sprintf(
													/* translators: 1: amount, 2: payment method */
													__(
														'Give %1$s back to the customer through %2$s? The money leaves at once.',
														'orillacart'
													),
													amountShown,
													state.provider ?? ''
												);
											} else if (
												how === 'store_credit'
											) {
												question = sprintf(
													/* translators: 1: amount, 2: the customer's email */
													__(
														'Give %1$s back as a gift card or store credit for %2$s? It can be spent at once.',
														'orillacart'
													),
													amountShown,
													order.email
												);
											}
											confirm(
												question,
												submit,
												__( 'Refund', 'orillacart' )
											);
										} }
									>
										{ throughProvider
											? sprintf(
													/* translators: 1: amount, 2: payment method */
													__(
														'Refund %1$s through %2$s',
														'orillacart'
													),
													money(
														value,
														order.currency
													),
													state.provider ?? ''
												)
											: sprintf(
													/* translators: %s: amount */
													__(
														'Record a refund of %s',
														'orillacart'
													),
													money(
														value,
														order.currency
													)
												) }
									</Button>
									<Button
										variant="tertiary"
										disabled={ busy }
										onClick={ () => {
											clear();
											setOpen( false );
										} }
									>
										{ __( 'Cancel', 'orillacart' ) }
									</Button>
								</>
							) }
						</>
					) }
			</CardBody>
		</Card>
	);
}

/**
 * A second payment the order did not need, and a button to give it back through its provider.
 *
 * @param props            The row's properties.
 * @param props.payment    The payment.
 * @param props.busy       Whether something is being sent.
 * @param props.onGiveBack Asks to give it back.
 */
function SurplusRow( {
	payment,
	busy,
	onGiveBack,
}: {
	payment: SurplusPayment;
	busy: boolean;
	onGiveBack: () => void;
} ) {
	const left = Number( payment.left ) > 0;
	let help: string = __(
		'Nothing is left of it: it was given back.',
		'orillacart'
	);
	if ( left ) {
		help = payment.given_back_here
			? __(
					'The order was paid by another payment: give this one back.',
					'orillacart'
				)
			: __(
					'The order was paid by another payment. Give this one back at the provider: the shop records it when the provider tells of it.',
					'orillacart'
				);
	}
	return (
		<div className="orillacart-refunds__surplus">
			<p>
				<strong>
					{ sprintf(
						/* translators: 1: amount, 2: payment method, 3: amount left to give back */
						__(
							'A second payment of %1$s through %2$s (%3$s left)',
							'orillacart'
						),
						money( payment.amount, payment.currency ),
						payment.method,
						money( payment.left, payment.currency )
					) }
				</strong>
				{ payment.reference !== null && ` · ${ payment.reference }` }
				<br />
				<small>{ help }</small>
			</p>
			{ left && payment.given_back_here && (
				<Button
					variant="secondary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ onGiveBack }
				>
					{ __( 'Give this payment back', 'orillacart' ) }
				</Button>
			) }
		</div>
	);
}

function RefundRow( {
	refund,
	order,
	provider,
}: {
	refund: Refund;
	order: Order;
	provider: string | null;
} ) {
	const named = byQuantity( order );
	const items = refund.lines.flatMap( ( { line: place, quantity } ) =>
		named
			.filter( ( { position } ) => position === place )
			.map( ( { line } ) => `${ line.name } × ${ quantity }` )
	);
	if ( refund.shipping ) {
		items.push( __( 'shipping', 'orillacart' ) );
	}
	const how =
		refund.method === 'provider' && provider !== null
			? sprintf(
					/* translators: %s: payment method */
					__( 'through %s', 'orillacart' ),
					provider
				)
			: METHOD_LABELS[ refund.method ];

	return (
		<Flex align="flex-start" wrap>
			<FlexItem isBlock>
				<strong>{ money( refund.amount, refund.currency ) }</strong>{ ' ' }
				{ how }
				{ refund.surplus === true && (
					<>
						<Dot />
						{ __(
							'a second payment given back; the order is as it was',
							'orillacart'
						) }
					</>
				) }
				{ refund.status === 'pending' && (
					<strong className="orillacart-refunds__pending">
						{ ' ' }
						{ __( '— waiting for the provider', 'orillacart' ) }
					</strong>
				) }
				{ refund.status === 'failed' && (
					<strong className="orillacart-refunds__failed">
						{ ' ' }
						{ __( '— not refunded', 'orillacart' ) }
					</strong>
				) }
				{ refund.status === 'accepted' && (
					<strong className="orillacart-refunds__pending">
						{ ' ' }
						{ __(
							'— the provider is still sending the money',
							'orillacart'
						) }
					</strong>
				) }
				<br />
				<small>
					{ when( refund.created_at ) }
					{ items.length > 0 && ` · ${ items.join( ', ' ) }` }
					{ refund.restock && (
						<>
							<Dot />
							{ __( 'back in stock', 'orillacart' ) }
						</>
					) }
					{ refund.provider_reference !== null &&
						` · ${ refund.provider_reference }` }
				</small>
				{ refund.reason !== '' && (
					<>
						<br />
						<small>{ refund.reason }</small>
					</>
				) }
				{ refund.error !== null && refund.status !== 'done' && (
					<>
						<br />
						<small className="orillacart-refunds__failed">
							{ refund.error }
						</small>
					</>
				) }
			</FlexItem>
		</Flex>
	);
}
