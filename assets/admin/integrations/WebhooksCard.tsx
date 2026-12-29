import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Notice,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { shopDateTime } from '../shared/dates';
import { errorMessage } from '../shared/api';
import { useConfirm } from '../shared/useConfirm';
import {
	deleteWebhook,
	fetchDeliveries,
	fetchWebhooks,
	integrationKeys,
	newWebhookSecret,
	pingWebhook,
	saveWebhook,
	type Webhook,
	type WebhookDelivery,
	type WebhookInput,
} from './api';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { useForm } from '../shared/useForm';
import { reload, useServer } from '../shared/query';

const EMPTY: WebhookInput = {
	name: '',
	url: '',
	topics: [],
	active: true,
	failure_limit: 10,
};

/**
 * Why the shop switched the webhook off, for the shop manager to act on; null when it did not.
 *
 * @param webhook The webhook as listed.
 */
export function offReason( webhook: Webhook ): string | null {
	switch ( webhook.off_reason ) {
		case 'owner_left':
			return __(
				'Switched off by the shop: the manager it was saved by no longer manages the shop. Switching it on again makes you the one who answers for it.',
				'orillacart'
			);
		case 'failing':
			return sprintf(
				/* translators: %d: how many events in a row */
				__(
					'Switched off by the shop: its address took none of the last %d events. Switch it on again once it takes them.',
					'orillacart'
				),
				webhook.failed_in_a_row
			);
		default:
			return null;
	}
}

function outcome( delivery: WebhookDelivery | null ): string {
	if ( delivery === null ) {
		return __( 'Nothing sent yet', 'orillacart' );
	}
	return delivery.succeeded
		? sprintf(
				/* translators: %d: HTTP status */
				__( 'Delivered (%d)', 'orillacart' ),
				delivery.status ?? 0
			)
		: sprintf(
				/* translators: %s: what went wrong */
				__( 'Failed: %s', 'orillacart' ),
				delivery.status !== null
					? String( delivery.status )
					: delivery.error
			);
}

const NO_TOPICS: Record< string, string > = {};

/**
 * Addresses the shop tells of its events, each POSTed as signed JSON by the background jobs and tried again when
 * it fails.
 */
export function WebhooksCard() {
	// The webhook being edited: its id, or null for a new one.
	const [ editing, setEditing ] = useState< { id: number | null } | null >(
		null
	);
	// The webhook whose deliveries are shown.
	const [ opened, setOpened ] = useState< number | null >( null );
	const [ message, setMessage ] = useState< {
		status: 'success' | 'error';
		text: string;
	} | null >( null );
	// A secret is shown once, when it is made: the shop keeps it sealed and never sends it again.
	const [ secret, setSecret ] = useState< {
		name: string;
		secret: string;
	} | null >( null );
	const [ confirmation, confirm ] = useConfirm();
	const show = ( made: Webhook ) => {
		if ( made.secret !== null ) {
			setSecret( { name: made.name, secret: made.secret } );
		}
	};
	const fail = ( failure: unknown ) =>
		setMessage( { status: 'error', text: errorMessage( failure ) } );
	const loaded = useServer( integrationKeys.webhooks, fetchWebhooks, {
		onError: fail,
	} ).data;
	const webhooks = loaded?.webhooks ?? null;
	const topics = loaded?.topics ?? NO_TOPICS;
	const load = () => reload( integrationKeys.webhooks );
	const deliveries: WebhookDelivery[] | undefined = useServer(
		integrationKeys.deliveries( opened ?? 0 ),
		() => fetchDeliveries( opened ?? 0 ),
		{ enabled: opened !== null, onError: fail }
	).data;

	// What the form opened with: the webhook as saved, or an empty one.
	const savedInput = ( id: number | null ): WebhookInput => {
		const webhook = webhooks?.find( ( candidate ) => candidate.id === id );
		return webhook === undefined
			? EMPTY
			: {
					name: webhook.name,
					url: webhook.url,
					topics: webhook.topics,
					active: webhook.active,
					failure_limit: webhook.failure_limit,
				};
	};
	const [ leaving, guard, , scope ] = useLeaveGuard();

	return (
		<Card className="orillacart-card">
			{ confirmation }
			{ leaving }
			<CardHeader>
				<h2>{ __( 'Webhooks', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'The shop POSTs each event a webhook listens to as JSON, signed with its secret in X-OrillaCart-Signature ("t=<time>,v1=<HMAC-SHA256 of time.body>"). An answer other than 2xx is tried again, up to six times over a day. A webhook goes on in the name of the shop manager who saved it last, while they manage the shop.',
						'orillacart'
					) }
				</p>
				{ message !== null && (
					<Notice
						status={ message.status }
						onRemove={ () => setMessage( null ) }
					>
						{ message.text }
					</Notice>
				) }
				{ secret !== null && (
					<Notice
						status="warning"
						onRemove={ () => setSecret( null ) }
					>
						{ sprintf(
							/* translators: %s: the webhook's name */
							__(
								'The secret of "%s": copy it to the receiver now, as the shop shows it only this once.',
								'orillacart'
							),
							secret.name
						) }{ ' ' }
						<code className="orillacart-webhook__secret">
							{ secret.secret }
						</code>
					</Notice>
				) }
				{ webhooks !== null && webhooks.length > 0 && (
					<table className="oc-table">
						<thead>
							<tr>
								<th>{ __( 'Name', 'orillacart' ) }</th>
								<th>{ __( 'Address', 'orillacart' ) }</th>
								<th>{ __( 'Tells of', 'orillacart' ) }</th>
								<th>{ __( 'Saved by', 'orillacart' ) }</th>
								<th>{ __( 'Last delivery', 'orillacart' ) }</th>
								<th>
									<span className="screen-reader-text">
										{ __( 'Actions', 'orillacart' ) }
									</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ webhooks.map( ( webhook ) => (
								<tr key={ webhook.id }>
									<td>
										{ webhook.active
											? webhook.name
											: sprintf(
													/* translators: %s: the name of a webhook that is switched off */
													__(
														'%s (off)',
														'orillacart'
													),
													webhook.name
												) }
										{ offReason( webhook ) !== null && (
											<Notice
												status="warning"
												isDismissible={ false }
											>
												{ offReason( webhook ) }
											</Notice>
										) }
									</td>
									<td>
										<code>{ webhook.url }</code>
									</td>
									<td>
										{ webhook.topics
											.map(
												( topic ) =>
													topics[ topic ] ?? topic
											)
											.join( ', ' ) }
									</td>
									<td>
										{ webhook.owner_id === null
											? __( 'Nobody', 'orillacart' )
											: webhook.owner ||
												sprintf(
													/* translators: %d: user id */
													__(
														'User #%d (deleted)',
														'orillacart'
													),
													webhook.owner_id
												) }
									</td>
									<td>
										{ outcome( webhook.last_delivery ) }
									</td>
									<td>
										<Button
											variant="link"
											onClick={ () =>
												guard( () =>
													setEditing( {
														id: webhook.id,
													} )
												)
											}
										>
											{ __( 'Edit', 'orillacart' ) }
										</Button>{ ' ' }
										<Button
											variant="link"
											onClick={ async () => {
												try {
													await pingWebhook(
														webhook.id
													);
													setMessage( {
														status: 'success',
														text: __(
															'A test is on its way: see the deliveries in a moment.',
															'orillacart'
														),
													} );
												} catch ( failure ) {
													fail( failure );
												}
											} }
										>
											{ __(
												'Send a test',
												'orillacart'
											) }
										</Button>{ ' ' }
										<Button
											variant="link"
											onClick={ () => {
												setOpened( webhook.id );
												void reload(
													integrationKeys.deliveries(
														webhook.id
													)
												);
											} }
										>
											{ __( 'Deliveries', 'orillacart' ) }
										</Button>{ ' ' }
										<Button
											variant="link"
											isDestructive
											onClick={ () =>
												confirm(
													__(
														'Delete this webhook? The shop stops telling it of anything.',
														'orillacart'
													),
													() =>
														void deleteWebhook(
															webhook.id
														)
															.then( load )
															.catch( fail ),
													__( 'Delete', 'orillacart' )
												)
											}
										>
											{ __( 'Delete', 'orillacart' ) }
										</Button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				) }
				{ opened !== null && deliveries !== undefined && (
					<div className="orillacart-webhook__deliveries">
						<h3>{ __( 'Latest deliveries', 'orillacart' ) }</h3>
						{ deliveries.length === 0 ? (
							<p>{ __( 'Nothing sent yet.', 'orillacart' ) }</p>
						) : (
							<ul>
								{ deliveries.map( ( delivery ) => (
									<li
										key={ `${ delivery.event }-${ delivery.attempt }` }
									>
										{ shopDateTime(
											delivery.attempted_at
										) }{ ' ' }
										<code>{ delivery.topic }</code>{ ' ' }
										{ outcome( delivery ) }{ ' ' }
										<small>
											{ sprintf(
												/* translators: 1: try number, 2: milliseconds */
												__(
													'try %1$d, %2$d ms',
													'orillacart'
												),
												delivery.attempt,
												delivery.milliseconds
											) }
										</small>
									</li>
								) ) }
							</ul>
						) }
					</div>
				) }
				{ editing === null ? (
					<Button
						variant="secondary"
						onClick={ () => setEditing( { id: null } ) }
					>
						{ __( 'Add a webhook', 'orillacart' ) }
					</Button>
				) : (
					<WebhookForm
						key={ editing.id ?? 'new' }
						id={ editing.id }
						saved={ savedInput( editing.id ) }
						topics={ topics }
						scope={ scope }
						onSaved={ ( made ) => {
							show( made );
							setEditing( null );
							void load();
						} }
						onSecret={ ( made ) => {
							show( made );
							void load();
						} }
						onCancel={ () => guard( () => setEditing( null ) ) }
						onError={ fail }
					/>
				) }
			</CardBody>
		</Card>
	);
}

interface WebhookFormProps {
	id: number | null;
	saved: WebhookInput;
	topics: Record< string, string >;
	scope: symbol;
	onSaved: ( made: Webhook ) => void;
	onSecret: ( made: Webhook ) => void;
	onCancel: () => void;
	onError: ( error: unknown ) => void;
}

/**
 * A webhook's form: unsaved changes ask before the form closes or the page is left, and it is saved once however
 * often Save is pressed.
 *
 * @param props
 * @param props.id       The webhook's id; null for a new one.
 * @param props.saved    The webhook as saved, or an empty one.
 * @param props.topics   The events it may tell of, with their words.
 * @param props.scope    The leave guard's part.
 * @param props.onSaved  Receives the webhook saved.
 * @param props.onSecret Receives the webhook with its new secret.
 * @param props.onCancel Closes the form, through the guard.
 * @param props.onError  Receives a failure.
 */
function WebhookForm( {
	id,
	saved,
	topics,
	scope,
	onSaved,
	onSecret,
	onCancel,
	onError,
}: WebhookFormProps ) {
	const form = useForm( saved, { onError, scope } );
	const { draft: webhook, busy } = form;
	// What it was saved with and no active plugin has: still listed, so it can be taken off.
	const gone = saved.topics.filter( ( topic ) => ! ( topic in topics ) );
	return (
		<form
			className="orillacart-webhook__form"
			onSubmit={ ( event ) => {
				event.preventDefault();
				void form
					.save( ( sent ) => saveWebhook( id, sent ), {
						form: ( _made, sent ) => sent,
					} )
					.then( ( made ) => {
						if ( made !== undefined ) {
							onSaved( made );
						}
					} );
			} }
		>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Name', 'orillacart' ) }
				value={ webhook.name }
				onChange={ ( value ) => form.edit( 'name', value ) }
			/>
			<TextControl
				__next40pxDefaultSize
				type="url"
				label={ __( 'Address', 'orillacart' ) }
				help={ __(
					'https://…; http:// only for an address on this computer.',
					'orillacart'
				) }
				value={ webhook.url }
				onChange={ ( value ) => form.edit( 'url', value ) }
			/>
			<fieldset>
				<legend>{ __( 'Tells of', 'orillacart' ) }</legend>
				{ [
					...Object.entries( topics ),
					...gone.map( ( topic ): [ string, string ] => [
						topic,
						__( 'Of a plugin that is off', 'orillacart' ),
					] ),
				].map( ( [ topic, label ] ) => (
					<CheckboxControl
						key={ topic }
						label={ `${ label } (${ topic })` }
						checked={ webhook.topics.includes( topic ) }
						onChange={ ( on ) =>
							form.set( ( current ) => ( {
								...current,
								topics: on
									? [ ...current.topics, topic ]
									: current.topics.filter(
											( other ) => other !== topic
										),
							} ) )
						}
					/>
				) ) }
			</fieldset>
			<CheckboxControl
				label={ __( 'On', 'orillacart' ) }
				checked={ webhook.active }
				onChange={ ( on ) => form.edit( 'active', on ) }
			/>
			<TextControl
				__next40pxDefaultSize
				type="number"
				min={ 0 }
				max={ 1000 }
				label={ __(
					'Switch off after this many failed events in a row',
					'orillacart'
				) }
				help={ __(
					'An event fails once every try of it did. 0: never switch it off.',
					'orillacart'
				) }
				value={ String( webhook.failure_limit ) }
				onChange={ ( value ) =>
					form.edit(
						'failure_limit',
						Math.max( 0, Math.floor( Number( value ) ) || 0 )
					)
				}
			/>
			{ id !== null && (
				<p>
					{ __(
						'The secret was shown when it was made. A new one replaces it at once: the receiver needs it to check what the shop sends.',
						'orillacart'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () =>
							newWebhookSecret( id )
								.then( onSecret )
								.catch( onError )
						}
					>
						{ __( 'New secret', 'orillacart' ) }
					</Button>
				</p>
			) }
			<Button
				variant="primary"
				type="submit"
				isBusy={ busy }
				disabled={ busy }
			>
				{ __( 'Save the webhook', 'orillacart' ) }
			</Button>{ ' ' }
			<Button variant="tertiary" onClick={ onCancel }>
				{ __( 'Cancel', 'orillacart' ) }
			</Button>
		</form>
	);
}
