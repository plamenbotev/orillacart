import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	RadioControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	fetchReturns,
	type ItemReturn,
	moveReturn,
	orderKeys,
	type Order,
	type OrderReturns,
} from './api';
import { money } from '../shared/money';
import { useConfirm } from '../shared/useConfirm';
import { useServer } from '../shared/query';
import { useUnsavedChanges } from '../shared/useUnsavedChanges';

const STATUS: Record< ItemReturn[ 'status' ], string > = {
	requested: __( 'Asked for', 'orillacart' ),
	approved: __( 'Approved: on its way back', 'orillacart' ),
	refused: __( 'Refused', 'orillacart' ),
	received: __( 'Came back', 'orillacart' ),
	refunding: __(
		'Refunded: the provider is sending the money',
		'orillacart'
	),
	refunded: __( 'Refunded', 'orillacart' ),
};

/** What the customer said of a withdrawal declared with only the order's number and email. */
const PROOF: Record< NonNullable< ItemReturn[ 'proof' ] >, string > = {
	missing: __(
		'Not confirmed by email: anyone who knows the order’s number and email could have sent it. It counts all the same; check with the customer before you stop a shipment or refund.',
		'orillacart'
	),
	given: __( 'The customer confirmed it by email.', 'orillacart' ),
	denied: __(
		'The customer says they did not send it. Ask them before you act on it.',
		'orillacart'
	),
};

/**
 * The items customers asked to send back: approve or refuse each with an answer they read, say when the items came
 * back, and refund them: through the payment provider, as made outside the shop, or as store credit, the items back
 * in stock unless they came back broken. Shown when the order has returns.
 *
 * @param props           The card's properties.
 * @param props.order     The order.
 * @param props.onChanged Told when a return moved on, as the order follows a refund.
 * @param props.onError   Receives what went wrong.
 */
export function ReturnsCard( {
	order,
	onChanged,
	onError,
}: {
	order: Order;
	onChanged: () => void;
	onError: ( error: unknown ) => void;
} ) {
	// One of the order's parts: read again whenever the order is saved or read again.
	const returns = useServer< OrderReturns >(
		orderKeys.part( order.number, 'returns' ),
		() => fetchReturns( order.number ),
		{ onError }
	);
	const state = returns.data ?? null;
	const [ busy, setBusy ] = useState( false );

	if ( state === null || state.returns.length === 0 ) {
		return null;
	}
	const run = ( work: Promise< unknown > ) => {
		setBusy( true );
		work.then( () => {
			onChanged();
			returns.reload();
		} )
			.catch( onError )
			.finally( () => setBusy( false ) );
	};

	return (
		<Card className="oc-section orillacart-card">
			<CardHeader>
				<h2>{ __( 'Returns', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				{ state.returns.map( ( itemReturn ) => (
					<ReturnRow
						key={ itemReturn.id }
						itemReturn={ itemReturn }
						order={ order }
						busy={ busy }
						run={ run }
					/>
				) ) }
			</CardBody>
		</Card>
	);
}

/**
 * What the shop is to know of a download someone withdraws from: whether they have it, and whether the right to
 * withdraw from it is gone.
 *
 * @param item The item and what was known at the time of withdrawal.
 */
function downloaded( item: ItemReturn[ 'items' ][ number ] ): string {
	const { name, downloads: times } = item;
	if ( times === null ) {
		return '';
	}
	if ( times === 0 ) {
		return sprintf(
			/* translators: %s: the item's name */
			__(
				'“%s” was not downloaded: the customer may withdraw from it.',
				'orillacart'
			),
			name
		);
	}
	if ( item.download_timing_unknown ) {
		return sprintf(
			/* translators: 1: the item's name, 2: how many times */
			_n(
				'“%1$s” was downloaded %2$d time in total. The shop cannot tell whether the download started before the withdrawal. Check the timing before deciding on a refund.',
				'“%1$s” was downloaded %2$d times in total. The shop cannot tell whether the download started before the withdrawal. Check the timing before deciding on a refund.',
				times,
				'orillacart'
			),
			name,
			times
		);
	}
	return item.withdrawal_lost
		? sprintf(
				/* translators: 1: the item's name, 2: how many times */
				_n(
					'“%1$s” was downloaded %2$d time in total. The first download started before the withdrawal. The customer agreed to immediate delivery and accepted losing the right to withdraw, so you need not refund it.',
					'“%1$s” was downloaded %2$d times in total. The first download started before the withdrawal. The customer agreed to immediate delivery and accepted losing the right to withdraw, so you need not refund it.',
					times,
					'orillacart'
				),
				name,
				times
			)
		: sprintf(
				/* translators: 1: the item's name, 2: how many times */
				_n(
					'“%1$s” was downloaded %2$d time in total. The right to withdraw from it stands all the same.',
					'“%1$s” was downloaded %2$d times in total. The right to withdraw from it stands all the same.',
					times,
					'orillacart'
				),
				name,
				times
			);
}

function ReturnRow( {
	itemReturn,
	order,
	busy,
	run,
}: {
	itemReturn: ItemReturn;
	order: Order;
	busy: boolean;
	run: ( work: Promise< unknown > ) => void;
} ) {
	const currency = order.currency;
	const [ answer, setAnswer ] = useState( '' );
	// An answer typed and not sent: leaving asks first.
	useUnsavedChanges(
		itemReturn.status === 'requested' && answer.trim() !== ''
	);
	const [ how, setHow ] = useState< 'provider' | 'outside' | 'store_credit' >(
		'provider'
	);
	// What came back broken is not sold again, unless the shop says so.
	const [ restock, setRestock ] = useState( itemReturn.reason !== 'damaged' );
	const [ confirmation, confirm ] = useConfirm();
	const amount = money( itemReturn.amount, currency );
	const refund = () =>
		run(
			moveReturn( itemReturn.id, 'refund', {
				outside: how === 'outside',
				store_credit: how === 'store_credit',
				restock,
			} )
		);

	return (
		<div className="orillacart-return">
			<p>
				<strong>
					{ itemReturn.items
						.map(
							( item ) => `${ item.quantity } × ${ item.name }`
						)
						.join( ', ' ) }
				</strong>{ ' ' }
				— { STATUS[ itemReturn.status ] }. { itemReturn.reason_label }
				{ itemReturn.comment !== '' && `: “${ itemReturn.comment }”` }
			</p>
			{ itemReturn.proof !== null && (
				<p>{ PROOF[ itemReturn.proof ] }</p>
			) }
			{ itemReturn.reason === 'withdrawal' &&
				itemReturn.items.map(
					( item ) =>
						item.downloads !== null && (
							<p key={ item.line }>{ downloaded( item ) }</p>
						)
				) }
			{ itemReturn.answer !== '' && (
				<p className="description">{ itemReturn.answer }</p>
			) }
			{ itemReturn.status === 'requested' && (
				<>
					<TextareaControl
						label={ __( 'Answer for the customer', 'orillacart' ) }
						help={ __(
							'To approve: where and how to send the items. To refuse: why.',
							'orillacart'
						) }
						value={ answer }
						onChange={ setAnswer }
					/>
					<Flex justify="flex-start">
						<Button
							variant="primary"
							disabled={ busy }
							onClick={ () =>
								run(
									moveReturn( itemReturn.id, 'approve', {
										answer,
									} )
								)
							}
						>
							{ __( 'Approve', 'orillacart' ) }
						</Button>
						<Button
							variant="secondary"
							isDestructive
							disabled={ busy || answer.trim() === '' }
							onClick={ () =>
								run(
									moveReturn( itemReturn.id, 'refuse', {
										answer,
									} )
								)
							}
						>
							{ __( 'Refuse', 'orillacart' ) }
						</Button>
					</Flex>
				</>
			) }
			{ ( itemReturn.status === 'requested' ||
				itemReturn.status === 'approved' ) && (
				<Button
					variant="secondary"
					disabled={ busy }
					onClick={ () =>
						run( moveReturn( itemReturn.id, 'receive' ) )
					}
				>
					{ __( 'The items came back', 'orillacart' ) }
				</Button>
			) }
			{ itemReturn.status === 'received' && (
				<>
					{ confirmation }
					<RadioControl
						label={ __( 'Give the money back', 'orillacart' ) }
						selected={ how }
						options={ [
							{
								value: 'provider',
								label: __(
									'The way the customer paid',
									'orillacart'
								),
							},
							{
								value: 'outside',
								label: __(
									'I gave it back outside the shop: only record it',
									'orillacart'
								),
							},
							// A test order gives no money to spend in the shop (design 62).
							...( order.test
								? []
								: [
										{
											value: 'store_credit',
											label:
												order.customer_id !== null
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
					<CheckboxControl
						label={ __(
							'Put the items back in stock',
							'orillacart'
						) }
						help={ __(
							'Leave it off for items that came back broken.',
							'orillacart'
						) }
						checked={ restock }
						onChange={ setRestock }
					/>
					<Flex align="center" justify="flex-start">
						<FlexItem>
							<Button
								variant="primary"
								disabled={ busy }
								onClick={ () =>
									confirm(
										sprintf(
											/* translators: %s: an amount of money */
											__(
												'Give %s back to the customer for these items?',
												'orillacart'
											),
											amount
										),
										refund,
										__( 'Refund', 'orillacart' )
									)
								}
							>
								{ sprintf(
									/* translators: %s: an amount of money */
									__( 'Refund %s', 'orillacart' ),
									amount
								) }
							</Button>
						</FlexItem>
					</Flex>
				</>
			) }
		</div>
	);
}
