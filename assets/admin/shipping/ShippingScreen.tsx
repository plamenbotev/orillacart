import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Flex,
	FlexItem,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { errorMessage } from '../shared/api';
import { SettingFields } from '../shared/SettingFields';
import { fetchGroups, taxKeys, type TaxGroup } from '../tax/api';
import {
	type Carrier,
	type CarrierInput,
	deleteCarrier,
	fetchCarriers,
	fetchShippingClasses,
	fetchShippingMethods,
	type PickupLocation,
	type Measure,
	MEASURES,
	type Range,
	saveCarrier,
	type ShippingClass,
	type ShippingMethod,
	type ShippingRateInput,
	shippingKeys,
	sortCarriers,
	WITHOUT_CLASS,
} from './api';
import { DeliveryScheduleFields } from './DeliveryScheduleFields';
import { ShippingClassesCard } from './ShippingClassesCard';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { MoneyControl } from '../shared/MoneyControl';
import {
	TranslationFields,
	useOtherLanguages,
	type ContentLanguage,
} from '../shared/Translations';
import {
	type Column,
	DataTable,
	EmptyState,
	OnOff,
	Page,
	Section,
	Skeleton,
	useSortedByMoving,
} from '../shared/ui';

type ListField =
	'regions' | 'postcodes' | 'excluded_regions' | 'excluded_postcodes';

type Message = { status: 'success' | 'error'; text: string } | null;

const EMPTY_RATE: ShippingRateInput = {
	name: '',
	price: '0',
	per_item: false,
	regions: [],
	weight: null,
	volume: null,
	length: null,
	width: null,
	height: null,
	subtotal: null,
	items: null,
	taxable: true,
	tax_group_id: null,
	shipping_classes: [],
	postcodes: [],
	excluded_regions: [],
	excluded_postcodes: [],
};

const MEASURE_LABELS: Record< Measure, string > = {
	weight: __( 'Weight', 'orillacart' ),
	volume: __( 'Volume', 'orillacart' ),
	length: __( 'Length', 'orillacart' ),
	width: __( 'Width', 'orillacart' ),
	height: __( 'Height', 'orillacart' ),
	subtotal: __( 'Order value', 'orillacart' ),
	items: __( 'Number of items', 'orillacart' ),
};

const NO_CARRIERS: Carrier[] = [];

/**
 * The Shop → Shipping screen: carriers and their rates. Checkout offers the rates of active carriers whose
 * regions and limits take the order.
 */
export function ShippingScreen() {
	const [ editing, setEditing ] = useState< number | 'new' | null >( null );
	const [ message, setMessage ] = useState< Message >( null );

	const fail = ( error: unknown ) =>
		setMessage( {
			status: 'error',
			text: errorMessage( error, {
				name: __( 'Name', 'orillacart' ),
				/* translators: %d: its number in the list */
				'rates[]': __( 'Rate %d', 'orillacart' ),
				'rates[].name': __( 'Rate name', 'orillacart' ),
				'rates[].price': __( 'Price', 'orillacart' ),
				'rates[].regions': __( 'Ships to', 'orillacart' ),
				'rates[].excluded_regions': __( 'Except to', 'orillacart' ),
				'rates[].postcodes': __( 'Postcodes', 'orillacart' ),
				'rates[].excluded_postcodes': __(
					'Except postcodes',
					'orillacart'
				),
				/* translators: %d: its number in the list */
				'pickup_locations[]': __( 'Place %d', 'orillacart' ),
				'pickup_locations[].name': __( 'Place name', 'orillacart' ),
				'pickup_locations[].address': __( 'Address', 'orillacart' ),
				'pickup_locations[].hours': __( 'Opening hours', 'orillacart' ),
				'pickup_locations[].fee': __( 'Fee', 'orillacart' ),
			} ),
		} );

	const loaded = useServer( shippingKeys.carriers, fetchCarriers, {
		onError: fail,
	} ).data;
	const groups = useServer( taxKeys.groups, fetchGroups, {
		onError: fail,
	} ).data;
	const classes = useServer( shippingKeys.classes, fetchShippingClasses, {
		onError: fail,
	} ).data;
	const methods = useServer( shippingKeys.methods, fetchShippingMethods, {
		onError: fail,
	} ).data;
	const { rows: shown, column: position } = useSortedByMoving(
		loaded ?? NO_CARRIERS,
		( list ) => sortCarriers( list.map( ( carrier ) => carrier.id ) ),
		( carrier ) => carrier.name,
		{
			onSaved: ( list ) => remember( shippingKeys.carriers, list ),
			onError: fail,
		}
	);
	const setCarriers = ( list: Carrier[] ) =>
		remember( shippingKeys.carriers, list );
	const setClasses = ( list: ShippingClass[] ) =>
		remember( shippingKeys.classes, list );

	const notice = message !== null && (
		<Notice status={ message.status } onRemove={ () => setMessage( null ) }>
			{ message.text }
		</Notice>
	);

	// The screen shows once all four are read, as a carrier's form needs every list.
	if (
		loaded === undefined ||
		groups === undefined ||
		classes === undefined ||
		methods === undefined
	) {
		return (
			<Page title={ __( 'Shipping', 'orillacart' ) }>
				{ message !== null ? (
					notice
				) : (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				) }
			</Page>
		);
	}

	const carriers = loaded;
	const keep = ( saved: Carrier ) =>
		remember< Carrier[] >( shippingKeys.carriers, ( list ) => [
			...( list ?? [] ).map( ( current ) =>
				current.id === saved.id ? saved : current
			),
			...( list?.some( ( current ) => current.id === saved.id )
				? []
				: [ saved ] ),
		] );

	const open =
		editing === 'new'
			? null
			: carriers.find( ( carrier ) => carrier.id === editing );
	const summary = ( carrier: Carrier ): string => {
		if ( carrier.pickup_locations.length > 0 ) {
			return sprintf(
				/* translators: %d: how many places */
				_n(
					'Pickup at %d place',
					'Pickup at %d places',
					carrier.pickup_locations.length,
					'orillacart'
				),
				carrier.pickup_locations.length
			);
		}
		if ( carrier.method !== null ) {
			return (
				methods.find( ( method ) => method.id === carrier.method )
					?.name ?? carrier.method
			);
		}
		return sprintf(
			/* translators: %d: how many rates */
			_n( '%d rate', '%d rates', carrier.rates.length, 'orillacart' ),
			carrier.rates.length
		);
	};
	const columns: Column< Carrier >[] = [
		{
			id: 'name',
			label: __( 'Carrier', 'orillacart' ),
			render: ( carrier ) => (
				<Button
					variant="link"
					onClick={ () => setEditing( carrier.id ) }
				>
					{ carrier.name }
				</Button>
			),
		},
		{
			id: 'active',
			label: __( 'Offered', 'orillacart' ),
			nowrap: true,
			render: ( carrier ) => (
				<OnOff
					name={ carrier.name }
					on={ carrier.active }
					save={ ( active ) =>
						saveCarrier( carrier.id, {
							...inputOf(
								carrier,
								carrier.pickup_locations.length > 0
							),
							active,
						} ).then( ( saved ) => {
							keep( saved );
							return saved.active;
						} )
					}
					onError={ fail }
				/>
			),
		},
		{
			id: 'prices',
			label: __( 'Prices from', 'orillacart' ),
			render: summary,
		},
		position,
	];

	return (
		<Page
			title={ __( 'Shipping', 'orillacart' ) }
			description={ __(
				'Checkout offers every rate whose regions include the address and whose limits the order fits, carriers in this order.',
				'orillacart'
			) }
			actions={
				editing === null && (
					<Button
						variant="primary"
						onClick={ () => setEditing( 'new' ) }
					>
						{ __( 'Add a carrier', 'orillacart' ) }
					</Button>
				)
			}
		>
			{ notice }
			{ editing !== null && ( editing === 'new' || open ) && (
				<CarrierCard
					key={
						editing === 'new' ? `new-${ carriers.length }` : editing
					}
					carrier={ open ?? null }
					groups={ groups }
					classes={ classes }
					methods={ methods }
					onClose={ () => setEditing( null ) }
					onSaved={ ( saved ) => {
						keep( saved );
						setEditing( saved.id );
						setMessage( {
							status: 'success',
							text:
								editing === 'new'
									? __( 'Carrier added.', 'orillacart' )
									: __( 'Carrier saved.', 'orillacart' ),
						} );
					} }
					onDeleted={ () => {
						setCarriers(
							carriers.filter(
								( current ) => current.id !== editing
							)
						);
						setEditing( null );
					} }
					onError={ fail }
				/>
			) }
			<Section>
				<DataTable
					columns={ columns }
					rows={ shown }
					rowKey={ ( carrier ) => carrier.id }
					caption={ __( 'Carriers', 'orillacart' ) }
					empty={
						<EmptyState
							title={ __( 'No carriers yet.', 'orillacart' ) }
							description={ __(
								'A carrier is a way to ship, with its rates by region, weight and order value; or the shop’s own pickup.',
								'orillacart'
							) }
							action={
								<Button
									variant="primary"
									onClick={ () => setEditing( 'new' ) }
								>
									{ __( 'Add a carrier', 'orillacart' ) }
								</Button>
							}
						/>
					}
				/>
			</Section>
			<ShippingClassesCard
				classes={ classes }
				onChange={ setClasses }
				onError={ fail }
			/>
		</Page>
	);
}

interface CarrierCardProps {
	/** Null for the form that adds a carrier. */
	carrier: Carrier | null;
	groups: TaxGroup[];
	classes: ShippingClass[];
	/** The shipping methods add-ons bring, which can price a carrier instead of its rates. */
	methods: ShippingMethod[];
	onClose: () => void;
	onSaved: ( carrier: Carrier ) => void;
	onDeleted: () => void;
	onError: ( error: unknown ) => void;
}

const NEW_CARRIER: CarrierInput = {
	name: '',
	active: true,
	rates: [],
	method: null,
	method_settings: {},
	method_taxable: true,
	method_tax_group_id: null,
	pickup_locations: [],
	delivery_schedule: null,
	classes_kept_to_their_rates: false,
	delivery_min_days: null,
	delivery_max_days: null,
};

/**
 * A number of days as typed; empty for none.
 *
 * @param value The field's text.
 */
const days = ( value: string ): number | null =>
	value.trim() === ''
		? null
		: Math.max( 0, Number.parseInt( value, 10 ) || 0 );

const NEW_PLACE: Omit< PickupLocation, 'id' > = {
	name: '',
	address: '',
	hours: '',
	fee: '0',
};

/** "Prices from" the shop's own pickup places. */
const PICKUP = '__pickup';

/** A new place's id: stays the same while it is edited. */
/**
 * The fields the API takes, of a form or of a carrier as loaded, which also has its id.
 *
 * @param sent   The carrier.
 * @param pickup Whether it is the shop's own pickup: places, no rates and no method.
 */
const inputOf = ( sent: CarrierInput, pickup: boolean ): CarrierInput => ( {
	name: sent.name,
	active: sent.active,
	rates: sent.method === null && ! pickup ? sent.rates : [],
	method: pickup ? null : sent.method,
	method_settings: sent.method === null || pickup ? {} : sent.method_settings,
	method_taxable: sent.method_taxable,
	method_tax_group_id: sent.method_tax_group_id,
	pickup_locations: pickup ? sent.pickup_locations : [],
	delivery_schedule: sent.delivery_schedule,
	classes_kept_to_their_rates: sent.classes_kept_to_their_rates,
	delivery_min_days: pickup ? null : sent.delivery_min_days,
	delivery_max_days: pickup ? null : sent.delivery_max_days,
	...( sent.translations && {
		translations: sent.translations,
	} ),
} );

const placeId = (): string =>
	`place-${ Date.now().toString( 36 ) }${ Math.floor(
		Math.random() * 1296
	).toString( 36 ) }`;

function CarrierCard( {
	carrier,
	groups,
	classes,
	methods,
	onClose,
	onSaved,
	onDeleted,
	onError,
}: CarrierCardProps ) {
	const form = useForm< CarrierInput >( carrier ?? NEW_CARRIER, { onError } );
	const draft = form.draft;
	const setDraft = form.set;
	const method = methods.find( ( found ) => found.id === draft.method );
	const languages = useOtherLanguages();
	const [ confirming, setConfirming ] = useState( false );
	// The shop's own pickup: places to collect orders, no rates and no method.
	const [ pickup, setPickup ] = useState(
		( carrier?.pickup_locations.length ?? 0 ) > 0
	);
	const setPlace = ( index: number, change: Partial< PickupLocation > ) =>
		setDraft( {
			...draft,
			pickup_locations: draft.pickup_locations.map( ( place, i ) =>
				i === index ? { ...place, ...change } : place
			),
		} );

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		void form
			.save(
				( sent ) =>
					saveCarrier( carrier?.id ?? null, inputOf( sent, pickup ) ),
				{ form: ( saved ) => saved }
			)
			.then( ( saved ) => saved && onSaved( saved ) );
	};
	const setRate = ( index: number, rate: ShippingRateInput ) =>
		setDraft( {
			...draft,
			rates: draft.rates.map( ( current, i ) =>
				i === index ? rate : current
			),
		} );

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>
					{ carrier?.name ?? __( 'Add a carrier', 'orillacart' ) }
				</h2>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Close', 'orillacart' ) }
				</Button>
				{ carrier !== null &&
					( confirming ? (
						<Flex justify="flex-end" expanded={ false }>
							<Button
								variant="primary"
								isDestructive
								onClick={ () =>
									deleteCarrier( carrier.id )
										.then( onDeleted )
										.catch( onError )
								}
							>
								{ __(
									'Delete the carrier and its rates',
									'orillacart'
								) }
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
							variant="secondary"
							isDestructive
							onClick={ () => setConfirming( true ) }
						>
							{ __( 'Delete carrier', 'orillacart' ) }
						</Button>
					) ) }
			</CardHeader>
			<CardBody>
				<form onSubmit={ submit }>
					<Flex align="flex-end">
						<FlexItem isBlock>
							<TextControl
								__next40pxDefaultSize
								label={ __( 'Name', 'orillacart' ) }
								value={ draft.name }
								onChange={ ( name ) =>
									setDraft( { ...draft, name } )
								}
							/>
							<TranslationFields
								label={ __( 'Name', 'orillacart' ) }
								languages={ languages }
								value={ draft.translations }
								onChange={ ( translations ) =>
									setDraft( { ...draft, translations } )
								}
							/>
						</FlexItem>
					</Flex>
					<CheckboxControl
						label={ __( 'Active', 'orillacart' ) }
						checked={ draft.active }
						onChange={ ( active ) =>
							setDraft( { ...draft, active } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Prices from', 'orillacart' ) }
						value={ pickup ? PICKUP : ( draft.method ?? '' ) }
						options={ [
							{
								value: '',
								label: __( 'Its own rates', 'orillacart' ),
							},
							{
								value: PICKUP,
								label: __(
									'Pickup at the shop’s places',
									'orillacart'
								),
							},
							...methods.map( ( found ) => ( {
								value: found.id,
								label: found.name,
							} ) ),
						] }
						onChange={ ( value ) => {
							setPickup( value === PICKUP );
							setDraft( {
								...draft,
								method:
									value === '' || value === PICKUP
										? null
										: value,
								method_settings: {},
								pickup_locations:
									value === PICKUP &&
									draft.pickup_locations.length === 0
										? [ { ...NEW_PLACE, id: placeId() } ]
										: draft.pickup_locations,
							} );
						} }
					/>
					{ pickup &&
						draft.pickup_locations.map( ( place, index ) => (
							<fieldset
								key={ place.id }
								className="orillacart-pickup-place"
							>
								<legend>
									{ place.name ||
										__(
											'A place to collect orders',
											'orillacart'
										) }
								</legend>
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Place name', 'orillacart' ) }
									value={ place.name }
									onChange={ ( name ) =>
										setPlace( index, { name } )
									}
								/>
								<TranslationFields
									label={ __( 'Place name', 'orillacart' ) }
									languages={ languages }
									value={ place.translations?.name }
									onChange={ ( text ) =>
										setPlace( index, {
											translations: {
												...place.translations,
												name: text,
											},
										} )
									}
								/>
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Address', 'orillacart' ) }
									value={ place.address }
									onChange={ ( address ) =>
										setPlace( index, { address } )
									}
								/>
								<TranslationFields
									label={ __( 'Address', 'orillacart' ) }
									languages={ languages }
									value={ place.translations?.address }
									onChange={ ( text ) =>
										setPlace( index, {
											translations: {
												...place.translations,
												address: text,
											},
										} )
									}
								/>
								<TextControl
									__next40pxDefaultSize
									label={ __(
										'Opening hours',
										'orillacart'
									) }
									help={ __(
										'Such as "Mon–Fri 9–18, Sat 10–14".',
										'orillacart'
									) }
									value={ place.hours }
									onChange={ ( hours ) =>
										setPlace( index, { hours } )
									}
								/>
								<TranslationFields
									label={ __(
										'Opening hours',
										'orillacart'
									) }
									languages={ languages }
									value={ place.translations?.hours }
									onChange={ ( text ) =>
										setPlace( index, {
											translations: {
												...place.translations,
												hours: text,
											},
										} )
									}
								/>
								<MoneyControl
									label={ __( 'Fee', 'orillacart' ) }
									value={ place.fee }
									onChange={ ( fee ) =>
										setPlace( index, {
											fee: fee === '' ? '0' : fee,
										} )
									}
								/>
								<Button
									variant="tertiary"
									isDestructive
									onClick={ () =>
										setDraft( {
											...draft,
											pickup_locations:
												draft.pickup_locations.filter(
													( _, i ) => i !== index
												),
										} )
									}
								>
									{ __( 'Remove the place', 'orillacart' ) }
								</Button>
							</fieldset>
						) ) }
					{ pickup && (
						<Button
							variant="secondary"
							onClick={ () =>
								setDraft( {
									...draft,
									pickup_locations: [
										...draft.pickup_locations,
										{ ...NEW_PLACE, id: placeId() },
									],
								} )
							}
						>
							{ __( 'Add a place', 'orillacart' ) }
						</Button>
					) }
					{ ( draft.method !== null || pickup ) && (
						<>
							{ ! pickup && method === undefined && (
								<Notice
									status="warning"
									isDismissible={ false }
								>
									{ __(
										'The add-on that brings this shipping method is not active, so checkout leaves the carrier out.',
										'orillacart'
									) }
								</Notice>
							) }
							<SettingFields
								fields={
									pickup ? [] : ( method?.fields ?? [] )
								}
								values={ draft.method_settings }
								secretsSet={ carrier?.secrets_set ?? [] }
								onChange={ ( key, value ) =>
									setDraft( {
										...draft,
										method_settings: {
											...draft.method_settings,
											[ key ]: value,
										},
									} )
								}
							/>
							<Flex align="flex-end">
								<FlexItem>
									<CheckboxControl
										label={ __( 'Taxed', 'orillacart' ) }
										checked={ draft.method_taxable }
										onChange={ ( taxable ) =>
											setDraft( {
												...draft,
												method_taxable: taxable,
											} )
										}
									/>
								</FlexItem>
								<FlexItem isBlock>
									<SelectControl
										__next40pxDefaultSize
										label={ __(
											'Tax group',
											'orillacart'
										) }
										disabled={ ! draft.method_taxable }
										value={ String(
											draft.method_tax_group_id ?? ''
										) }
										options={ [
											{
												value: '',
												label: __(
													'The shop’s default',
													'orillacart'
												),
											},
											...groups.map( ( group ) => ( {
												value: String( group.id ),
												label: group.name,
											} ) ),
										] }
										onChange={ ( value ) =>
											setDraft( {
												...draft,
												method_tax_group_id:
													value === ''
														? null
														: Number.parseInt(
																value,
																10
															),
											} )
										}
									/>
								</FlexItem>
							</Flex>
						</>
					) }
					{ ! pickup && (
						<fieldset className="orillacart-delivery-days">
							<legend>
								{ __(
									'How long it takes to deliver',
									'orillacart'
								) }
							</legend>
							<Flex align="flex-end" wrap justify="flex-start">
								<FlexItem>
									<TextControl
										__next40pxDefaultSize
										type="number"
										min={ 0 }
										label={ __(
											'Working days, at least',
											'orillacart'
										) }
										value={ String(
											draft.delivery_min_days ?? ''
										) }
										onChange={ ( value ) =>
											setDraft( {
												...draft,
												delivery_min_days:
													days( value ),
											} )
										}
									/>
								</FlexItem>
								<FlexItem>
									<TextControl
										__next40pxDefaultSize
										type="number"
										min={ 0 }
										label={ __(
											'Working days, at most',
											'orillacart'
										) }
										value={ String(
											draft.delivery_max_days ?? ''
										) }
										onChange={ ( value ) =>
											setDraft( {
												...draft,
												delivery_max_days:
													days( value ),
											} )
										}
									/>
								</FlexItem>
							</Flex>
							<p className="description">
								{ __(
									'Product pages tell shoppers by when an order arrives. A delivery schedule below, when the carrier has one, says it instead; empty, they are told nothing.',
									'orillacart'
								) }
							</p>
						</fieldset>
					) }
					<DeliveryScheduleFields
						value={ draft.delivery_schedule }
						onChange={ ( schedule ) =>
							setDraft( {
								...draft,
								delivery_schedule: schedule,
							} )
						}
					/>
					{ draft.method === null &&
						! pickup &&
						classes.length > 0 && (
							<CheckboxControl
								label={ __(
									'Goods of a class one of these rates is for go only by the rates for it',
									'orillacart'
								) }
								help={ __(
									'So “Bulky” goods go by the freight rate alone, not also by a rate that carries every item.',
									'orillacart'
								) }
								checked={ draft.classes_kept_to_their_rates }
								onChange={ ( kept ) =>
									setDraft( {
										...draft,
										classes_kept_to_their_rates: kept,
									} )
								}
							/>
						) }
					{ draft.method === null &&
						! pickup &&
						draft.rates.map( ( rate, index ) => (
							<RateFields
								key={ rate.id ?? `new-${ index }` }
								rate={ rate }
								groups={ groups }
								classes={ classes }
								languages={ languages }
								others={
									draft.classes_kept_to_their_rates
										? []
										: draft.rates.filter(
												( _, i ) => i !== index
											)
								}
								onChange={ ( changed ) =>
									setRate( index, changed )
								}
								onRemove={ () =>
									setDraft( {
										...draft,
										rates: draft.rates.filter(
											( _, i ) => i !== index
										),
									} )
								}
							/>
						) ) }
					<Flex justify="flex-start">
						{ draft.method === null && ! pickup && (
							<Button
								variant="secondary"
								onClick={ () =>
									setDraft( {
										...draft,
										rates: [ ...draft.rates, EMPTY_RATE ],
									} )
								}
							>
								{ __( 'Add a rate', 'orillacart' ) }
							</Button>
						) }
						<Button
							variant="primary"
							type="submit"
							disabled={ draft.name.trim() === '' }
						>
							{ carrier === null
								? __( 'Add carrier', 'orillacart' )
								: sprintf(
										/* translators: %s: what is saved: a payment method, a carrier or a stockroom */
										__( 'Save %s', 'orillacart' ),
										carrier.name
									) }
						</Button>
					</Flex>
				</form>
			</CardBody>
		</Card>
	);
}

interface RateFieldsProps {
	rate: ShippingRateInput;
	groups: TaxGroup[];
	classes: ShippingClass[];
	/** The carrier's other rates: a class one of them is for goes by this rate too while it carries every item. */
	others: ShippingRateInput[];
	/** The site's other languages, for the name's translations. */
	languages: ContentLanguage[];
	onChange: ( rate: ShippingRateInput ) => void;
	onRemove: () => void;
}

function RateFields( {
	rate,
	groups,
	classes,
	others,
	languages,
	onChange,
	onRemove,
}: RateFieldsProps ) {
	// The classes another rate is for, that this one carries too because it carries every item.
	const shared =
		rate.shipping_classes.length === 0
			? classes
					.filter( ( shippingClass ) =>
						others.some( ( other ) =>
							other.shipping_classes.includes( shippingClass.id )
						)
					)
					.map( ( shippingClass ) => shippingClass.name )
			: [];
	const carries = ( id: number, carried: boolean ) =>
		onChange( {
			...rate,
			shipping_classes: carried
				? [ ...rate.shipping_classes, id ]
				: rate.shipping_classes.filter( ( current ) => current !== id ),
		} );
	// What the admin typed, kept as typed; the rate gets the parsed list.
	const [ typed, setTyped ] = useState< Record< ListField, string > >( {
		regions: rate.regions.join( ', ' ),
		postcodes: rate.postcodes.join( ', ' ),
		excluded_regions: rate.excluded_regions.join( ', ' ),
		excluded_postcodes: rate.excluded_postcodes.join( ', ' ),
	} );
	const listField = ( field: ListField, label: string, help: string ) => (
		<TextControl
			__next40pxDefaultSize
			label={ label }
			help={ help }
			value={ typed[ field ] }
			onChange={ ( value ) => {
				setTyped( { ...typed, [ field ]: value } );
				onChange( {
					...rate,
					[ field ]: value
						.split( ',' )
						.map( ( item ) => item.trim() )
						.map( ( item ) =>
							field.endsWith( 'regions' )
								? item.toUpperCase()
								: item
						)
						.filter( ( item ) => item !== '' ),
				} );
			} }
		/>
	);
	const setRange = ( measure: Measure, range: Range ) =>
		onChange( {
			...rate,
			[ measure ]: range.min === '0' && range.max === null ? null : range,
		} );

	return (
		<fieldset className="orillacart-rate">
			<legend>
				{ rate.name === ''
					? __( 'New rate', 'orillacart' )
					: rate.name }
			</legend>
			<Flex align="flex-end">
				<FlexItem isBlock>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Rate name', 'orillacart' ) }
						value={ rate.name }
						onChange={ ( name ) => onChange( { ...rate, name } ) }
					/>
					<TranslationFields
						label={ __( 'Rate name', 'orillacart' ) }
						languages={ languages }
						value={ rate.translations }
						onChange={ ( translations ) =>
							onChange( { ...rate, translations } )
						}
					/>
				</FlexItem>
				<FlexItem>
					<MoneyControl
						label={ __( 'Price', 'orillacart' ) }
						value={ rate.price }
						onChange={ ( price ) => onChange( { ...rate, price } ) }
					/>
				</FlexItem>
			</Flex>
			<CheckboxControl
				label={ __( 'Price is for each item shipped', 'orillacart' ) }
				checked={ rate.per_item }
				onChange={ ( perItem ) =>
					onChange( { ...rate, per_item: perItem } )
				}
			/>
			{ listField(
				'regions',
				__( 'Ships to', 'orillacart' ),
				__(
					'Country codes such as BG, or states such as US-CA, separated by commas. Empty for everywhere.',
					'orillacart'
				)
			) }
			{ listField(
				'excluded_regions',
				__( 'Except to', 'orillacart' ),
				__(
					'Countries or states it does not ship to, such as US-HI when it ships to US.',
					'orillacart'
				)
			) }
			{ listField(
				'postcodes',
				__( 'Postcodes', 'orillacart' ),
				__(
					'Postcodes such as 1000, starts such as SW1*, or ranges such as 1000–1999, separated by commas. Empty for any postcode in the regions.',
					'orillacart'
				)
			) }
			{ listField(
				'excluded_postcodes',
				__( 'Except postcodes', 'orillacart' ),
				__(
					'Postcodes, starts or ranges it does not ship to.',
					'orillacart'
				)
			) }
			{ classes.length > 0 && (
				<fieldset className="orillacart-rate-classes">
					<legend>{ __( 'Carries', 'orillacart' ) }</legend>
					<CheckboxControl
						label={ __( 'Every item', 'orillacart' ) }
						checked={ rate.shipping_classes.length === 0 }
						onChange={ ( every ) =>
							onChange( {
								...rate,
								shipping_classes: every
									? []
									: [ WITHOUT_CLASS ],
							} )
						}
					/>
					{ rate.shipping_classes.length > 0 &&
						[
							{
								id: WITHOUT_CLASS,
								name: __(
									'Items without a class',
									'orillacart'
								),
							},
							...classes,
						].map( ( shippingClass ) => (
							<CheckboxControl
								key={ shippingClass.id }
								label={ shippingClass.name }
								checked={ rate.shipping_classes.includes(
									shippingClass.id
								) }
								onChange={ ( carried ) =>
									carries( shippingClass.id, carried )
								}
							/>
						) ) }
					<p className="description">
						{ __(
							'An order gets this rate only when the rate carries every item in it.',
							'orillacart'
						) }
					</p>
					{ shared.length > 0 && (
						<Notice status="warning" isDismissible={ false }>
							{ sprintf(
								/* translators: %s: shipping class names, "Bulky, Fragile" */
								__(
									'%s also go by this rate, as it carries every item, though another rate is for them. To keep them to that rate, untick “Every item” and choose what this one carries, or keep classes to their rates above.',
									'orillacart'
								),
								shared.join( ', ' )
							) }
						</Notice>
					) }
				</fieldset>
			) }
			<table className="orillacart-limits">
				<thead>
					<tr>
						<th>{ __( 'Limit', 'orillacart' ) }</th>
						<th>{ __( 'From', 'orillacart' ) }</th>
						<th>{ __( 'To', 'orillacart' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ MEASURES.map( ( measure ) => {
						const range = rate[ measure ] ?? {
							min: '0',
							max: null,
						};
						return (
							<tr key={ measure }>
								<th scope="row">
									{ MEASURE_LABELS[ measure ] }
								</th>
								<td>
									<TextControl
										__next40pxDefaultSize
										hideLabelFromVision
										label={ sprintf(
											/* translators: %s: weight, volume, length... */
											__( '%s from', 'orillacart' ),
											MEASURE_LABELS[ measure ]
										) }
										value={ range.min }
										onChange={ ( min ) =>
											setRange( measure, {
												...range,
												min: min === '' ? '0' : min,
											} )
										}
									/>
								</td>
								<td>
									<TextControl
										__next40pxDefaultSize
										hideLabelFromVision
										label={ sprintf(
											/* translators: %s: weight, volume, length... */
											__( '%s to', 'orillacart' ),
											MEASURE_LABELS[ measure ]
										) }
										value={ range.max ?? '' }
										onChange={ ( max ) =>
											setRange( measure, {
												...range,
												max: max === '' ? null : max,
											} )
										}
									/>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
			<Flex align="flex-end">
				<FlexItem>
					<CheckboxControl
						label={ __( 'Taxed', 'orillacart' ) }
						checked={ rate.taxable }
						onChange={ ( taxable ) =>
							onChange( { ...rate, taxable } )
						}
					/>
				</FlexItem>
				<FlexItem isBlock>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Tax group', 'orillacart' ) }
						disabled={ ! rate.taxable }
						value={ String( rate.tax_group_id ?? '' ) }
						options={ [
							{
								value: '',
								label: __( 'The shop’s default', 'orillacart' ),
							},
							...groups.map( ( group ) => ( {
								value: String( group.id ),
								label: group.name,
							} ) ),
						] }
						onChange={ ( value ) =>
							onChange( {
								...rate,
								tax_group_id:
									value === ''
										? null
										: Number.parseInt( value, 10 ),
							} )
						}
					/>
				</FlexItem>
				<FlexItem>
					<Button
						variant="tertiary"
						isDestructive
						onClick={ onRemove }
					>
						{ __( 'Remove rate', 'orillacart' ) }
					</Button>
				</FlexItem>
			</Flex>
		</fieldset>
	);
}
