import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	FormTokenField,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { DataViews, type Field, type View } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { type Coupon, deleteCoupon, fetchAllCoupons } from '../coupons/api';
import {
	CouponForm,
	couponFields,
	discountLabel,
} from '../discounts/CouponForm';
import { errorMessage } from '../shared/api';
import {
	fetchTerms,
	type Named,
	ProductTokens,
	TermTokens,
} from '../shared/CatalogTokens';
import { fromLocal, toLocal } from '../shared/dates';
import { useConfirm } from '../shared/useConfirm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import {
	type CustomerGroup,
	deleteRule,
	fetchGroups,
	fetchRules,
	NEW_RULE,
	priceRuleKeys,
	type PriceRule,
	type PriceRuleFields,
	saveRule,
	type Tier,
	type TierKind,
	TIER_KINDS,
} from './api';
import { DecimalControl, MoneyControl } from '../shared/MoneyControl';
import { reload, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { customerKeys } from '../customers/api';
import { Badge, EmptyState, Page } from '../shared/ui';
import { termsKey } from '../shared/catalogChoices';

type Message = { status: 'success' | 'error'; text: string } | null;

const NO_GROUPS: CustomerGroup[] = [];
const NO_TERMS: Named[] = [];

const KIND_LABELS: Record< TierKind, string > = {
	percent: __( 'Percentage off', 'orillacart' ),
	amount_off: __( 'Amount off', 'orillacart' ),
	fixed_price: __( 'Price', 'orillacart' ),
};

/**
 * A rule's prices in a few words: "10 % off", "from 10: 9.00".
 *
 * @param tiers The rule's tiers, by quantity.
 */
/**
 * What one tier gives, such as "10 % off".
 *
 * @param tier The tier.
 */
function tierWhat( tier: Tier ): string {
	if ( tier.kind === 'percent' ) {
		return sprintf(
			/* translators: %s: percentage */
			__( '%s %% off', 'orillacart' ),
			tier.value
		);
	}
	if ( tier.kind === 'amount_off' ) {
		return sprintf(
			/* translators: %s: amount */
			__( '%s off', 'orillacart' ),
			tier.value
		);
	}
	return tier.value;
}

export function tiersLabel( tiers: Tier[] ): string {
	return tiers
		.map( ( tier ) => {
			const what = tierWhat( tier );
			return tier.min_quantity === 1
				? what
				: sprintf(
						/* translators: 1: quantity, 2: price */
						__( 'from %1$d: %2$s', 'orillacart' ),
						tier.min_quantity,
						what
					);
		} )
		.join( '; ' );
}

/**
 * The Shop → Price rules screen: prices of the shop's own making, for everyone or some customer groups, on the
 * whole catalog or some of it, between dates, by how many items are bought. Where several rules hold, the
 * shopper gets the lowest price.
 */
export function PriceRulesScreen() {
	const [ confirmation, confirm ] = useConfirm();
	const [ editing, setEditingNow ] = useState< PriceRule | 'new' | null >(
		null
	);
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setEditing = ( next: Parameters< typeof setEditingNow >[ 0 ] ) =>
		next !== editing && guard( () => setEditingNow( next ) );
	const [ message, setMessage ] = useState< Message >( null );
	const [ view, setView ] = useState< View >( {
		type: 'table',
		page: 1,
		perPage: 50,
		fields: [ 'prices', 'groups', 'active' ],
		titleField: 'name',
		layout: {},
	} );

	const fail = ( error: unknown ) =>
		setMessage( {
			status: 'error',
			// Its own rules' fields, and the automatic discounts', which are coupons.
			text: errorMessage( error, {
				...couponFields(),
				name: __( 'Name', 'orillacart' ),
				/* translators: %d: its number in the list */
				'tiers[]': __( 'Tier %d', 'orillacart' ),
				'tiers[].min_quantity': __( 'From', 'orillacart' ),
			} ),
		} );
	const rules =
		useServer( priceRuleKeys.rules, fetchRules, { onError: fail } ).data ??
		null;
	const groups =
		useServer( customerKeys.groups, fetchGroups, { onError: fail } ).data ??
		NO_GROUPS;
	const load = () => void reload( priceRuleKeys.rules );

	const groupName = ( id: number ) =>
		groups.find( ( group ) => group.id === id )?.name ?? `#${ id }`;
	const fields: Field< PriceRule >[] = [
		{
			id: 'name',
			label: __( 'Rule', 'orillacart' ),
			enableHiding: false,
			enableSorting: false,
		},
		{
			id: 'prices',
			label: __( 'Prices', 'orillacart' ),
			enableSorting: false,
			getValue: ( { item } ) => tiersLabel( item.tiers ),
		},
		{
			id: 'groups',
			label: __( 'For', 'orillacart' ),
			enableSorting: false,
			getValue: ( { item } ) =>
				item.group_ids.length === 0
					? __( 'Everyone', 'orillacart' )
					: item.group_ids.map( groupName ).join( ', ' ),
		},
		{
			id: 'active',
			label: __( 'Status', 'orillacart' ),
			enableSorting: false,
			getValue: ( { item } ) =>
				item.active
					? __( 'Active', 'orillacart' )
					: __( 'Off', 'orillacart' ),
			render: ( { item } ) => (
				<Badge tone={ item.active ? 'success' : 'neutral' }>
					{ item.active
						? __( 'Active', 'orillacart' )
						: __( 'Off', 'orillacart' ) }
				</Badge>
			),
		},
	];

	return (
		<Page
			title={ __( 'Price rules', 'orillacart' ) }
			description={ __(
				'Where several rules hold for an item, the shopper gets the lowest price, then the rules that combine take their amount off it. A rule leaves items on sale alone unless it says it goes with sales; discount codes still apply on top unless it says they do not.',
				'orillacart'
			) }
			actions={
				editing === null && (
					<Button
						variant="primary"
						onClick={ () => setEditing( 'new' ) }
					>
						{ __( 'Add a rule', 'orillacart' ) }
					</Button>
				)
			}
		>
			{ confirmation }
			{ leaving }
			{ message !== null && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }
			{ editing !== null && (
				<Guarded>
					<RuleForm
						key={ editing === 'new' ? 'new' : editing.id }
						rule={ editing === 'new' ? null : editing }
						groups={ groups }
						onClose={ () => setEditing( null ) }
						onSaved={ ( saved ) => {
							setEditingNow( null );
							load();
							setMessage( {
								status: 'success',
								text: sprintf(
									/* translators: %s: rule name */
									__(
										'The rule %s was saved. The shop prices with it now.',
										'orillacart'
									),
									saved.name
								),
							} );
						} }
						onError={ fail }
					/>
				</Guarded>
			) }
			<DataViews< PriceRule >
				view={ view }
				onChangeView={ setView }
				fields={ fields }
				data={ rules ?? [] }
				getItemId={ ( item ) => String( item.id ) }
				isLoading={ rules === null }
				paginationInfo={ {
					totalItems: rules?.length ?? 0,
					totalPages: 1,
				} }
				defaultLayouts={ { table: {} } }
				search={ false }
				onClickItem={ setEditing }
				isItemClickable={ () => true }
				actions={ [
					{
						id: 'edit',
						label: __( 'Edit', 'orillacart' ),
						isPrimary: true,
						callback: ( [ item ] ) => setEditing( item ?? null ),
					},
					{
						id: 'delete',
						label: __( 'Delete', 'orillacart' ),
						callback: ( [ item ] ) => {
							if ( item ) {
								confirm(
									sprintf(
										/* translators: %s: rule name */
										__(
											'Delete the rule %s? Placed orders keep their prices.',
											'orillacart'
										),
										item.name
									),
									() =>
										deleteRule( item.id )
											.then( load )
											.catch( fail )
								);
							}
						},
					},
				] }
				empty={
					<EmptyState
						title={ __( 'No price rules yet.', 'orillacart' ) }
						description={ __(
							'A rule prices part of the catalog for everyone or a customer group: a trade price, a sale, a price by quantity.',
							'orillacart'
						) }
					/>
				}
			/>
		</Page>
	);
}

/**
 * The Shop → Marketing → Automatic discounts screen: discounts on the order that need no code.
 */
export function AutomaticDiscountsScreen() {
	const [ message, setMessage ] = useState< Message >( null );

	return (
		<Page
			title={ __( 'Automatic discounts', 'orillacart' ) }
			description={ __(
				'Discounts on the whole order that need no code, such as 10 % off orders over 100 or free shipping over 50. They apply wherever they hold, before coupon codes.',
				'orillacart'
			) }
		>
			{ message !== null && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }
			<AutomaticDiscounts
				onMessage={ ( text ) =>
					setMessage( { status: 'success', text } )
				}
				onError={ ( error ) =>
					setMessage( {
						status: 'error',
						text: errorMessage( error, couponFields() ),
					} )
				}
			/>
		</Page>
	);
}

/**
 * Discounts on the order that need no code, such as "10 % off orders over 100" or free shipping over an amount:
 * coupons that apply by themselves wherever they hold. Customers see their description.
 *
 * @param props           What to tell the shop.
 * @param props.onMessage Receives what was done.
 * @param props.onError   Receives a failed call.
 */
function AutomaticDiscounts( {
	onMessage,
	onError,
}: {
	onMessage: ( text: string ) => void;
	onError: ( error: unknown ) => void;
} ) {
	const [ discountConfirmation, confirmDiscount ] = useConfirm();
	const [ editing, setEditingNow ] = useState< Coupon | 'new' | null >(
		null
	);
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setEditing = ( next: Parameters< typeof setEditingNow >[ 0 ] ) =>
		next !== editing && guard( () => setEditingNow( next ) );
	const discounts =
		useServer(
			priceRuleKeys.automatic,
			() => fetchAllCoupons( { automatic: true } ),
			{ onError }
		).data ?? null;
	const load = () => reload( priceRuleKeys.automatic );

	return (
		<Card className="orillacart-card">
			{ leaving }
			{ discountConfirmation }
			<CardHeader>
				<h2>{ __( 'Automatic discounts', 'orillacart' ) }</h2>
				{ editing === null && (
					<Button
						variant="secondary"
						onClick={ () => setEditing( 'new' ) }
					>
						{ __( 'Add an automatic discount', 'orillacart' ) }
					</Button>
				) }
			</CardHeader>
			<CardBody>
				{ editing !== null && (
					<Guarded>
						<CouponForm
							key={ editing === 'new' ? 'new' : editing.id }
							automatic
							coupon={ editing === 'new' ? null : editing }
							onClose={ () => setEditing( null ) }
							onSaved={ ( saved ) => {
								setEditingNow( null );
								void load();
								onMessage(
									sprintf(
										/* translators: %s: discount description */
										__(
											'The discount "%s" was saved.',
											'orillacart'
										),
										saved.description
									)
								);
							} }
							onError={ onError }
						/>
					</Guarded>
				) }
				{ discounts !== null && discounts.length === 0 && (
					<p>{ __( 'No automatic discounts yet.', 'orillacart' ) }</p>
				) }
				<ul className="orillacart-automatic-discounts">
					{ ( discounts ?? [] ).map( ( discount ) => (
						<li key={ discount.id }>
							<strong>{ discount.description }</strong>
							{ ' · ' }
							{ discountLabel( discount ) }
							{ ! discount.active &&
								` · ${ __( 'Off', 'orillacart' ) }` }{ ' ' }
							<Button
								variant="link"
								onClick={ () => setEditing( discount ) }
							>
								{ __( 'Edit', 'orillacart' ) }
							</Button>{ ' ' }
							<Button
								variant="link"
								isDestructive
								onClick={ () =>
									confirmDiscount(
										sprintf(
											/* translators: %s: the automatic discount's description */
											__(
												'Delete the automatic discount %s? Orders that had it keep their discount.',
												'orillacart'
											),
											discount.description
										),
										() =>
											deleteCoupon( discount.id )
												.then( load )
												.catch( onError )
									)
								}
							>
								{ __( 'Delete', 'orillacart' ) }
							</Button>
						</li>
					) ) }
				</ul>
			</CardBody>
		</Card>
	);
}

interface RuleFormProps {
	rule: PriceRule | null;
	groups: CustomerGroup[];
	onClose: () => void;
	onSaved: ( rule: PriceRule ) => void;
	onError: ( error: unknown ) => void;
}

function RuleForm( {
	rule,
	groups,
	onClose,
	onSaved,
	onError,
}: RuleFormProps ) {
	const form = useForm< PriceRuleFields >( rule ?? NEW_RULE, { onError } );
	const { draft: fields, busy } = form;
	const categories =
		useServer(
			termsKey( 'orillacart_category' ),
			() => fetchTerms( 'orillacart_category' ),
			{ onError }
		).data ?? NO_TERMS;
	const brands =
		useServer(
			termsKey( 'orillacart_brand' ),
			() => fetchTerms( 'orillacart_brand' ),
			{ onError }
		).data ?? NO_TERMS;

	const set = form.edit;
	const setTier = ( index: number, tier: Partial< Tier > ) =>
		set(
			'tiers',
			fields.tiers.map( ( current, at ) =>
				at === index ? { ...current, ...tier } : current
			)
		);

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>
					{ rule === null
						? __( 'New price rule', 'orillacart' )
						: rule.name }
				</h2>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Close', 'orillacart' ) }
				</Button>
			</CardHeader>
			<CardBody>
				{ ( rule?.missing_product_ids ?? [] ).length > 0 && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %s: product ids */
							__(
								'Products this rule names were deleted (%s): it prices nothing for them. Remove them or choose others.',
								'orillacart'
							),
							( rule?.missing_product_ids ?? [] )
								.map( ( id ) => `#${ id }` )
								.join( ', ' )
						) }
					</Notice>
				) }
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						void form
							.save(
								( sent ) => saveRule( rule?.id ?? null, sent ),
								{
									form: ( saved ) => saved,
								}
							)
							.then( ( saved ) => saved && onSaved( saved ) );
					} }
				>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Name', 'orillacart' ) }
						help={ __(
							'For you, such as "Wholesale" or "Buy 10, save 10 %".',
							'orillacart'
						) }
						value={ fields.name }
						onChange={ ( value ) => set( 'name', value ) }
						required
					/>

					<h3>{ __( 'Prices', 'orillacart' ) }</h3>
					{ fields.tiers.map( ( tier, index ) => (
						<Flex key={ index } align="flex-end" wrap>
							<FlexItem>
								<TextControl
									__next40pxDefaultSize
									type="number"
									min={ 1 }
									label={ __( 'From items', 'orillacart' ) }
									value={ String( tier.min_quantity ) }
									onChange={ ( value ) =>
										setTier( index, {
											min_quantity: Math.max(
												1,
												Math.floor( Number( value ) ) ||
													1
											),
										} )
									}
								/>
							</FlexItem>
							<FlexItem>
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Price', 'orillacart' ) }
									value={ tier.kind }
									options={ TIER_KINDS.map( ( kind ) => ( {
										value: kind,
										label: KIND_LABELS[ kind ],
									} ) ) }
									onChange={ ( value ) =>
										setTier( index, {
											kind: value,
										} )
									}
								/>
							</FlexItem>
							<FlexItem>
								{ tier.kind === 'percent' ? (
									<DecimalControl
										label={ __(
											'Percentage',
											'orillacart'
										) }
										value={ tier.value }
										onChange={ ( value ) =>
											setTier( index, { value } )
										}
									/>
								) : (
									<MoneyControl
										label={ __( 'Amount', 'orillacart' ) }
										value={ tier.value }
										onChange={ ( value ) =>
											setTier( index, { value } )
										}
									/>
								) }
							</FlexItem>
							{ fields.tiers.length > 1 && (
								<FlexItem>
									<Button
										variant="tertiary"
										isDestructive
										onClick={ () =>
											set(
												'tiers',
												fields.tiers.filter(
													( _, at ) => at !== index
												)
											)
										}
									>
										{ __( 'Remove', 'orillacart' ) }
									</Button>
								</FlexItem>
							) }
						</Flex>
					) ) }
					<Button
						variant="secondary"
						onClick={ () =>
							set( 'tiers', [
								...fields.tiers,
								{
									min_quantity:
										Math.max(
											...fields.tiers.map(
												( tier ) => tier.min_quantity
											)
										) + 9,
									kind: 'percent',
									value: '15',
								},
							] )
						}
					>
						{ __( 'Add a price for more items', 'orillacart' ) }
					</Button>

					<h3>{ __( 'Who gets it', 'orillacart' ) }</h3>
					<FormTokenField
						__next40pxDefaultSize
						label={ __(
							'Customer groups (empty: everyone, guests too)',
							'orillacart'
						) }
						value={ fields.group_ids.map(
							( id ) =>
								groups.find( ( group ) => group.id === id )
									?.name ?? `#${ id }`
						) }
						suggestions={ groups.map( ( group ) => group.name ) }
						__experimentalExpandOnFocus
						onChange={ ( tokens ) =>
							set(
								'group_ids',
								tokens
									.map(
										( token ) =>
											groups.find(
												( group ) =>
													group.name ===
													( typeof token === 'string'
														? token
														: token.value )
											)?.id ?? 0
									)
									.filter( ( id ) => id > 0 )
							)
						}
					/>
					{ groups.length === 0 && (
						<p>
							{ __(
								'Make customer groups under Shop → Customers.',
								'orillacart'
							) }
						</p>
					) }

					<h3>{ __( 'What it prices', 'orillacart' ) }</h3>
					<p>
						{ __(
							'Leave these empty for the whole catalog. A category includes its subcategories.',
							'orillacart'
						) }
					</p>
					<ProductTokens
						label={ __( 'Products', 'orillacart' ) }
						ids={ fields.product_ids }
						onChange={ ( ids ) => set( 'product_ids', ids ) }
						onError={ onError }
					/>
					<TermTokens
						label={ __( 'Categories', 'orillacart' ) }
						terms={ categories }
						ids={ fields.category_ids }
						onChange={ ( ids ) => set( 'category_ids', ids ) }
					/>
					<TermTokens
						label={ __( 'Brands', 'orillacart' ) }
						terms={ brands }
						ids={ fields.brand_ids }
						onChange={ ( ids ) => set( 'brand_ids', ids ) }
					/>
					<CheckboxControl
						label={ __(
							'Also for items on sale (from their sale price)',
							'orillacart'
						) }
						checked={ fields.with_sales }
						onChange={ ( value ) => set( 'with_sales', value ) }
					/>
					<CheckboxControl
						label={ __(
							'Discount codes and automatic discounts still apply on top',
							'orillacart'
						) }
						help={ __(
							'Turn off for a price that is already the best deal, such as a trade price.',
							'orillacart'
						) }
						checked={ fields.with_coupons }
						onChange={ ( value ) => set( 'with_coupons', value ) }
					/>
					<CheckboxControl
						label={ __(
							'Combine with other price rules',
							'orillacart'
						) }
						help={ __(
							'Off: when several rules apply, the lowest price wins. On: this rule takes its amount off the price the other rules give, such as 5% more for members on top of a sale rule. Rules that combine apply in the order they were made, which matters when one takes a percentage and another an amount off.',
							'orillacart'
						) }
						checked={ fields.combines }
						onChange={ ( value ) => set( 'combines', value ) }
					/>

					<h3>{ __( 'When', 'orillacart' ) }</h3>
					<Flex align="flex-start" wrap>
						<FlexItem isBlock>
							<TextControl
								__next40pxDefaultSize
								type="datetime-local"
								label={ __( 'Starts', 'orillacart' ) }
								value={ toLocal( fields.starts_at ) }
								onChange={ ( value ) =>
									set( 'starts_at', fromLocal( value ) )
								}
							/>
						</FlexItem>
						<FlexItem isBlock>
							<TextControl
								__next40pxDefaultSize
								type="datetime-local"
								label={ __( 'Ends', 'orillacart' ) }
								value={ toLocal( fields.ends_at ) }
								onChange={ ( value ) =>
									set( 'ends_at', fromLocal( value ) )
								}
							/>
						</FlexItem>
					</Flex>
					<CheckboxControl
						label={ __( 'Active', 'orillacart' ) }
						checked={ fields.active }
						onChange={ ( value ) => set( 'active', value ) }
					/>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save the rule', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
