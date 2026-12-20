import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../../shared/api';
import {
	fetchOpening,
	fetchReadiness,
	finishSetup,
	openShop,
	sendTestEmail,
	setupKeys,
} from '../api';
import { remember, useAction, useServer } from '../../shared/query';
import type { StepProps } from './types';
import { Skeleton } from '../../shared/ui';

/**
 * The check before opening: what stops the shop from selling, then what is advised, each with the screen that
 * puts it right; a test email; and opening the shop once nothing stops it.
 * @param root0
 * @param root0.fail
 */
export function OpenStep( { fail }: StepProps ) {
	const readiness = useServer( setupKeys.readiness, fetchReadiness, {
		onError: fail,
	} );
	const opening = useServer( setupKeys.opening, fetchOpening, {
		onError: fail,
	} );
	// While the check runs again, it shows as loading, not as the answer before.
	const report = readiness.fetching ? null : ( readiness.data ?? null );
	const opensSoon = opening.data?.opens_soon ?? null;
	// What the latest test email came to: sent, refused, or why it could not be asked.
	const [ unsent, setUnsent ] = useState< string | null >( null );
	const emailed = useAction(
		() =>
			sendTestEmail().then( ( sent ) =>
				sent.sent
					? sprintf(
							/* translators: %s: an email address */
							__(
								'A test order confirmation went to %s: see that it arrived, and not in spam.',
								'orillacart'
							),
							sent.to
						)
					: __(
							'The site could not send the test email: it needs a working mail setup, such as an SMTP plugin.',
							'orillacart'
						)
			),
		{ onError: ( error ) => setUnsent( errorMessage( error ) ) }
	);
	const email = emailed.result ?? unsent;
	const [ busy, setBusy ] = useState( false );

	const check = () => {
		readiness.reload();
		opening.reload();
	};

	if ( report === null || opensSoon === null ) {
		return <Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />;
	}
	const link = ( fix: string | null ) =>
		fix === null ? null : (
			<>
				{ ' ' }
				<a href={ `admin.php?page=orillacart-${ fix }` }>
					{ __( 'Put it right', 'orillacart' ) }
				</a>
			</>
		);

	return (
		<>
			{ report.stops.length > 0 ? (
				<>
					<h3>{ __( 'Before the shop can sell', 'orillacart' ) }</h3>
					<ul className="orillacart-setup__stops">
						{ report.stops.map( ( stop ) => (
							<li key={ stop.key }>
								{ stop.message }
								{ link( stop.fix ) }
							</li>
						) ) }
					</ul>
				</>
			) : (
				<Notice status="success" isDismissible={ false }>
					{ __(
						'Nothing stops the shop from selling.',
						'orillacart'
					) }
				</Notice>
			) }
			{ report.advice.length > 0 && (
				<>
					<h3>{ __( 'Advised', 'orillacart' ) }</h3>
					<ul>
						{ report.advice.map( ( advice ) => (
							<li key={ advice.key }>
								{ advice.message }
								{ link( advice.fix ) }
							</li>
						) ) }
					</ul>
				</>
			) }
			<p>
				<Button variant="secondary" onClick={ check }>
					{ __( 'Check again', 'orillacart' ) }
				</Button>{ ' ' }
				<Button
					variant="secondary"
					onClick={ () => {
						setUnsent( null );
						void emailed.run( undefined );
					} }
				>
					{ __( 'Send a test email', 'orillacart' ) }
				</Button>
			</p>
			{ email !== null && (
				<Notice status="info" isDismissible={ false }>
					{ email }
				</Notice>
			) }
			{ opensSoon ? (
				<>
					<p>
						{ __(
							'Visitors see “Opening soon”; you see the real shop. Place a test order before you open it.',
							'orillacart'
						) }
					</p>
					<Button
						variant="primary"
						isBusy={ busy }
						disabled={ busy || ! report.ready }
						onClick={ () => {
							setBusy( true );
							openShop()
								.then( finishSetup )
								.then( () =>
									remember( setupKeys.opening, {
										opens_soon: false,
									} )
								)
								.catch( fail )
								.finally( () => setBusy( false ) );
						} }
					>
						{ __( 'Open the shop', 'orillacart' ) }
					</Button>
				</>
			) : (
				<>
					<Notice status="success" isDismissible={ false }>
						{ __( 'The shop is open.', 'orillacart' ) }
					</Notice>
					<p>
						<a
							className="button button-primary"
							href="admin.php?page=orillacart-orders"
						>
							{ __( 'Go to the orders', 'orillacart' ) }
						</a>{ ' ' }
						<a
							className="button"
							href="admin.php?page=orillacart-status"
						>
							{ __( 'The shop’s status', 'orillacart' ) }
						</a>
					</p>
				</>
			) }
		</>
	);
}
