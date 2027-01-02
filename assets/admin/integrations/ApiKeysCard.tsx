import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { shopDateTime } from '../shared/dates';
import { errorMessage } from '../shared/api';
import { reload, useAction, useServer } from '../shared/query';
import { useConfirm } from '../shared/useConfirm';
import { useForm } from '../shared/useForm';
import { AssistantModal } from './AssistantModal';
import { ConnectAssistant } from './ConnectAssistant';
import {
	type ApiKey,
	type AssistantCatalogue,
	createApiKey,
	fetchApiKeys,
	fetchKeyRoles,
	integrationKeys,
	revokeApiKey,
	type StaffRole,
} from './api';

const SCOPES = [
	{ value: 'read', label: __( 'Read only', 'orillacart' ) },
	{ value: 'read_write', label: __( 'Read and change', 'orillacart' ) },
];

const HOLDERS: { value: ApiKey[ 'holder' ]; label: string }[] = [
	{
		value: 'integration',
		label: __( 'An app or a script (the shop’s API)', 'orillacart' ),
	},
	{
		value: 'assistant',
		label: __( 'An AI assistant (MCP)', 'orillacart' ),
	},
];

const NO_ROLES: StaffRole[] = [];
const NEW_KEY: {
	name: string;
	scope: ApiKey[ 'scope' ];
	role: string;
	holder: ApiKey[ 'holder' ] | '';
} = {
	name: '',
	scope: 'read',
	role: '',
	holder: '',
};

interface Props {
	/** The assistant's endpoint and tools, to choose each key's from; null until read. */
	catalogue: AssistantCatalogue | null;
}

/**
 * Keys integrations and AI assistants call the shop's API with, as the shop manager who made them, held to the
 * staff role chosen for each. A new key shows once.
 *
 * @param props           The assistant's tools.
 * @param props.catalogue The endpoint and the tools by area.
 */
export function ApiKeysCard( { catalogue }: Props ) {
	const [ choosing, setChoosing ] = useState< ApiKey | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ confirmation, confirm ] = useConfirm();
	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const keys =
		useServer( integrationKeys.apiKeys, fetchApiKeys, { onError: fail } )
			.data ?? null;
	const roles =
		useServer( integrationKeys.keyRoles, fetchKeyRoles, { onError: fail } )
			.data ?? NO_ROLES;
	const load = () => reload( integrationKeys.apiKeys );
	// No role is chosen for the manager: what a key may touch is theirs to say.
	const form = useForm( NEW_KEY, { onError: fail } );
	const { name, scope, role, holder } = form.draft;
	// A new key shows once, from the answer that made it.
	const create = useAction(
		( key: typeof NEW_KEY ) =>
			createApiKey(
				key.name,
				key.scope,
				key.role,
				key.holder === '' ? 'integration' : key.holder
			),
		{ onError: fail }
	);
	const made = create.result?.key ?? null;
	const madeForAssistant = create.result?.api_key.holder === 'assistant';
	const busy = create.busy;

	return (
		<Card className="orillacart-card">
			{ confirmation }
			{ choosing !== null && catalogue !== null && (
				<AssistantModal
					apiKey={ choosing }
					catalogue={ catalogue }
					onClose={ () => setChoosing( null ) }
				/>
			) }
			<CardHeader>
				<h2>{ __( 'API keys', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'An accounting app, a warehouse or a script calls the shop’s API (/wp-json/orillacart/v1) with a key, sent as “Authorization: Bearer <key>”. A key acts as the shop manager who made it, within the role you choose for it: it can do what the role allows and you may do yourself, no more. A key is made for one of two: an app or a script, which calls the API, or an AI assistant, which works through the assistant’s endpoint only, where it has the tools you choose and asks you before what you choose.',
						'orillacart'
					) }
				</p>
				{ error !== null && (
					<Notice status="error" onRemove={ () => setError( null ) }>
						{ error }
					</Notice>
				) }
				{ made !== null && (
					<Notice status="success" onRemove={ create.clear }>
						<p>
							{ __(
								'Copy the key now: it is not shown again.',
								'orillacart'
							) }
						</p>
						<code className="orillacart-api-key">{ made }</code>
						{ catalogue !== null && madeForAssistant && (
							<>
								<p>
									{ __(
										'To connect an AI assistant with it:',
										'orillacart'
									) }
								</p>
								<ConnectAssistant
									endpoint={ catalogue.endpoint }
									apiKey={ made }
								/>
							</>
						) }
					</Notice>
				) }
				{ keys !== null && keys.length > 0 && (
					<table className="oc-table">
						<thead>
							<tr>
								<th>{ __( 'Name', 'orillacart' ) }</th>
								<th>{ __( 'Key', 'orillacart' ) }</th>
								<th>{ __( 'May', 'orillacart' ) }</th>
								<th>{ __( 'Role', 'orillacart' ) }</th>
								<th>{ __( 'As', 'orillacart' ) }</th>
								<th>{ __( 'Last used', 'orillacart' ) }</th>
								<th>{ __( 'AI assistant', 'orillacart' ) }</th>
								<th>
									<span className="screen-reader-text">
										{ __( 'Actions', 'orillacart' ) }
									</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ keys.map( ( key ) => (
								<tr key={ key.id }>
									<td>
										{ key.name }
										{ key.client !== null && (
											<>
												<br />
												<small>
													{ __(
														'An app you connected (OAuth)',
														'orillacart'
													) }
												</small>
											</>
										) }
									</td>
									<td>
										<code>{ key.prefix }…</code>
									</td>
									<td>
										{ SCOPES.find(
											( option ) =>
												option.value === key.scope
										)?.label ?? key.scope }
									</td>
									<td>
										{ roles.find(
											( found ) => found.slug === key.role
										)?.name ??
											__(
												'None: it can do nothing',
												'orillacart'
											) }
									</td>
									<td>{ key.user || `#${ key.user_id }` }</td>
									<td>
										{ key.last_used_at
											? shopDateTime( key.last_used_at )
											: __( 'Never', 'orillacart' ) }
									</td>
									<td>
										{ key.holder === 'assistant' ? (
											<Button
												variant="link"
												disabled={ catalogue === null }
												onClick={ () =>
													setChoosing( key )
												}
											>
												{ __(
													'Choose…',
													'orillacart'
												) }
											</Button>
										) : (
											__(
												'No: an app’s or a script’s',
												'orillacart'
											)
										) }
									</td>
									<td>
										<Button
											variant="link"
											isDestructive
											onClick={ () =>
												confirm(
													__(
														'Revoke this key? What uses it stops working at once.',
														'orillacart'
													),
													() =>
														void revokeApiKey(
															key.id
														)
															.then( load )
															.catch( fail ),
													__( 'Revoke', 'orillacart' )
												)
											}
										>
											{ __( 'Revoke', 'orillacart' ) }
										</Button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
				<form
					className="orillacart-api-keys__new"
					onSubmit={ ( event ) => {
						event.preventDefault();
						setError( null );
						void create.run( form.draft ).then( ( created ) => {
							if ( created !== undefined ) {
								form.reset( NEW_KEY );
								void load();
							}
						} );
					} }
				>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'New key for', 'orillacart' ) }
						help={ __(
							'What uses it, such as “Accounting”.',
							'orillacart'
						) }
						value={ name }
						onChange={ ( value ) => form.edit( 'name', value ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'It is for', 'orillacart' ) }
						help={ __(
							'An assistant’s key opens the assistant’s endpoint only; an app’s or a script’s opens the API and not that endpoint.',
							'orillacart'
						) }
						value={ holder }
						options={ [
							{
								label: __( '— Choose —', 'orillacart' ),
								value: '',
							},
							...HOLDERS,
						] }
						onChange={ ( value ) => form.edit( 'holder', value ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'It may', 'orillacart' ) }
						value={ scope }
						options={ SCOPES }
						onChange={ ( value ) =>
							form.edit( 'scope', value as ApiKey[ 'scope' ] )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Within the role', 'orillacart' ) }
						help={ __(
							'Give it the narrowest role its work needs.',
							'orillacart'
						) }
						value={ role }
						options={ [
							{
								label: __( '— Choose —', 'orillacart' ),
								value: '',
							},
							...roles.map( ( found ) => ( {
								label: found.name,
								value: found.slug,
							} ) ),
						] }
						onChange={ ( value ) => form.edit( 'role', value ) }
					/>
					<Button
						variant="secondary"
						type="submit"
						disabled={
							name.trim() === '' ||
							role === '' ||
							holder === '' ||
							busy
						}
						isBusy={ busy }
					>
						{ __( 'Make the key', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
