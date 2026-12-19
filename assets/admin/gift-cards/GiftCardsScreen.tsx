import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	Notice,
	SearchControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { money } from '../shared/money';
import { errorMessage } from '../shared/api';
import { ProductTokens } from '../shared/CatalogTokens';
import { MoneyControl } from '../shared/MoneyControl';
import { useConfirm } from '../shared/useConfirm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { reload, remember, useSearch, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { useIntent } from '../shared/useIntent';
import {
	adjustGiftCard,
	changeGiftCard,
	fetchGiftCard,
	fetchGiftCards,
	fetchGiftCardSettings,
	type GiftCardDetail,
	giftCardKeys,
	type GiftCardSettings,
	type IssuedGiftCard,
	issueGiftCard,
	newGiftCardCode,
	saveGiftCardSettings,
} from './api';
import { AdjustForm, BalanceEntries } from '../balances/BalanceCard';
import { fromLocal, shopDate } from '../shared/dates';
import { Badge, Page } from '../shared/ui';

type Message = { status: 'success' | 'error'; text: string } | null;

const NEW_CARD = { amount: '', name: '', email: '', text: '', expires: '' };

/**
 * Shop → Gift cards: the cards the shop gave or sold, what each has left and every change of it; making one and
 * sending its code; and which products sell as gift cards.
 */
export function GiftCardsScreen() {
	const [ message, setMessage ] = useState< Message >( null );
	const [ issued, setIssued ] = useState< IssuedGiftCard | null >( null );
	const [ selected, setSelectedNow ] = useState< number | null >( null );
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setSelected = ( next: Parameters< typeof setSelectedNow >[ 0 ] ) =>
		next !== selected && guard( () => setSelectedNow( next ) );
	const fail = ( failure: unknown ) =>
		setMessage( { status: 'error', text: errorMessage( failure ) } );
	const shown = ( made: IssuedGiftCard ) => {
		setIssued( made );
		// The card open may have a change to its balance typed: asked about, as opening any other card is. The same
		// card stays open, read again in place, and keeps what is typed.
		setSelected( made.card.id ?? null );
		if ( made.card.id !== null ) {
			void reload( giftCardKeys.detail( made.card.id ) );
		}
		void reload( giftCardKeys.lists );
	};

	return (
		<Page title={ __( 'Gift cards', 'orillacart' ) }>
			{ leaving }
			{ message !== null && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }
			{ issued !== null && (
				<Notice status="success" onRemove={ () => setIssued( null ) }>
					<p>
						{ issued.sent
							? sprintf(
									/* translators: %s: email address */
									__(
										'The code went to %s. Copy it now if you need it: it is not shown again.',
										'orillacart'
									),
									issued.card.recipient_email
								)
							: __(
									'Copy the code now and give it to whom the card is for: it is not shown again.',
									'orillacart'
								) }
					</p>
					<code className="orillacart-gift-card-code">
						{ issued.code }
					</code>
				</Notice>
			) }
			<IssueCard onIssued={ shown } onError={ fail } />
			{ selected !== null && (
				<Guarded>
					<DetailCard
						key={ selected }
						id={ selected }
						onClose={ () => setSelected( null ) }
						onNewCode={ shown }
						onError={ fail }
					/>
				</Guarded>
			) }
			<ListCard onSelect={ setSelected } onError={ fail } />
			<SettingsCard
				onSaved={ () =>
					setMessage( {
						status: 'success',
						text: __( 'Gift card settings saved.', 'orillacart' ),
					} )
				}
				onError={ fail }
			/>
		</Page>
	);
}

function IssueCard( {
	onIssued,
	onError,
}: {
	onIssued: ( made: IssuedGiftCard ) => void;
	onError: ( failure: unknown ) => void;
} ) {
	const form = useForm( NEW_CARD, { onError } );
	const { draft, busy } = form;
	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ __( 'Make a gift card', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						void form
							.save(
								( sent ) =>
									issueGiftCard( {
										amount: sent.amount,
										recipient_name: sent.name,
										recipient_email: sent.email,
										message: sent.text,
										// The end of the day in the shop's time zone, not the browser's.
										expires_at:
											sent.expires === ''
												? null
												: fromLocal(
														`${ sent.expires }T23:59`
													),
									} ),
								{ form: () => NEW_CARD }
							)
							.then( ( made ) => made && onIssued( made ) );
					} }
				>
					<Flex align="flex-start" wrap>
						<FlexItem>
							<MoneyControl
								label={ __( 'Worth', 'orillacart' ) }
								value={ draft.amount }
								onChange={ ( amount ) =>
									form.edit( 'amount', amount )
								}
							/>
						</FlexItem>
						<FlexItem isBlock>
							<TextControl
								__next40pxDefaultSize
								label={ __( 'For (name)', 'orillacart' ) }
								value={ draft.name }
								onChange={ ( name ) =>
									form.edit( 'name', name )
								}
							/>
						</FlexItem>
						<FlexItem isBlock>
							<TextControl
								__next40pxDefaultSize
								type="email"
								label={ __( 'Their email', 'orillacart' ) }
								help={ __(
									'The code goes there. Without one, give it yourself.',
									'orillacart'
								) }
								value={ draft.email }
								onChange={ ( email ) =>
									form.edit( 'email', email )
								}
							/>
						</FlexItem>
						<FlexItem>
							<TextControl
								__next40pxDefaultSize
								type="date"
								label={ __(
									'Use by (optional)',
									'orillacart'
								) }
								help={ __(
									'Empty: as the settings below say.',
									'orillacart'
								) }
								value={ draft.expires }
								onChange={ ( expires ) =>
									form.edit( 'expires', expires )
								}
							/>
						</FlexItem>
					</Flex>
					<TextareaControl
						label={ __( 'Message (optional)', 'orillacart' ) }
						value={ draft.text }
						onChange={ ( text ) => form.edit( 'text', text ) }
						rows={ 2 }
					/>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy || draft.amount === '' }
					>
						{ __( 'Make the gift card', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}

function ListCard( {
	onSelect,
	onError,
}: {
	onSelect: ( id: number ) => void;
	onError: ( failure: unknown ) => void;
} ) {
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	// Only the answer for the words typed last shows, not an older one that came back late.
	const found =
		useSearch(
			giftCardKeys.list( { page } ),
			search,
			( words ) => fetchGiftCards( { search: words, page } ),
			{ onError }
		).data ?? null;

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ __( 'Gift cards', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<SearchControl
					__nextHasNoMarginBottom
					label={ __(
						'Search by whom it is for, or the last four characters of the code',
						'orillacart'
					) }
					value={ search }
					onChange={ ( value ) => {
						setSearch( value );
						setPage( 1 );
					} }
				/>
				{ found !== null && found.cards.length === 0 && (
					<p>{ __( 'No gift cards yet.', 'orillacart' ) }</p>
				) }
				{ found !== null && found.cards.length > 0 && (
					<table className="oc-table">
						<thead>
							<tr>
								<th>{ __( 'Card', 'orillacart' ) }</th>
								<th>{ __( 'For', 'orillacart' ) }</th>
								<th>{ __( 'Left', 'orillacart' ) }</th>
								<th>{ __( 'Use by', 'orillacart' ) }</th>
								<th>{ __( 'Made', 'orillacart' ) }</th>
							</tr>
						</thead>
						<tbody>
							{ found.cards.map( ( card ) => (
								<tr key={ card.id ?? card.label }>
									<td>
										<Button
											variant="link"
											onClick={ () =>
												card.id !== null &&
												onSelect( card.id )
											}
										>
											{ card.label }
										</Button>
										{ ! card.active && (
											<>
												{ ' ' }
												<Badge>
													{ __(
														'Off',
														'orillacart'
													) }
												</Badge>
											</>
										) }
									</td>
									<td>
										{ card.recipient_name ||
											card.recipient_email ||
											'—' }
									</td>
									<td>
										{ money( card.balance, card.currency ) }{ ' ' }
										/{ ' ' }
										{ money( card.initial, card.currency ) }
									</td>
									<td>
										{ card.expires_at === null
											? '—'
											: shopDate( card.expires_at ) }
									</td>
									<td>
										{ card.order_id === null
											? __( 'By the shop', 'orillacart' )
											: sprintf(
													/* translators: %d: order number */
													__(
														'Bought, order #%d',
														'orillacart'
													),
													card.order_id
												) }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
				{ found !== null && found.pages > 1 && (
					<Flex justify="flex-start">
						<Button
							variant="secondary"
							disabled={ page <= 1 }
							onClick={ () => setPage( page - 1 ) }
						>
							{ __( 'Newer', 'orillacart' ) }
						</Button>
						<Button
							variant="secondary"
							disabled={ page >= found.pages }
							onClick={ () => setPage( page + 1 ) }
						>
							{ __( 'Older', 'orillacart' ) }
						</Button>
					</Flex>
				) }
			</CardBody>
		</Card>
	);
}

function DetailCard( {
	id,
	onClose,
	onNewCode,
	onError,
}: {
	id: number;
	onClose: () => void;
	onNewCode: ( made: IssuedGiftCard ) => void;
	onError: ( failure: unknown ) => void;
} ) {
	const key = giftCardKeys.detail( id );
	const detail = useServer( key, () => fetchGiftCard( id ), {
		onError,
	} ).data;
	if ( detail === undefined ) {
		return null;
	}
	return (
		<Detail
			id={ id }
			detail={ detail }
			onClose={ onClose }
			onNewCode={ onNewCode }
			onError={ onError }
		/>
	);
}

/**
 * The card read: changed in place, so a change to its balance typed stays while it is switched off or on.
 *
 * @param props
 * @param props.id        The card.
 * @param props.detail    The card and its changes, as last read or saved.
 * @param props.onClose   Closes it.
 * @param props.onNewCode Receives the new code made for it.
 * @param props.onError   Receives a failure.
 */
function Detail( {
	id,
	detail,
	onClose,
	onNewCode,
	onError,
}: {
	id: number;
	detail: GiftCardDetail;
	onClose: () => void;
	onNewCode: ( made: IssuedGiftCard ) => void;
	onError: ( failure: unknown ) => void;
} ) {
	const key = giftCardKeys.detail( id );
	const [ confirmation, confirm ] = useConfirm();
	const card = detail.card;
	const changed = ( next: GiftCardDetail ) => {
		remember( key, next );
		void reload( giftCardKeys.lists );
	};
	// The tick shows at once; a second tick before the answer is sent after it.
	const [ active, toggle ] = useIntent(
		card.active,
		( on ) =>
			changeGiftCard( id, {
				active: on,
				expires_at: card.expires_at,
			} ).then( ( saved ) => saved.active ),
		{
			onSaved: ( on ) =>
				changed( { ...detail, card: { ...card, active: on } } ),
			onError,
		}
	);
	return (
		<Card className="orillacart-card">
			{ confirmation }
			<CardHeader>
				<h2>{ card.label }</h2>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Close', 'orillacart' ) }
				</Button>
			</CardHeader>
			<CardBody>
				<p>
					{ sprintf(
						/* translators: 1: what is left, 2: what it was worth */
						__( '%1$s left of %2$s.', 'orillacart' ),
						money( card.balance, card.currency ),
						money( card.initial, card.currency )
					) }{ ' ' }
					{ card.recipient_email !== '' &&
						sprintf(
							/* translators: %s: email address */
							__( 'For %s.', 'orillacart' ),
							card.recipient_email
						) }
				</p>
				<Flex align="flex-end" wrap>
					<FlexItem>
						<CheckboxControl
							label={ __( 'Pays for orders', 'orillacart' ) }
							checked={ active }
							onChange={ ( on ) => toggle( () => on ) }
						/>
					</FlexItem>
					<FlexItem>
						<Button
							variant="secondary"
							onClick={ () =>
								confirm(
									__(
										'Make a new code for this card? The old one pays no more, and the new one goes to whom the card is for.',
										'orillacart'
									),
									() => {
										newGiftCardCode( id )
											.then( onNewCode )
											.catch( onError );
									},
									__( 'Make a new code', 'orillacart' )
								)
							}
						>
							{ __( 'Send a new code', 'orillacart' ) }
						</Button>
					</FlexItem>
				</Flex>
				<h3>{ __( 'Its balance', 'orillacart' ) }</h3>
				<AdjustForm
					onAdjust={ ( change ) =>
						adjustGiftCard( id, change )
							.then( changed )
							.catch( ( failure: unknown ) => {
								onError( failure );
								throw failure;
							} )
					}
				/>
				<BalanceEntries detail={ detail } />
			</CardBody>
		</Card>
	);
}

function SettingsCard( {
	onSaved,
	onError,
}: {
	onSaved: () => void;
	onError: ( failure: unknown ) => void;
} ) {
	const saved = useServer( giftCardKeys.settings, fetchGiftCardSettings, {
		onError,
	} ).data;
	if ( saved === undefined ) {
		return null;
	}
	return (
		<SettingsForm saved={ saved } onSaved={ onSaved } onError={ onError } />
	);
}

function SettingsForm( {
	saved,
	onSaved,
	onError,
}: {
	saved: GiftCardSettings;
	onSaved: () => void;
	onError: ( failure: unknown ) => void;
} ) {
	const form = useForm( saved, { onError } );
	const { draft: settings, busy } = form;
	const setSettings = form.set;
	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ __( 'Selling gift cards', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						void form
							.save( saveGiftCardSettings, {
								form: ( answer ) => answer,
							} )
							.then( ( answer ) => {
								if ( answer !== undefined ) {
									remember( giftCardKeys.settings, answer );
									onSaved();
								}
							} );
					} }
				>
					<ProductTokens
						label={ __(
							'Products sold as gift cards',
							'orillacart'
						) }
						help={ __(
							'Once an order is paid, each of these it holds becomes a gift card worth what the customer paid for it, emailed to the customer to give on. Make them virtual and without tax: tax is charged when the card is spent.',
							'orillacart'
						) }
						ids={ settings.product_ids }
						onChange={ ( ids ) =>
							setSettings( { ...settings, product_ids: ids } )
						}
						onError={ onError }
					/>
					<TextControl
						__next40pxDefaultSize
						type="number"
						min={ 1 }
						max={ 120 }
						label={ __( 'A card lasts (months)', 'orillacart' ) }
						help={ __(
							"From when it is made, for cards sold and given. Empty: for ever. Some countries set the least a gift card must last. Refunds given as a gift card or store credit never expire: they are the customer's money.",
							'orillacart'
						) }
						value={
							settings.valid_months === null
								? ''
								: String( settings.valid_months )
						}
						onChange={ ( value ) =>
							setSettings( {
								...settings,
								valid_months:
									value === ''
										? null
										: Math.max( 1, Number( value ) ),
							} )
						}
					/>
					<CheckboxControl
						label={ __(
							'Gift cards are bought with money only',
							'orillacart'
						) }
						help={ __(
							'Gift cards and store credit do not pay for an order holding a gift card: store credit is the customer’s own, and a card bought with it could be spent by anyone.',
							'orillacart'
						) }
						checked={ settings.paid_with_money_only }
						onChange={ ( checked ) =>
							setSettings( {
								...settings,
								paid_with_money_only: checked,
							} )
						}
					/>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
