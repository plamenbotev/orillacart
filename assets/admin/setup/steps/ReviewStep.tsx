import { Button, CheckboxControl, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../../shared/api';
import { useAction, useServer } from '../../shared/query';
import {
	applyPlan,
	fetchOpening,
	fetchPlan,
	fetchSetup,
	type Plan,
	saveAnswers,
	setupKeys,
} from '../api';
import { answered, flag, type StepProps } from './types';
import { Skeleton } from '../../shared/ui';

const STEP_NAMES: Record< string, string > = {
	opening: __( 'Opening', 'orillacart' ),
	business: __( 'Your business', 'orillacart' ),
	selling: __( 'Customers', 'orillacart' ),
	tax: __( 'Tax', 'orillacart' ),
	shipping: __( 'Shipping', 'orillacart' ),
	payments: __( 'Payments', 'orillacart' ),
	legal: __( 'Legal', 'orillacart' ),
	emails: __( 'Emails', 'orillacart' ),
};

/**
 * What the answers would change, in words, before anything is saved; then applying it, keeping what there is
 * unless the owner chooses to replace it.
 * @param root0
 * @param root0.answers
 * @param root0.next
 * @param root0.fail
 */
export function ReviewStep( { answers, next, fail }: StepProps ) {
	// The owner's answer on opening; null while the step's own suggestion stands.
	const [ chosen, setChosen ] = useState< boolean | null >(
		answers.opening
			? flag( answered( answers, 'opening' ), 'opens_soon', true )
			: null
	);
	// Each choice, and each plan the shop moved on from, asks for the plan anew: only the latest one shows.
	const [ turn, setTurn ] = useState( 0 );
	// What the owner ticked to replace, for the plan they ticked it in.
	const [ ticked, setTicked ] = useState< {
		fingerprint: string;
		keys: string[];
	} | null >( null );
	const setup = useServer( setupKeys.setup, fetchSetup, {
		enabled: chosen === null,
		onError: fail,
	} ).data;
	const opening = useServer( setupKeys.opening, fetchOpening, {
		enabled: chosen === null,
		onError: fail,
	} ).data;
	// Not asked yet: "Opening soon" for a shop not set up and open already.
	const suggested =
		setup === undefined || opening === undefined
			? null
			: ! setup.finished || opening.opens_soon;
	const soon = chosen ?? suggested;
	const plan: Plan | null =
		useServer(
			setupKeys.plan( soon ?? false, turn ),
			() =>
				saveAnswers( 'opening', { opens_soon: soon ?? false } ).then(
					fetchPlan
				),
			{ enabled: soon !== null, onError: fail }
		).data ?? null;
	const apply = useAction(
		( chosenPlan: { fingerprint: string; replace: string[] } ) =>
			applyPlan( chosenPlan.fingerprint, chosenPlan.replace ),
		{
			onError: ( error: unknown ) => {
				// A plan the shop moved on from: show the new one.
				fail( errorMessage( error ) );
				setTurn( ( at ) => at + 1 );
			},
		}
	);
	const result = apply.result ?? null;
	const busy = apply.busy;

	if ( plan === null || soon === null ) {
		return <Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />;
	}
	const steps = Array.from(
		new Set( plan.changes.map( ( change ) => change.step ) )
	);
	const warnings = plan.changes.filter(
		( change ) => change.warning !== null
	).length;
	const replace =
		ticked?.fingerprint === plan.fingerprint
			? ticked.keys
			: plan.changes
					.filter( ( change ) => change.replace )
					.map( ( change ) => change.key );
	const setReplace = ( change: ( current: string[] ) => string[] ) =>
		setTicked( {
			fingerprint: plan.fingerprint,
			keys: change( replace ),
		} );

	return (
		<>
			<CheckboxControl
				label={ __(
					'Visitors see “Opening soon” until I open the shop',
					'orillacart'
				) }
				checked={ soon }
				onChange={ ( on ) => {
					setChosen( on );
					setTurn( ( at ) => at + 1 );
				} }
			/>
			{ plan.changes.length === 0 ? (
				<p>
					{ __(
						'Nothing to change: the shop is as the answers say.',
						'orillacart'
					) }
				</p>
			) : (
				<p>
					{ warnings > 0
						? sprintf(
								/* translators: %d: how many changes need a look */
								__(
									'Nothing is saved yet. Look at what the setup would do; %d of them need a look.',
									'orillacart'
								),
								warnings
							)
						: __(
								'Nothing is saved yet. Look at what the setup would do.',
								'orillacart'
							) }
				</p>
			) }
			{ steps.map( ( step ) => (
				<section key={ step } className="orillacart-setup__plan">
					<h3>{ STEP_NAMES[ step ] ?? step }</h3>
					<ul>
						{ plan.changes
							.filter( ( change ) => change.step === step )
							.map( ( change ) => (
								<li key={ change.key }>
									<p>{ change.summary }</p>
									{ change.details.length > 0 && (
										<ul>
											{ change.details.map(
												( detail ) => (
													<li key={ detail }>
														{ detail }
													</li>
												)
											) }
										</ul>
									) }
									{ change.warning !== null && (
										<Notice
											status="warning"
											isDismissible={ false }
										>
											{ change.warning }
										</Notice>
									) }
									{ change.existing !== null && (
										<CheckboxControl
											label={
												change.removes
													? sprintf(
															/* translators: %s: what the shop has now, such as "It still has BG 9%." */
															__(
																'%s Remove it.',
																'orillacart'
															),
															change.existing
														)
													: sprintf(
															/* translators: %s: what the shop has now */
															__(
																'%s Replace it.',
																'orillacart'
															),
															change.existing
														)
											}
											checked={ replace.includes(
												change.key
											) }
											onChange={ ( on ) =>
												setReplace( ( current ) =>
													on
														? [
																...current,
																change.key,
															]
														: current.filter(
																( key ) =>
																	key !==
																	change.key
															)
												)
											}
										/>
									) }
								</li>
							) ) }
					</ul>
				</section>
			) ) }
			{ result?.refused && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: why the change was refused */
						__(
							'The setup stopped at a change it could not make: %s Put it right, then apply again: what is done stays done.',
							'orillacart'
						),
						result.refused.reason
					) }
				</Notice>
			) }
			<Button
				variant="primary"
				isBusy={ busy }
				disabled={ busy }
				onClick={ () => {
					if ( plan.changes.length === 0 ) {
						next();
						return;
					}
					void apply
						.run( { fingerprint: plan.fingerprint, replace } )
						.then( ( applied ) => {
							if ( applied?.refused === null ) {
								next();
							}
						} );
				} }
			>
				{ plan.changes.length === 0
					? __( 'Go on', 'orillacart' )
					: __( 'Apply the setup', 'orillacart' ) }
			</Button>
		</>
	);
}
