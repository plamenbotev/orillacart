import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
	TextareaControl,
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
							<WhichPlatforms
								state={ state }
								saving={ saving }
								save={ save }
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
						{ state.on && (
							<AccountLinking
								state={ state }
								saving={ saving }
								save={ save }
							/>
						) }
						<AgentsWork activity={ state.activity } />
					</>
				) }
			</CardBody>
		</Card>
	);
}

/**
 * Which platforms' agents may buy (PLAN 674): any, only the ones the owner names, or any but those.
 * @param props
 * @param props.state
 * @param props.saving
 * @param props.save
 */
function WhichPlatforms( {
	state,
	saving,
	save,
}: {
	state: AgentCommerce;
	saving: boolean;
	save: ( changes: Parameters< typeof saveAgentCommerce >[ 0 ] ) => void;
} ) {
	const [ names, setNames ] = useState( state.platform_names.join( '\n' ) );
	useEffect(
		() => setNames( state.platform_names.join( '\n' ) ),
		[ state.platform_names ]
	);
	return (
		<>
			<SelectControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Platforms whose agents may buy', 'orillacart' ) }
				help={ __(
					'A platform is named by the address in the profile its agents send, such as agents.example.com; the table below shows the ones that came. An agent that does not sign its requests can name any platform, so also switch on “Only agents that sign their requests” where the choice must hold.',
					'orillacart'
				) }
				value={ state.platforms }
				disabled={ saving }
				options={ [
					{ value: 'any', label: __( 'Any', 'orillacart' ) },
					{
						value: 'only',
						label: __( 'Only the ones I name', 'orillacart' ),
					},
					{
						value: 'except',
						label: __( 'Any but the ones I name', 'orillacart' ),
					},
				] }
				onChange={ ( platforms ) => save( { platforms } ) }
			/>
			{ state.platforms !== 'any' && (
				<>
					<TextareaControl
						__nextHasNoMarginBottom
						label={
							state.platforms === 'only'
								? __(
										'Platforms that may buy, one a line',
										'orillacart'
									)
								: __(
										'Platforms turned away, one a line',
										'orillacart'
									)
						}
						value={ names }
						disabled={ saving }
						onChange={ setNames }
					/>
					<Button
						variant="secondary"
						disabled={
							saving ||
							names === state.platform_names.join( '\n' )
						}
						onClick={ () =>
							save( {
								platform_names: names
									.split( '\n' )
									.map( ( line ) => line.trim() )
									.filter( ( line ) => line !== '' ),
							} )
						}
					>
						{ __( 'Save the list', 'orillacart' ) }
					</Button>
				</>
			) }
		</>
	);
}

/**
 * Whether buyers may link their account to a platform's agents (design 76), and which platforms may ask.
 * @param props
 * @param props.state
 * @param props.saving
 * @param props.save
 */
function AccountLinking( {
	state,
	saving,
	save,
}: {
	state: AgentCommerce;
	saving: boolean;
	save: ( changes: Parameters< typeof saveAgentCommerce >[ 0 ] ) => void;
} ) {
	const [ platforms, setPlatforms ] = useState(
		state.link_platforms.join( '\n' )
	);
	useEffect(
		() => setPlatforms( state.link_platforms.join( '\n' ) ),
		[ state.link_platforms ]
	);
	if ( ! state.linking_available ) {
		return (
			<p>
				{ __(
					'Buyers cannot link their account to an agent on this site yet: it needs pretty permalinks and https.',
					'orillacart'
				) }
			</p>
		);
	}
	return (
		<>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __(
					'Buyers may link their account to an agent',
					'orillacart'
				) }
				help={ __(
					'A customer who says yes on your shop’s own page lets one platform’s agents shop as them: with their prices and saved addresses, and reading their orders. They still pay at your checkout, and can unlink on their account page. Only the platforms you name below may ask.',
					'orillacart'
				) }
				checked={ state.linking }
				disabled={ saving }
				onChange={ ( linking ) => save( { linking } ) }
			/>
			{ state.linking && (
				<>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __(
							'Platforms that may ask, one a line',
							'orillacart'
						) }
						help={ __(
							'The address each platform gives for account linking, such as agents.example.com. A platform you take off the list loses the links it had.',
							'orillacart'
						) }
						value={ platforms }
						disabled={ saving }
						onChange={ setPlatforms }
					/>
					<Button
						variant="secondary"
						disabled={
							saving ||
							platforms === state.link_platforms.join( '\n' )
						}
						onClick={ () =>
							save( {
								link_platforms: platforms
									.split( '\n' )
									.map( ( line ) => line.trim() )
									.filter( ( line ) => line !== '' ),
							} )
						}
					>
						{ __( 'Save the platforms', 'orillacart' ) }
					</Button>
				</>
			) }
		</>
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
							<th scope="col">
								{ __( 'Last came', 'orillacart' ) }
							</th>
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
								<td>{ row.last }</td>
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
