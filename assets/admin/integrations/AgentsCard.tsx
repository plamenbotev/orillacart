import {
	Card,
	CardBody,
	CardHeader,
	Notice,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { money } from '../shared/money';
import {
	type AgentCommerce,
	fetchAgentCommerce,
	saveAgentCommerce,
} from './api';

/**
 * Shoppers' AI agents (design 75): agents that shop for people find the shop's products and prepare a checkout
 * through the Universal Commerce Protocol; the buyer pays at the shop's own checkout, through the link the agent
 * hands them.
 */
export function AgentsCard() {
	const [ state, setState ] = useState< AgentCommerce | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		fetchAgentCommerce()
			.then( setState )
			.catch( ( failure ) => setError( errorMessage( failure ) ) );
	}, [] );

	const save = ( changes: Parameters< typeof saveAgentCommerce >[ 0 ] ) => {
		setSaving( true );
		setError( null );
		saveAgentCommerce( changes )
			.then( setState )
			.catch( ( failure ) => setError( errorMessage( failure ) ) )
			.finally( () => setSaving( false ) );
	};

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ __( 'Shoppers’ AI agents (UCP)', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'AI agents that shop for people can find your products and prepare an order through the Universal Commerce Protocol. The buyer always pays at your own checkout, through a link the agent gives them: your terms, payment methods and emails, as for any order.',
						'orillacart'
					) }
				</p>
				{ error !== null && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ state !== null && (
					<>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Let shoppers’ agents buy here',
								'orillacart'
							) }
							checked={ state.on }
							disabled={ saving }
							onChange={ ( on ) => save( { on } ) }
						/>
						{ state.on && (
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Only agents that sign their requests',
									'orillacart'
								) }
								help={ __(
									'A signature proves which platform sent a request and that nobody changed it on the way. It is always checked when a request has one. Switch this on to turn away agents that send none; some agents do not sign yet.',
									'orillacart'
								) }
								checked={ state.signatures_required }
								disabled={ saving }
								onChange={ ( required ) =>
									save( { signatures_required: required } )
								}
							/>
						) }
						{ state.on && (
							<p>
								{ __(
									'Agents find the shop at',
									'orillacart'
								) }{ ' ' }
								<code>{ state.profile }</code>
								<br />
								{ __(
									'Protocol version:',
									'orillacart'
								) }{ ' ' }
								<code>{ state.version }</code>
							</p>
						) }
						<AgentsWork activity={ state.activity } />
					</>
				) }
			</CardBody>
		</Card>
	);
}

/**
 * What agents did here lately, by platform, and the last errors they were answered: shown once there is any.
 * @param props
 * @param props.activity
 */
function AgentsWork( { activity }: { activity: AgentCommerce[ 'activity' ] } ) {
	if ( activity.platforms.length === 0 && activity.errors.length === 0 ) {
		return null;
	}
	return (
		<>
			{ activity.platforms.length > 0 && (
				<table className="widefat striped orillacart-agents-work">
					<caption>
						{ sprintf(
							/* translators: %d: number of days */
							__(
								'What agents did in the last %d days',
								'orillacart'
							),
							activity.days
						) }
					</caption>
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Platform', 'orillacart' ) }
							</th>
							<th scope="col">
								{ __( 'Checkouts started', 'orillacart' ) }
							</th>
							<th scope="col">
								{ __( 'Opened by the buyer', 'orillacart' ) }
							</th>
							<th scope="col">
								{ __( 'Ordered', 'orillacart' ) }
							</th>
							<th scope="col">
								{ __( 'Abandoned', 'orillacart' ) }
							</th>
							<th scope="col">
								{ __( 'Paid orders', 'orillacart' ) }
							</th>
							<th scope="col">{ __( 'Sales', 'orillacart' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ activity.platforms.map( ( row ) => (
							<tr key={ row.platform }>
								<th scope="row">{ row.platform }</th>
								<td>{ row.started }</td>
								<td>{ row.handed }</td>
								<td>{ row.completed }</td>
								<td>{ row.abandoned }</td>
								<td>{ row.orders }</td>
								<td>
									{ money( row.total, activity.currency ) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
			{ activity.errors.length > 0 && (
				<>
					<h3>
						{ __( 'What stopped agents lately', 'orillacart' ) }
					</h3>
					<ul className="orillacart-agents-errors">
						{ activity.errors.map( ( error ) => (
							<li
								key={ `${ error.at }${ error.platform }${ error.operation }${ error.code }` }
							>
								<strong>{ error.platform }</strong>
								{ ' · ' }
								<code>{ error.operation }</code>
								{ ' · ' }
								<code>{ error.code }</code>
								{ ' · ' }
								{ new Date( error.at ).toLocaleString() }
								<br />
								<span>{ error.text }</span>
							</li>
						) ) }
					</ul>
				</>
			) }
		</>
	);
}
