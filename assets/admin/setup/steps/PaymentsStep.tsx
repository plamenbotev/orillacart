import {
	Button,
	CheckboxControl,
	Notice,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import {
	fetchPaymentMethods,
	type PaymentMethod,
	savePaymentMethod,
} from '../../payments/api';
import { errorMessage } from '../../shared/api';
import { SettingFields, type SettingValues } from '../../shared/SettingFields';
import { remember, useServer } from '../../shared/query';
import { type SettingsTest, setupKeys, testPaymentSettings } from '../api';
import { answered, flag, text, type StepProps } from './types';

/** The ways to pay that need no account elsewhere, which the plan sets up. */
const OFFLINE = [ 'bank_transfer', 'cash_on_delivery', 'cheque' ];

/**
 * Payments: bank transfer into the shop's account, cash on delivery at home, cheques; and the gateways that
 * need an account elsewhere (PayPal, add-ons'), whose keys are saved on them at once and tried there.
 * @param root0
 * @param root0.answers
 * @param root0.save
 * @param root0.fail
 * @param root0.profile
 */
export function PaymentsStep( { answers, profile, save, fail }: StepProps ) {
	const given = answered( answers, 'payments' );
	const business = answered( answers, 'business' );
	const bank = ( given.bank ?? {} ) as Record< string, unknown >;
	const [ form, setForm ] = useState( {
		bank_transfer: flag( given, 'bank_transfer', true ),
		cash_on_delivery: flag( given, 'cash_on_delivery', false ),
		cheque: flag( given, 'cheque', false ),
	} );
	const [ account, setAccount ] = useState( {
		holder: text( bank, 'holder', text( business, 'legal_name' ) ),
		account: text( bank, 'account' ),
		bank_code: text( bank, 'bank_code' ),
		bank_name: text( bank, 'bank_name' ),
	} );
	const iban = profile?.iban ?? true;
	const online =
		useServer( setupKeys.paymentMethods, fetchPaymentMethods, {
			onError: fail,
		} ).data?.filter(
			( method ) => ! OFFLINE.includes( method.gateway )
		) ?? null;
	const [ busy, setBusy ] = useState( false );

	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				setBusy( true );
				save( {
					...form,
					bank:
						form.bank_transfer && account.account !== ''
							? account
							: null,
				} )
					.catch( fail )
					.finally( () => setBusy( false ) );
			} }
		>
			<CheckboxControl
				label={ __( 'Bank transfer', 'orillacart' ) }
				help={ __(
					'Customers pay into the shop’s account; the order waits for the money.',
					'orillacart'
				) }
				checked={ form.bank_transfer }
				onChange={ ( on ) => setForm( { ...form, bank_transfer: on } ) }
			/>
			{ form.bank_transfer && (
				<fieldset className="orillacart-setup__zone">
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Account holder', 'orillacart' ) }
						value={ account.holder }
						onChange={ ( value ) =>
							setAccount( { ...account, holder: value } )
						}
						required
					/>
					<TextControl
						__next40pxDefaultSize
						label={
							iban
								? __( 'IBAN', 'orillacart' )
								: __( 'Account number', 'orillacart' )
						}
						value={ account.account }
						onChange={ ( value ) =>
							setAccount( { ...account, account: value } )
						}
						required
					/>
					<div className="orillacart-setup__row">
						<TextControl
							__next40pxDefaultSize
							label={
								iban
									? __( 'BIC', 'orillacart' )
									: __(
											'Routing number or sort code',
											'orillacart'
										)
							}
							value={ account.bank_code }
							onChange={ ( value ) =>
								setAccount( { ...account, bank_code: value } )
							}
						/>
						<TextControl
							__next40pxDefaultSize
							label={ __( 'Bank', 'orillacart' ) }
							value={ account.bank_name }
							onChange={ ( value ) =>
								setAccount( { ...account, bank_name: value } )
							}
						/>
					</div>
				</fieldset>
			) }
			<CheckboxControl
				label={ __( 'Cash on delivery', 'orillacart' ) }
				help={ __(
					'Offered in the shop’s own country only.',
					'orillacart'
				) }
				checked={ form.cash_on_delivery }
				onChange={ ( on ) =>
					setForm( { ...form, cash_on_delivery: on } )
				}
			/>
			<CheckboxControl
				label={ __( 'Cheque', 'orillacart' ) }
				checked={ form.cheque }
				onChange={ ( on ) => setForm( { ...form, cheque: on } ) }
			/>
			{ online === null ? (
				<Spinner />
			) : (
				online.map( ( method ) => (
					<GatewaySetup key={ method.gateway } method={ method } />
				) )
			) }
			<Button
				variant="primary"
				type="submit"
				isBusy={ busy }
				disabled={ busy }
			>
				{ __( 'Save and go on', 'orillacart' ) }
			</Button>
		</form>
	);
}

/**
 * A gateway with an account elsewhere: its keys, tried at the provider, saved on the gateway at once.
 * @param root0
 * @param root0.method
 */
function GatewaySetup( { method: saved }: { method: PaymentMethod } ) {
	const [ values, setValues ] = useState< SettingValues >( saved.settings );
	const [ test, setTest ] = useState< SettingsTest | null >( null );
	const [ problem, setProblem ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( false );

	const store = ( active: boolean ) => {
		setBusy( true );
		setProblem( null );
		savePaymentMethod( saved.gateway, {
			name: saved.name,
			active,
			position: saved.position,
			countries: saved.countries,
			instructions: saved.instructions,
			receipt_note: saved.receipt_note,
			settings: values,
			fee: saved.fee,
			fee_percent: saved.fee_percent,
			fee_label: saved.fee_label,
		} )
			.then( ( stored ) =>
				// The gateway as saved, in the list of the ways to pay everywhere it is shown.
				remember< PaymentMethod[] >(
					setupKeys.paymentMethods,
					( methods ) =>
						methods?.map( ( one ) =>
							one.gateway === stored.gateway ? stored : one
						)
				)
			)
			.catch( ( error: unknown ) => setProblem( errorMessage( error ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<fieldset className="orillacart-setup__zone">
			<legend>{ saved.name }</legend>
			<SettingFields
				fields={ saved.fields }
				values={ values }
				secretsSet={ saved.secrets_set }
				onChange={ ( key, value ) =>
					setValues( ( current ) => ( {
						...current,
						[ key ]: value,
					} ) )
				}
			/>
			{ test !== null && (
				<Notice
					status={ test.works ? 'success' : 'error' }
					isDismissible={ false }
				>
					{ test.works
						? __( 'The keys work.', 'orillacart' )
						: test.problem }
				</Notice>
			) }
			{ problem !== null && (
				<Notice status="error" isDismissible={ false }>
					{ problem }
				</Notice>
			) }
			{ saved.active && saved.not_ready === null && (
				<Notice status="success" isDismissible={ false }>
					{ __( 'Customers can pay this way.', 'orillacart' ) }
				</Notice>
			) }
			{ saved.testable && (
				<Button
					variant="secondary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ async () => {
						setBusy( true );
						try {
							setTest(
								await testPaymentSettings(
									saved.gateway,
									values
								)
							);
						} catch ( error ) {
							setTest( {
								works: false,
								problem: errorMessage( error ),
							} );
						}
						setBusy( false );
					} }
				>
					{ __( 'Test the keys', 'orillacart' ) }
				</Button>
			) }{ ' ' }
			<Button
				variant="secondary"
				disabled={ busy }
				onClick={ () => store( ! saved.active ) }
			>
				{ saved.active
					? __( 'Turn it off', 'orillacart' )
					: __( 'Save and turn it on', 'orillacart' ) }
			</Button>
		</fieldset>
	);
}
