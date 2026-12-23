import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactElement } from 'react';

import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import {
	type Answers,
	fetchAnswers,
	fetchCountryProfile,
	saveAnswers,
	setupKeys,
} from './api';
import { BusinessStep } from './steps/BusinessStep';
import { EmailsStep } from './steps/EmailsStep';
import { LegalStep } from './steps/LegalStep';
import { OpenStep } from './steps/OpenStep';
import { PaymentsStep } from './steps/PaymentsStep';
import { ProductsStep } from './steps/ProductsStep';
import { ReviewStep } from './steps/ReviewStep';
import { SellingStep } from './steps/SellingStep';
import { ShippingStep } from './steps/ShippingStep';
import { TaxStep } from './steps/TaxStep';
import type { StepProps } from './steps/types';
import { Page, Skeleton } from '../shared/ui';

/** The steps in order; key is the step whose answers the server keeps, or null for one that keeps none. */
const STEPS: {
	key: string;
	label: string;
	Step: ( props: StepProps ) => ReactElement;
}[] = [
	{
		key: 'business',
		label: __( 'Your business', 'orillacart' ),
		Step: BusinessStep,
	},
	{
		key: 'selling',
		label: __( 'Customers', 'orillacart' ),
		Step: SellingStep,
	},
	{ key: 'tax', label: __( 'Tax', 'orillacart' ), Step: TaxStep },
	{
		key: 'shipping',
		label: __( 'Shipping', 'orillacart' ),
		Step: ShippingStep,
	},
	{
		key: 'payments',
		label: __( 'Payments', 'orillacart' ),
		Step: PaymentsStep,
	},
	{ key: 'legal', label: __( 'Legal', 'orillacart' ), Step: LegalStep },
	{ key: 'emails', label: __( 'Emails', 'orillacart' ), Step: EmailsStep },
	{
		key: 'products',
		label: __( 'Products', 'orillacart' ),
		Step: ProductsStep,
	},
	{ key: 'review', label: __( 'Review', 'orillacart' ), Step: ReviewStep },
	{ key: 'open', label: __( 'Open', 'orillacart' ), Step: OpenStep },
];

/** The steps whose answers the server keeps. */
const ASKED = [
	'business',
	'selling',
	'tax',
	'shipping',
	'payments',
	'legal',
	'emails',
];

/**
 * Shop → Setup: the business, who and where it sells to, tax, shipping, payments, the law, emails and products,
 * asked as questions. Answers are kept as they are given, so the setup can be left and taken up again; nothing
 * in the shop changes until the review applies them, after saying what it would do. Then the check before
 * opening, and opening the shop.
 */
export function SetupScreen() {
	const [ step, setStep ] = useState( 0 );
	const [ error, setError ] = useState< string | null >( null );
	const fail = ( failure: unknown ) => {
		setError( errorMessage( failure ) );
		// The message is above the step: the owner sees why it did not go on.
		window.scrollTo( { top: 0 } );
	};

	const answers =
		useServer( setupKeys.answers, fetchAnswers, { onError: fail } ).data ??
		null;
	// Take up the setup where it was left, once: the first step not answered yet.
	const started = useRef( false );
	useEffect( () => {
		if ( answers !== null && ! started.current ) {
			started.current = true;
			const first = ASKED.findIndex( ( key ) => ! answers[ key ] );
			setStep( first === -1 ? STEPS.length - 2 : first );
		}
	}, [ answers ] );
	const country = answers?.business?.country;
	const asked = typeof country === 'string' ? country : '';
	const profile =
		useServer(
			setupKeys.profile( asked ),
			() => fetchCountryProfile( asked ),
			{ enabled: asked !== '', onError: fail }
		).data ?? null;

	const waiting =
		typeof country === 'string' &&
		country !== '' &&
		profile?.country !== country;
	if ( answers === null || waiting ) {
		return error === null ? (
			<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
		) : (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	const current = STEPS[ step ];
	if ( current === undefined ) {
		return null;
	}
	const next = () => {
		setError( null );
		setStep( ( at ) => Math.min( at + 1, STEPS.length - 1 ) );
		window.scrollTo( { top: 0 } );
	};
	const save = ( given: Record< string, unknown > ) =>
		saveAnswers( current.key, given ).then( ( saved ) => {
			remember< Answers >( setupKeys.answers, saved );
			next();
		} );

	/**
	 * Whether a step was answered, as the server keeps it.
	 *
	 * @param key The step.
	 */
	const done = ( key: string ) => ASKED.includes( key ) && !! answers[ key ];

	return (
		<Page title={ __( 'Set up the shop', 'orillacart' ) }>
			<nav aria-label={ __( 'Setup steps', 'orillacart' ) }>
				<ol className="orillacart-setup__steps">
					{ STEPS.map( ( { key, label }, index ) => (
						<li
							key={ key }
							className={ done( key ) ? 'is-done' : undefined }
						>
							<Button
								variant="link"
								aria-current={
									index === step ? 'step' : undefined
								}
								onClick={ () => {
									setError( null );
									setStep( index );
								} }
							>
								{ label }
								{ done( key ) && (
									<span className="screen-reader-text">
										{ __( '(answered)', 'orillacart' ) }
									</span>
								) }
							</Button>
						</li>
					) ) }
				</ol>
			</nav>
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			<Card className="orillacart-card">
				<CardHeader>
					<h2>{ current.label }</h2>
				</CardHeader>
				<CardBody>
					<current.Step
						key={ current.key }
						answers={ answers }
						profile={ profile }
						save={ save }
						next={ next }
						fail={ fail }
					/>
				</CardBody>
			</Card>
			{ step > 0 && (
				<Button
					variant="tertiary"
					onClick={ () => setStep( step - 1 ) }
				>
					{ __( 'Back', 'orillacart' ) }
				</Button>
			) }
		</Page>
	);
}
