import {
	Button,
	CheckboxControl,
	Notice,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { errorMessage } from '../shared/api';
import { SettingFields } from '../shared/SettingFields';
import {
	Badge,
	type Column,
	DataTable,
	Field,
	OnOff,
	Page,
	Row,
	Section,
	useSortedByMoving,
} from '../shared/ui';
import {
	fetchPaymentMethods,
	paymentMethodsKey,
	type PaymentMethod,
	type PaymentMethodInput,
	type PaymentTranslations,
	savePaymentMethod,
	sortPaymentMethods,
} from './api';
import { CountriesControl } from '../shared/CountriesControl';
import { countryName } from '../shared/countryName';
import { useForm } from '../shared/useForm';
import { DecimalControl, MoneyControl } from '../shared/MoneyControl';
import { remember, useServer } from '../shared/query';
import { TranslationFields, useOtherLanguages } from '../shared/Translations';

const NO_METHODS: PaymentMethod[] = [];

/**
 * The Shop → Payments screen: the ways customers can pay, each turned on and set up here.
 */
export function PaymentsScreen() {
	const [ editing, setEditing ] = useState< string | null >( null );
	const [ error, setError ] = useState< string | null >( null );

	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const methods =
		useServer( paymentMethodsKey, fetchPaymentMethods, { onError: fail } )
			.data ?? null;
	const { rows: shown, column: position } = useSortedByMoving(
		methods ?? NO_METHODS,
		( list ) =>
			sortPaymentMethods( list.map( ( method ) => method.gateway ) ),
		( method ) => method.name,
		{
			onSaved: ( list ) => remember( paymentMethodsKey, list ),
			onError: fail,
		}
	);
	const keep = ( saved: PaymentMethod ) =>
		remember< PaymentMethod[] >( paymentMethodsKey, ( list ) =>
			list?.map( ( current ) =>
				current.gateway === saved.gateway ? saved : current
			)
		);

	const open = methods?.find( ( method ) => method.gateway === editing );
	const columns: Column< PaymentMethod >[] = [
		{
			id: 'name',
			label: __( 'Method', 'orillacart' ),
			render: ( method ) => (
				<Button
					variant="link"
					onClick={ () => setEditing( method.gateway ) }
				>
					{ method.name }
				</Button>
			),
		},
		{
			id: 'active',
			label: __( 'Offered', 'orillacart' ),
			nowrap: true,
			render: ( method ) => (
				<div className="oc-badges">
					<OnOff
						name={ method.name }
						on={ method.active }
						save={ ( active ) =>
							savePaymentMethod( method.gateway, {
								...inputOf( method ),
								active,
							} ).then( ( saved ) => {
								keep( saved );
								return saved.active;
							} )
						}
						onError={ fail }
					/>
					{ method.active && method.not_ready !== null && (
						<Badge tone="warning">
							{ __( 'Not ready', 'orillacart' ) }
						</Badge>
					) }
				</div>
			),
		},
		{
			id: 'countries',
			label: __( 'Billing countries', 'orillacart' ),
			render: ( method ) =>
				method.countries.length === 0
					? __( 'Every country', 'orillacart' )
					: method.countries.map( countryName ).join( ', ' ),
		},
		{
			id: 'fee',
			label: __( 'Fee', 'orillacart' ),
			align: 'end',
			render: ( method ) =>
				Number( method.fee ) === 0 && Number( method.fee_percent ) === 0
					? '—'
					: [
							Number( method.fee ) === 0 ? null : method.fee,
							Number( method.fee_percent ) === 0
								? null
								: `${ method.fee_percent } %`,
						]
							.filter( Boolean )
							.join( ' + ' ),
		},
		position,
	];

	return (
		<Page
			title={ __( 'Payments', 'orillacart' ) }
			description={ __(
				'Checkout offers the methods that are on and serve the customer’s billing country, in this order. Orders paid offline wait on hold until you have the money.',
				'orillacart'
			) }
			error={ error }
			onDismissError={ () => setError( null ) }
		>
			{ open && (
				<MethodCard
					key={ open.gateway }
					method={ open }
					onClose={ () => setEditing( null ) }
					onSaved={ keep }
					onError={ fail }
				/>
			) }
			<Section>
				<DataTable
					columns={ columns }
					rows={ shown }
					rowKey={ ( method ) => method.gateway }
					loading={ methods === null && error === null }
					caption={ __( 'Payment methods', 'orillacart' ) }
				/>
			</Section>
		</Page>
	);
}

interface MethodCardProps {
	method: PaymentMethod;
	onClose: () => void;
	onSaved: ( method: PaymentMethod ) => void;
	onError: ( error: unknown ) => void;
}

const inputOf = ( method: PaymentMethod ): PaymentMethodInput => ( {
	name: method.name,
	active: method.active,
	countries: method.countries,
	instructions: method.instructions,
	receipt_note: method.receipt_note,
	settings: method.settings,
	fee: method.fee,
	fee_percent: method.fee_percent,
	fee_label: method.fee_label,
	...( method.translations && { translations: method.translations } ),
} );

function MethodCard( { method, onClose, onSaved, onError }: MethodCardProps ) {
	// The fees compare as numbers: "2.5" typed is "2.50" saved.
	const form = useForm( inputOf( method ), {
		onError,
		decimals: [ 'fee', 'fee_percent' ],
	} );
	const draft = form.draft;
	const setDraft = form.set;
	const languages = useOtherLanguages();
	const translate = (
		field: keyof PaymentTranslations,
		label: string,
		multiline = false
	) => (
		<TranslationFields
			label={ label }
			languages={ languages }
			multiline={ multiline }
			value={ draft.translations?.[ field ] }
			onChange={ ( text ) =>
				setDraft( {
					...draft,
					translations: { ...draft.translations, [ field ]: text },
				} )
			}
		/>
	);
	const busy = form.busy;

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		void form
			.save(
				( sent ) =>
					savePaymentMethod( method.gateway, {
						...sent,
						fee: sent.fee.trim() === '' ? '0' : sent.fee.trim(),
						fee_percent:
							sent.fee_percent.trim() === ''
								? '0'
								: sent.fee_percent.trim(),
					} ),
				{
					form: inputOf,
					saved: ( saved ) =>
						sprintf(
							/* translators: %s: payment method name */
							__( '%s saved.', 'orillacart' ),
							saved.name
						),
				}
			)
			.then( ( saved ) => saved && onSaved( saved ) );
	};
	const setSetting = ( key: string, value: string | boolean ) =>
		setDraft( {
			...draft,
			settings: { ...draft.settings, [ key ]: value },
		} );

	const formId = `orillacart-payment-${ method.gateway }`;

	return (
		<Section
			title={ method.name }
			titleAside={
				<Badge tone={ draft.active ? 'success' : 'neutral' }>
					{ draft.active
						? __( 'Active', 'orillacart' )
						: __( 'Off', 'orillacart' ) }
				</Badge>
			}
			description={
				method.notification_url !== null && (
					<>
						{ __( 'Webhook address:', 'orillacart' ) }{ ' ' }
						<code>{ method.notification_url }</code>
					</>
				)
			}
			action={
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Close', 'orillacart' ) }
				</Button>
			}
			footer={
				<Button
					variant="primary"
					type="submit"
					form={ formId }
					isBusy={ busy }
					disabled={ busy || draft.name.trim() === '' }
				>
					{ sprintf(
						/* translators: %s: what is saved: a payment method, a carrier or a stockroom */
						__( 'Save %s', 'orillacart' ),
						method.name
					) }
				</Button>
			}
		>
			{ method.active && method.not_ready !== null && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: what the payment method needs */
						__( 'Checkout does not offer it. %s', 'orillacart' ),
						method.not_ready
					) }
				</Notice>
			) }
			<form id={ formId } onSubmit={ submit }>
				<Row>
					<Field size="m">
						<TextControl
							__next40pxDefaultSize
							label={ __( 'Name at checkout', 'orillacart' ) }
							value={ draft.name }
							onChange={ ( name ) =>
								setDraft( { ...draft, name } )
							}
						/>
					</Field>
				</Row>
				{ translate( 'name', __( 'Name at checkout', 'orillacart' ) ) }
				<CheckboxControl
					label={ __( 'Active', 'orillacart' ) }
					help={ __( 'Checkout offers it.', 'orillacart' ) }
					checked={ draft.active }
					onChange={ ( active ) => setDraft( { ...draft, active } ) }
				/>
				<Field size="m">
					<CountriesControl
						label={ __( 'Billing countries', 'orillacart' ) }
						help={ __( 'Empty for every country.', 'orillacart' ) }
						value={ draft.countries }
						onChange={ ( countries ) =>
							setDraft( { ...draft, countries } )
						}
						onError={ onError }
					/>
				</Field>
				<Field size="l">
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Instructions at checkout', 'orillacart' ) }
						rows={ 3 }
						value={ draft.instructions }
						onChange={ ( instructions ) =>
							setDraft( { ...draft, instructions } )
						}
					/>
				</Field>
				{ translate(
					'instructions',
					__( 'Instructions at checkout', 'orillacart' ),
					true
				) }
				<Field size="l">
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Note on the receipt', 'orillacart' ) }
						help={ __(
							'Such as your bank details for a bank transfer.',
							'orillacart'
						) }
						rows={ 3 }
						value={ draft.receipt_note }
						onChange={ ( receiptNote ) =>
							setDraft( { ...draft, receipt_note: receiptNote } )
						}
					/>
				</Field>
				{ translate(
					'receipt_note',
					__( 'Note on the receipt', 'orillacart' ),
					true
				) }
				<SettingFields
					fields={ method.fields }
					values={ draft.settings }
					secretsSet={ method.secrets_set }
					onChange={ setSetting }
				/>
				<h3>{ __( 'Fee', 'orillacart' ) }</h3>
				<p className="description">
					{ __(
						'What an order paid this way pays besides its items and shipping, taxed at the default tax group. Leave both at 0 for none.',
						'orillacart'
					) }
				</p>
				<Row>
					<Field size="xs">
						<MoneyControl
							label={ __( 'Fixed amount', 'orillacart' ) }
							value={ draft.fee }
							onChange={ ( fee ) =>
								setDraft( { ...draft, fee } )
							}
						/>
					</Field>
					<Field size="xs">
						<DecimalControl
							label={ __( 'Percentage', 'orillacart' ) }
							help={ __(
								'Of the items and shipping.',
								'orillacart'
							) }
							value={ draft.fee_percent }
							onChange={ ( percent ) =>
								setDraft( { ...draft, fee_percent: percent } )
							}
						/>
					</Field>
					<Field size="m">
						<TextControl
							__next40pxDefaultSize
							label={ __( 'Name in the totals', 'orillacart' ) }
							help={ __(
								'Such as "Cash on delivery fee". Empty for the method\'s name.',
								'orillacart'
							) }
							value={ draft.fee_label }
							onChange={ ( label ) =>
								setDraft( { ...draft, fee_label: label } )
							}
						/>
					</Field>
				</Row>
				{ translate(
					'fee_label',
					__( 'Name in the totals', 'orillacart' )
				) }
			</form>
		</Section>
	);
}
