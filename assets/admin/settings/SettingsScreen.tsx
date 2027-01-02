import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import {
	errorMessage,
	toApiError,
	type Violation,
	violationOf,
} from '../shared/api';
import { currencyHelp } from './currencyHelp';
import { CountriesControl } from '../shared/CountriesControl';
import { fetchCountries, geographyKeys } from '../shared/geography';
import { LocationFields } from '../shared/LocationFields';
import { MoneyControl } from '../shared/MoneyControl';
import { CurrenciesSection } from './CurrenciesSection';
import { SettingsFileSection } from './SettingsFileSection';
import {
	type CurrencySettings,
	currenciesKey,
	fetchCurrencies,
	saveCurrencies,
} from './currencies';
import {
	fetchSettings,
	saveSettings,
	type SettingsInput,
	settingsInput,
	settingsKey,
} from './api';
import { reload, remember, useServer } from '../shared/query';
import { may } from '../shared/rights';
import { useForm } from '../shared/useForm';
import {
	Field,
	More,
	notify,
	Page,
	Row,
	SaveBar,
	Section,
	Skeleton,
} from '../shared/ui';

/**
 * The choices of price decimals: the currency's own, or fewer.
 *
 * @param most The currency's decimals; null when the form's currency is not saved yet.
 */
function decimalChoices( most: number | null ) {
	const fewer = Array.from( { length: most ?? 4 }, ( _, decimals ) => ( {
		label: String( decimals ),
		value: String( decimals ),
	} ) );
	return [
		{
			label:
				most === null
					? __( 'The currency’s own', 'orillacart' )
					: sprintf(
							/* translators: %d: how many decimals the currency has */
							__( 'The currency’s own: %d', 'orillacart' ),
							most
						),
			value: '',
		},
		...fewer,
	];
}

const POSITIONS: Record< string, string > = {
	before: __( 'Before the amount: $100', 'orillacart' ),
	before_space: __( 'Before, with a space: $ 100', 'orillacart' ),
	after: __( 'After the amount: 100$', 'orillacart' ),
	after_space: __( 'After, with a space: 100 $', 'orillacart' ),
};

/**
 * The Shop → Settings screen: loads the settings from the REST API and saves them back.
 */
export function SettingsScreen() {
	const [ violations, setViolations ] = useState< Violation[] >( [] );
	const [ error, setError ] = useState< string | null >( null );
	const failLoad = ( failure: unknown ) =>
		setError( errorMessage( failure ) );
	const failSave = ( failure: unknown ) => {
		const apiError = toApiError( failure );
		setViolations( apiError.data?.violations ?? [] );
		setError( apiError.message );
	};
	const settings =
		useServer( settingsKey, fetchSettings, { onError: failLoad } ).data ??
		null;
	const countries =
		useServer( geographyKeys.countries, fetchCountries, {
			once: true,
			onError: failLoad,
		} ).data ?? [];
	const currencies =
		useServer( currenciesKey, fetchCurrencies, { onError: failLoad } )
			.data ?? null;
	const input = useForm( settings && settingsInput( settings ), {
		onError: failSave,
	} );
	/** The other currencies: part of this form, saved with it. */
	const others = useForm< CurrencySettings | null >( currencies, {
		onError: failSave,
		decimals: [ 'rate' ],
	} );
	const form = input.draft;
	const setForm = input.set;
	const offered = others.draft;
	const dirty = input.dirty || others.dirty;

	const fieldError = ( field: keyof SettingsInput ) =>
		violationOf( violations, field );

	const update = < K extends keyof SettingsInput >(
		field: K,
		value: SettingsInput[ K ]
	) => setForm( ( current ) => current && { ...current, [ field ]: value } );

	/**
	 * Saves the settings, then the other currencies when they changed: the toast once both are saved.
	 *
	 * @param typed The settings as the form holds them.
	 */
	const save = async ( typed: SettingsInput ) => {
		const saved = await input.save(
			( sent ) => saveSettings( sent ?? typed ),
			{ form: settingsInput }
		);
		if ( saved === undefined ) {
			return;
		}
		remember( settingsKey, saved );
		if ( others.dirty && offered !== null ) {
			const kept = await others.save(
				( sent ) => saveCurrencies( sent ?? offered ),
				{ form: ( answer ) => answer }
			);
			if ( kept === undefined ) {
				return;
			}
			remember( currenciesKey, kept );
		}
		notify( __( 'Settings saved.', 'orillacart' ) );
	};

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		if ( form === null ) {
			return;
		}
		setError( null );
		setViolations( [] );
		void save( form );
	};

	return (
		<Page
			title={ __( 'Settings', 'orillacart' ) }
			actions={
				<Button
					variant="secondary"
					href="admin.php?page=orillacart-setup"
				>
					{ __( 'Set up the shop', 'orillacart' ) }
				</Button>
			}
		>
			{ error !== null && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ settings === null || form === null ? (
				error === null && (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				)
			) : (
				<form id="orillacart-settings" onSubmit={ submit }>
					<Section
						title={ __( 'Currency and units', 'orillacart' ) }
						description={ __(
							'What the shop prices in, and how it weighs and measures.',
							'orillacart'
						) }
					>
						<Row>
							<Field size="xs">
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Currency', 'orillacart' ) }
									help={
										fieldError( 'currency' ) ??
										currencyHelp( form.currency )
									}
									value={ form.currency }
									maxLength={ 3 }
									onChange={ ( value ) =>
										update(
											'currency',
											value.toUpperCase()
										)
									}
								/>
							</Field>
							<Field size="xs">
								<TextControl
									__next40pxDefaultSize
									label={ __(
										'Currency sign',
										'orillacart'
									) }
									help={
										fieldError( 'currency_sign' ) ??
										__(
											'Such as $ or лв. Empty: the currency code is shown.',
											'orillacart'
										)
									}
									value={ form.currency_sign }
									maxLength={ 8 }
									onChange={ ( value ) =>
										update( 'currency_sign', value )
									}
								/>
							</Field>
							<Field size="m">
								<SelectControl
									__next40pxDefaultSize
									label={ __(
										'Where the sign goes',
										'orillacart'
									) }
									help={ fieldError( 'currency_position' ) }
									value={ form.currency_position }
									options={ settings.currency_positions.map(
										( position ) => ( {
											label:
												POSITIONS[ position ] ??
												position,
											value: position,
										} )
									) }
									onChange={ ( value ) =>
										update( 'currency_position', value )
									}
								/>
							</Field>
							<Field size="m">
								<SelectControl
									__next40pxDefaultSize
									label={ __(
										'Price decimals',
										'orillacart'
									) }
									help={
										fieldError( 'fewer_decimals' ) ??
										__(
											'Amounts are priced, charged and shown with these decimals. Fewer than the currency has suit shops that price in whole amounts, as PayPal takes forints.',
											'orillacart'
										)
									}
									value={
										form.fewer_decimals === null
											? ''
											: String( form.fewer_decimals )
									}
									options={ decimalChoices(
										form.currency === settings.currency
											? settings.currency_decimals
											: null
									) }
									onChange={ ( value ) =>
										update(
											'fewer_decimals',
											value === ''
												? null
												: Number.parseInt( value, 10 )
										)
									}
								/>
							</Field>
						</Row>
						<Row>
							<Field size="xs">
								<SelectControl
									__next40pxDefaultSize
									label={ __( 'Weight unit', 'orillacart' ) }
									help={ fieldError( 'weight_unit' ) }
									value={ form.weight_unit }
									options={ settings.weight_units.map(
										( unit ) => ( {
											label: unit,
											value: unit,
										} )
									) }
									onChange={ ( value ) =>
										update( 'weight_unit', value )
									}
								/>
							</Field>
							<Field size="xs">
								<SelectControl
									__next40pxDefaultSize
									label={ __(
										'Dimension unit',
										'orillacart'
									) }
									help={ fieldError( 'dimension_unit' ) }
									value={ form.dimension_unit }
									options={ settings.dimension_units.map(
										( unit ) => ( {
											label: unit,
											value: unit,
										} )
									) }
									onChange={ ( value ) =>
										update( 'dimension_unit', value )
									}
								/>
							</Field>
						</Row>
					</Section>
					{ offered !== null && (
						<CurrenciesSection
							currency={ form.currency }
							offered={ offered.offered }
							onChange={ ( list ) =>
								others.set( { offered: list } )
							}
						/>
					) }
					<Section
						title={ __( 'Where the shop is', 'orillacart' ) }
						description={ __(
							'Taxes and shipping start from here.',
							'orillacart'
						) }
					>
						<Row>
							<Field size="m">
								<LocationFields
									countries={ countries }
									value={ {
										country: form.shop_country,
										state: form.shop_state,
									} }
									onChange={ ( location ) =>
										setForm(
											( current ) =>
												current && {
													...current,
													shop_country:
														location.country,
													shop_state: location.state,
												}
										)
									}
									countryLabel={ __(
										'Shop country',
										'orillacart'
									) }
									stateLabel={ __(
										'Shop state',
										'orillacart'
									) }
									anyState={ __(
										'— Not set —',
										'orillacart'
									) }
									optionalCountry
									countryError={ fieldError(
										'shop_country'
									) }
									stateError={ fieldError( 'shop_state' ) }
								/>
							</Field>
							<Field size="s">
								<TextControl
									__next40pxDefaultSize
									label={ __(
										'Shop postcode',
										'orillacart'
									) }
									help={ fieldError( 'shop_postcode' ) }
									value={ form.shop_postcode ?? '' }
									onChange={ ( value ) =>
										update(
											'shop_postcode',
											value.trim() === '' ? null : value
										)
									}
								/>
							</Field>
						</Row>
						<Field size="m">
							<SelectControl
								__next40pxDefaultSize
								label={ __(
									'Goods are sent from',
									'orillacart'
								) }
								help={
									fieldError( 'goods_from' ) ??
									__(
										'Choose a country only if your goods leave from another one than the shop’s, such as a supplier abroad who sends straight to your customers. All your stockrooms must be there: goods from outside the EU are taxed as imports.',
										'orillacart'
									)
								}
								value={ form.goods_from ?? '' }
								options={ [
									{
										value: '',
										label: __(
											'The shop’s country',
											'orillacart'
										),
									},
									...countries.map( ( one ) => ( {
										value: one.code,
										label: one.name,
									} ) ),
								] }
								onChange={ ( value ) =>
									update(
										'goods_from',
										value === '' ? null : value
									)
								}
							/>
						</Field>
					</Section>
					<Section title={ __( 'Selling', 'orillacart' ) }>
						<Field size="l">
							<CountriesControl
								label={ __( 'Sell to', 'orillacart' ) }
								value={ form.sell_to }
								onChange={ ( codes ) =>
									update( 'sell_to', codes )
								}
								onError={ failLoad }
								help={
									fieldError( 'sell_to' ) ??
									__(
										'Checkout offers only these countries. Empty: every country.',
										'orillacart'
									)
								}
							/>
						</Field>
						<Field size="s">
							<MoneyControl
								label={ __( 'Minimum order', 'orillacart' ) }
								help={
									fieldError( 'minimum_order' ) ??
									__(
										'The least the items must come to, after discounts, for a customer to order; the cart says how much more is needed. Empty: any amount. A shipping rate can ask for more with its own order value.',
										'orillacart'
									)
								}
								value={ form.minimum_order ?? '' }
								onChange={ ( value ) =>
									update(
										'minimum_order',
										value === '' ? null : value
									)
								}
							/>
						</Field>
						<CheckboxControl
							label={ __(
								'Catalog only: show products, take no orders',
								'orillacart'
							) }
							checked={ form.catalog_only }
							onChange={ ( value ) =>
								update( 'catalog_only', value )
							}
						/>
						<CheckboxControl
							label={ __(
								'Hide prices; shoppers ask for them',
								'orillacart'
							) }
							help={ __(
								'Products with a hidden price are not sold online. A product can show its price anyway.',
								'orillacart'
							) }
							checked={ form.hide_prices }
							onChange={ ( value ) =>
								update( 'hide_prices', value )
							}
						/>
						<CheckboxControl
							label={ __(
								'Publish a product only once its maker is named',
								'orillacart'
							) }
							help={ __(
								'And, for a maker outside the EU, a responsible person there: the EU asks every offer to show both. It holds for the editor, imports, add-ons and the assistant. Products already published stay so; the products list finds those with missing safety details.',
								'orillacart'
							) }
							checked={ form.refuse_without_maker }
							onChange={ ( value ) =>
								update( 'refuse_without_maker', value )
							}
						/>
						<CheckboxControl
							label={ __(
								'Show the lowest price of the last 30 days on sales',
								'orillacart'
							) }
							help={ __(
								'Next to a sale price, as the EU’s Omnibus directive asks of shops announcing a price reduction. The shop keeps each product’s prices from now on to know it.',
								'orillacart'
							) }
							checked={ form.show_lowest_price }
							onChange={ ( value ) =>
								update( 'show_lowest_price', value )
							}
						/>
					</Section>
					<Section title={ __( 'Orders and returns', 'orillacart' ) }>
						<Field size="xs">
							<TextControl
								__next40pxDefaultSize
								type="number"
								min={ 0 }
								label={ __( 'Low stock at', 'orillacart' ) }
								help={ __(
									'The shop hears daily of items a stockroom holds this many of or fewer. A stockroom or product can say otherwise.',
									'orillacart'
								) }
								value={ String( form.low_stock_threshold ) }
								onChange={ ( value ) =>
									update(
										'low_stock_threshold',
										Math.max( 0, Number( value ) || 0 )
									)
								}
							/>
						</Field>
						<Field size="xs">
							<TextControl
								__next40pxDefaultSize
								type="number"
								min={ 1 }
								max={ 365 }
								label={ __(
									'Cancel unpaid orders after (days)',
									'orillacart'
								) }
								help={ __(
									'Orders on hold for a bank transfer or cheque; their stock sells again and the customer hears of it. Empty: never. Cash on delivery waits.',
									'orillacart'
								) }
								value={ form.unpaid_hold_days ?? '' }
								onChange={ ( value ) =>
									update(
										'unpaid_hold_days',
										value === '' ? null : Number( value )
									)
								}
							/>
						</Field>
						<Field size="xs">
							<TextControl
								__next40pxDefaultSize
								type="number"
								min={ 1 }
								max={ 100 }
								label={ __(
									'Unpaid orders a shopper may have at once',
									'orillacart'
								) }
								help={ __(
									'Orders on hold for a bank transfer, cheque or cash on delivery hold their stock. A shopper (by account; a guest by where they order from) with this many waits for them to be paid or cancelled before ordering again. Empty: any number.',
									'orillacart'
								) }
								value={
									form.unpaid_orders_each === null
										? ''
										: String( form.unpaid_orders_each )
								}
								onChange={ ( value ) =>
									update(
										'unpaid_orders_each',
										value === ''
											? null
											: Math.max( 1, Number( value ) )
									)
								}
							/>
						</Field>
						{ form.unpaid_orders_each !== null && (
							<Field size="m">
								<SelectControl
									__next40pxDefaultSize
									label={ __(
										'A guest ordering from where that many wait',
										'orillacart'
									) }
									help={ __(
										'Guests who share an address (an office, a campus) fill it between them. Asked to confirm their email by a link sent to it, each is then counted by their own mailbox.',
										'orillacart'
									) }
									value={ form.guests_at_unpaid_limit }
									options={ [
										{
											value: 'confirm_email',
											label: __(
												'Is asked to confirm their email',
												'orillacart'
											),
										},
										{
											value: 'refuse',
											label: __(
												'Is refused',
												'orillacart'
											),
										},
									] }
									onChange={ ( value ) =>
										update(
											'guests_at_unpaid_limit',
											value
										)
									}
								/>
							</Field>
						) }
						<Field size="xs">
							<TextControl
								__next40pxDefaultSize
								type="number"
								min={ 1 }
								max={ 365 }
								label={ __(
									'Customers may return items within (days)',
									'orillacart'
								) }
								help={ __(
									'Counted from when the order shipped; customers ask from their order page, and you approve or refuse. Empty: you take no returns.',
									'orillacart'
								) }
								value={ form.return_days ?? '' }
								onChange={ ( value ) =>
									update(
										'return_days',
										value === '' ? null : Number( value )
									)
								}
							/>
						</Field>
						<Field size="xs">
							<TextControl
								__next40pxDefaultSize
								type="number"
								min={ 90 }
								max={ 3650 }
								label={ __(
									'Keep history for (days)',
									'orillacart'
								) }
								help={ __(
									'Stock movements, past prices and the record of carts left at checkout older than this are deleted daily. Orders are kept.',
									'orillacart'
								) }
								value={ String( form.history_days ) }
								onChange={ ( value ) =>
									update(
										'history_days',
										Math.max( 90, Number( value ) || 90 )
									)
								}
							/>
						</Field>

						<Field size="m">
							<SelectControl
								__next40pxDefaultSize
								label={ __(
									'Returns from a deal that gave free items',
									'orillacart'
								) }
								help={ __(
									'Two lamps bought and a third given, one sent back. Spread: each lamp refunds its share of the deal (20 of 60). The others apply once what is kept no longer earns the free lamp; the lamp sent back then refunds what it cost.',
									'orillacart'
								) }
								value={ form.free_items_on_return }
								options={ [
									{
										value: 'spread',
										label: __(
											'Each item refunds its share of the deal',
											'orillacart'
										),
									},
									{
										value: 'charged',
										label: __(
											'Keep its price from the refund',
											'orillacart'
										),
									},
									{
										value: 'come_back',
										label: __(
											'It comes back with them',
											'orillacart'
										),
									},
									{
										value: 'stay_free',
										label: __(
											'It stays free',
											'orillacart'
										),
									},
								] }
								onChange={ ( value ) =>
									update( 'free_items_on_return', value )
								}
							/>
						</Field>
						<Field size="m">
							<SelectControl
								__next40pxDefaultSize
								label={ __(
									'Reports count an order on',
									'orillacart'
								) }
								help={ __(
									'The day its money came suits periods you file; the day it was placed shows when customers ordered. Changing it counts every order again.',
									'orillacart'
								) }
								value={ form.report_day }
								options={ [
									{
										value: 'paid',
										label: __(
											'The day it was paid',
											'orillacart'
										),
									},
									{
										value: 'placed',
										label: __(
											'The day it was placed',
											'orillacart'
										),
									},
								] }
								onChange={ ( value ) =>
									update( 'report_day', value )
								}
							/>
						</Field>

						<More>
							<CheckboxControl
								label={ __(
									'Remove all shop data when the plugin is deleted',
									'orillacart'
								) }
								help={
									may( 'manage_orillacart' )
										? __(
												'Orders, products, customers’ shop data, settings and stored files go with the plugin, for good. Without it, deleting the plugin keeps them for when it comes back. The same holds for an add-on’s own tables when that add-on is deleted.',
												'orillacart'
											)
										: __(
												'Orders, products, customers’ shop data, settings and stored files go with the plugin, for good. Without it, deleting the plugin keeps them for when it comes back. Only a full shop manager changes this.',
												'orillacart'
											)
								}
								disabled={ ! may( 'manage_orillacart' ) }
								checked={ form.remove_data_on_uninstall }
								onChange={ ( value ) =>
									update( 'remove_data_on_uninstall', value )
								}
							/>
						</More>
					</Section>
				</form>
			) }
			{ form !== null && settings !== null && (
				<SaveBar
					dirty={ dirty }
					busy={ input.busy || others.busy }
					form="orillacart-settings"
					label={ __( 'Save settings', 'orillacart' ) }
				/>
			) }
			<SettingsFileSection
				onImported={ () => {
					// The file's settings replace what was typed, so a save after it does not put back what the
					// file changed.
					input.reset();
					others.reset();
					void reload( settingsKey );
					void reload( currenciesKey );
				} }
			/>
		</Page>
	);
}
