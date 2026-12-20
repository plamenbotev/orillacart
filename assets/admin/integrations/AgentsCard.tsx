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
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { money } from '../shared/money';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import {
	type AgentCommerce,
	fetchAgentCommerce,
	integrationKeys,
	saveAgentCommerce,
} from './api';

type Changes = Parameters< typeof saveAgentCommerce >[ 0 ];

/**
 * Saves a change of the agents' settings and puts the answer where the card reads it.
 *
 * @param changes The settings that change.
 */
async function send( changes: Changes ): Promise< AgentCommerce > {
	const saved = await saveAgentCommerce( changes );
	remember( integrationKeys.agentCommerce, saved );
	return saved;
}

/**
 * The platforms typed one a line, as the list saves them.
 *
 * @param text What was typed.
 */
const lines = ( text: string ): string[] =>
	text
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => line !== '' );

/**
 * Shoppers' AI agents (design 75): agents that shop for people find the shop's products and prepare a checkout
 * through the Universal Commerce Protocol; the buyer pays at the shop's own checkout, through the link the agent
 * hands them.
 */
export function AgentsCard() {
	const [ error, setError ] = useState< string | null >( null );
	const [ saving, setSaving ] = useState( false );
	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const state =
		useServer( integrationKeys.agentCommerce, fetchAgentCommerce, {
			onError: fail,
		} ).data ?? null;

	// A switch saves at once; the next waits, as each is off while one is saved.
	const save = async ( changes: Changes ) => {
		setSaving( true );
		setError( null );
		try {
			await send( changes );
		} catch ( failure ) {
			fail( failure );
		} finally {
			setSaving( false );
		}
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
							onChange={ ( on ) => void save( { on } ) }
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
									void save( {
										signatures_required: required,
									} )
								}
							/>
						) }
						{ state.on && (
							<WhichPlatforms
								state={ state }
								saving={ saving }
								save={ save }
								onError={ fail }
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
								onError={ fail }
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
 * @param props.onError
 */
function WhichPlatforms( {
	state,
	saving,
	save,
	onError,
}: {
	state: AgentCommerce;
	saving: boolean;
	save: ( changes: Changes ) => Promise< void >;
	onError: ( error: unknown ) => void;
} ) {
	const list = useForm( state.platform_names.join( '\n' ), { onError } );
	const names = list.draft;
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
				onChange={ ( platforms ) => void save( { platforms } ) }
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
						onChange={ ( text ) => list.set( text ) }
					/>
					<Button
						variant="secondary"
						disabled={ saving || list.busy || ! list.dirty }
						isBusy={ list.busy }
						onClick={ () =>
							void list.save(
								( text ) =>
									send( { platform_names: lines( text ) } ),
								{
									form: ( saved ) =>
										saved.platform_names.join( '\n' ),
								}
							)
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
 * @param props.onError
 */
function AccountLinking( {
	state,
	saving,
	save,
	onError,
}: {
	state: AgentCommerce;
	saving: boolean;
	save: ( changes: Changes ) => Promise< void >;
	onError: ( error: unknown ) => void;
} ) {
	const list = useForm( state.link_platforms.join( '\n' ), { onError } );
	const platforms = list.draft;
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
				onChange={ ( linking ) => void save( { linking } ) }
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
						onChange={ ( text ) => list.set( text ) }
					/>
					<Button
						variant="secondary"
						disabled={ saving || list.busy || ! list.dirty }
						isBusy={ list.busy }
						onClick={ () =>
							void list.save(
								( text ) =>
									send( { link_platforms: lines( text ) } ),
								{
									form: ( saved ) =>
										saved.link_platforms.join( '\n' ),
								}
							)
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
 * What agents did here lately, by platform, with the paid orders it became for staff who may see the reports, and the
 * last errors they were answered: shown once there is any.
 * @param props
 * @param props.activity
 */
function AgentsWork( { activity }: { activity: AgentCommerce[ 'activity' ] } ) {
	if ( activity.platforms.length === 0 && activity.errors.length === 0 ) {
		return null;
	}
	// Sales are the reports' to show: staff who may not see them get none.
	const sales = activity.sales;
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
							{ sales !== null && (
								<>
									<th scope="col">
										{ __( 'Paid orders', 'orillacart' ) }
									</th>
									<th scope="col">
										{ __( 'Sales', 'orillacart' ) }
									</th>
								</>
							) }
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
								{ sales !== null && (
									<>
										<td>
											{ sales.platforms[ row.platform ]
												?.orders ?? 0 }
										</td>
										<td>
											{ money(
												sales.platforms[ row.platform ]
													?.total ?? '0',
												sales.currency
											) }
										</td>
									</>
								) }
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
