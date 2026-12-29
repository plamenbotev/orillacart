import {
	Button,
	CheckboxControl,
	Flex,
	Modal,
	Notice,
	RadioControl,
	SelectControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import {
	type ApiKey,
	type AssistantAllowance,
	type AssistantChoices,
	type AssistantCatalogue,
	endAssistantAllowance,
	fetchAssistantAllowances,
	fetchAssistantChoices,
	integrationKeys,
	saveAssistantChoices,
} from './api';

const ALLOW_MINUTES = [
	{ value: '0', label: __( 'Never: each call is asked', 'orillacart' ) },
	{ value: '15', label: __( '15 minutes', 'orillacart' ) },
	{ value: '60', label: __( 'An hour', 'orillacart' ) },
	{ value: '240', label: __( '4 hours', 'orillacart' ) },
];

/** The shop's areas as the owner knows them; an add-on's tools come under the add-on's own name. */
export const AREAS: Record< string, string > = {
	Agents: __( 'Shoppers’ assistants', 'orillacart' ),
	Audit: __( 'Change log and problems', 'orillacart' ),
	Catalog: __( 'Products', 'orillacart' ),
	Checkout: __( 'Orders the shop takes', 'orillacart' ),
	Coupons: __( 'Coupons and discounts', 'orillacart' ),
	Customers: __( 'Customers', 'orillacart' ),
	Exchange: __( 'Import and export', 'orillacart' ),
	Forms: __( 'Forms', 'orillacart' ),
	GiftCards: __( 'Gift cards and store credit', 'orillacart' ),
	Inventory: __( 'Stock and stockrooms', 'orillacart' ),
	Invoicing: __( 'Invoices', 'orillacart' ),
	Jobs: __( 'Background jobs', 'orillacart' ),
	Newsletter: __( 'Newsletter', 'orillacart' ),
	Notifications: __( 'Emails', 'orillacart' ),
	Ordering: __( 'Orders', 'orillacart' ),
	Payment: __( 'Payments and refunds', 'orillacart' ),
	Records: __( 'Fields extensions add', 'orillacart' ),
	Reports: __( 'Reports', 'orillacart' ),
	Returns: __( 'Returns', 'orillacart' ),
	Reviews: __( 'Reviews', 'orillacart' ),
	Search: __( 'Search', 'orillacart' ),
	Settings: __( 'Settings', 'orillacart' ),
	Setup: __( 'Setup', 'orillacart' ),
	Shipping: __( 'Shipping', 'orillacart' ),
	Storefront: __( 'Storefront', 'orillacart' ),
	Tax: __( 'Tax', 'orillacart' ),
	Translations: __( 'Translations', 'orillacart' ),
	WordPress: __( 'Product pages, categories and images', 'orillacart' ),
};

const RISKS = [
	{
		value: 'money',
		label: __(
			'Money moves: refunds, orders marked paid, gift card balances',
			'orillacart'
		),
	},
	{ value: 'deleting', label: __( 'Something is deleted', 'orillacart' ) },
	{
		value: 'customers',
		label: __(
			'Customers hear of it: emails, returns decided',
			'orillacart'
		),
	},
	{
		value: 'opening',
		label: __(
			'The shop opens or closes, or many settings change at once',
			'orillacart'
		),
	},
	{
		value: 'publishing',
		label: __(
			'A page customers read goes live, changes or comes down: terms, shipping and payment',
			'orillacart'
		),
	},
	{
		value: 'changes',
		label: __(
			"Something else in the shop changes: currency rates, gift card dates, add-ons' tools",
			'orillacart'
		),
	},
];

const NONE: AssistantAllowance[] = [];

interface Props {
	apiKey: ApiKey;
	catalogue: AssistantCatalogue;
	onClose: () => void;
}

/**
 * What one key's AI assistant is offered: the shop's areas and add-ons' tools, how they are listed, and what
 * waits for the owner's yes.
 *
 * @param props           The key, the tools there are, and closing.
 * @param props.apiKey    The key.
 * @param props.catalogue The tools there are, by area.
 * @param props.onClose   Closes the dialog.
 */
export function AssistantModal( { apiKey, catalogue, onClose }: Props ) {
	const [ error, setError ] = useState< string | null >( null );
	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const loaded =
		useServer(
			integrationKeys.assistant( apiKey.id ),
			() => fetchAssistantChoices( apiKey.id ),
			{ onError: fail }
		).data ?? null;
	const form = useForm< AssistantChoices | null >( loaded, {
		onError: fail,
	} );
	const choices = form.draft;
	const setChoices = form.set;
	const saving = form.busy;
	const allowancesKey = integrationKeys.allowances( apiKey.id );
	const allowances: AssistantAllowance[] =
		useServer( allowancesKey, () => fetchAssistantAllowances( apiKey.id ), {
			onError: fail,
		} ).data?.allowances ?? NONE;

	const titleOf = ( name: string ): string =>
		catalogue.areas
			.flatMap( ( area ) => area.tools )
			.find( ( tool ) => tool.name === name )?.title ?? name;
	const askAgain = async ( tool?: string ) => {
		try {
			remember(
				allowancesKey,
				await endAssistantAllowance( apiKey.id, tool )
			);
		} catch ( failure ) {
			fail( failure );
		}
	};

	const toggle = < T, >( list: T[], value: T, on: boolean ): T[] =>
		on
			? [ ...list.filter( ( item ) => item !== value ), value ]
			: list.filter( ( item ) => item !== value );

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: the name of an API key */
				__( 'AI assistant with the key "%s"', 'orillacart' ),
				apiKey.name
			) }
			onRequestClose={ onClose }
			size="medium"
		>
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			{ choices !== null && (
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						void form
							.save(
								( sent ) =>
									saveAssistantChoices(
										apiKey.id,
										sent ?? choices
									),
								{ form: ( saved ) => saved }
							)
							.then( ( saved ) => {
								if ( saved !== undefined ) {
									remember(
										integrationKeys.assistant( apiKey.id ),
										saved
									);
									onClose();
								}
							} );
					} }
				>
					<h3>{ __( 'Ask me first when', 'orillacart' ) }</h3>
					<RadioControl
						label={ __( 'Where you say yes', 'orillacart' ) }
						selected={ choices.answer ?? 'page' }
						options={ [
							{
								label: __(
									'On the shop’s page, logged in (safest: the app cannot answer for you)',
									'orillacart'
								),
								value: 'page',
							},
							{
								label: __(
									'In the app’s own window (the app reports your answer)',
									'orillacart'
								),
								value: 'app',
							},
						] }
						onChange={ ( answer ) =>
							setChoices( {
								...choices,
								answer: answer === 'app' ? 'app' : 'page',
							} )
						}
					/>
					<p>
						{ __(
							'The assistant asks you before it does these. On the shop’s page, it gives you a link to answer; in its own window, it asks there when it can.',
							'orillacart'
						) }
					</p>
					{ RISKS.map( ( risk ) => (
						<CheckboxControl
							key={ risk.value }
							__nextHasNoMarginBottom
							label={ risk.label }
							checked={ choices.ask.includes( risk.value ) }
							onChange={ ( on ) =>
								setChoices( {
									...choices,
									ask: toggle( choices.ask, risk.value, on ),
								} )
							}
						/>
					) ) }
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'A yes on the shop’s page may stop the asking for that tool for',
							'orillacart'
						) }
						help={ __(
							'Only for pages customers read and other changes, never for money, deleting, customers or the shop opening. The page then offers “Yes, and don’t ask again for this tool”: until the time runs out, the tool runs with any arguments for whoever holds this key.',
							'orillacart'
						) }
						value={ String( choices.allow_minutes ?? 60 ) }
						options={ ALLOW_MINUTES }
						onChange={ ( value ) =>
							setChoices( {
								...choices,
								allow_minutes: Number( value ) as
									0 | 15 | 60 | 240,
							} )
						}
					/>
					{ allowances.length > 0 && (
						<div className="orillacart-assistant-allowances">
							<p>
								<strong>
									{ __(
										'Not asked again for now',
										'orillacart'
									) }
								</strong>
							</p>
							<ul>
								{ allowances.map( ( allowance ) => (
									<li key={ allowance.tool }>
										{ sprintf(
											/* translators: 1: what a tool does, such as "Save settings", 2: a time */
											__(
												'%1$s, until %2$s',
												'orillacart'
											),
											titleOf( allowance.tool ),
											new Date(
												allowance.until
											).toLocaleTimeString( [], {
												hour: '2-digit',
												minute: '2-digit',
											} )
										) }{ ' ' }
										<Button
											variant="link"
											onClick={ () =>
												askAgain( allowance.tool )
											}
										>
											{ __( 'Ask again', 'orillacart' ) }
										</Button>
									</li>
								) ) }
							</ul>
							{ allowances.length > 1 && (
								<Button
									variant="secondary"
									onClick={ () => askAgain() }
								>
									{ __(
										'Ask again for all of them',
										'orillacart'
									) }
								</Button>
							) }
						</div>
					) }

					<h3>{ __( 'What it may use', 'orillacart' ) }</h3>
					{ apiKey.scope === 'read' && (
						<p>
							{ __(
								'This key only reads, so the assistant is offered only what reads.',
								'orillacart'
							) }
						</p>
					) }
					{ catalogue.areas.map( ( area ) => (
						<div
							key={ area.area }
							className="orillacart-assistant-area"
						>
							<CheckboxControl
								__nextHasNoMarginBottom
								label={ sprintf(
									/* translators: 1: an area of the shop or an add-on's name, 2: how many tools it has */
									__( '%1$s (%2$d tools)', 'orillacart' ),
									AREAS[ area.area ] ?? area.area,
									area.tools.length
								) }
								checked={
									! choices.off_areas.includes( area.area )
								}
								onChange={ ( on ) =>
									setChoices( {
										...choices,
										off_areas: toggle(
											choices.off_areas,
											area.area,
											! on
										),
									} )
								}
							/>
							{ area.add_on &&
								! choices.off_areas.includes( area.area ) &&
								area.tools.map( ( tool ) => (
									<CheckboxControl
										key={ tool.name }
										className="orillacart-assistant-area__tool"
										__nextHasNoMarginBottom
										label={ tool.title }
										help={ tool.description }
										checked={
											! choices.off.includes( tool.name )
										}
										onChange={ ( on ) =>
											setChoices( {
												...choices,
												off: toggle(
													choices.off,
													tool.name,
													! on
												),
											} )
										}
									/>
								) ) }
						</div>
					) ) }

					<RadioControl
						label={ __( 'How the tools are listed', 'orillacart' ) }
						selected={ choices.list }
						options={ [
							{
								value: 'everyday',
								label: __(
									'The everyday ones, and tools that find the others (best for most apps)',
									'orillacart'
								),
							},
							{
								value: 'all',
								label: __(
									'All of them (for an app that sorts through many tools itself)',
									'orillacart'
								),
							},
							{
								value: 'find',
								label: __(
									'Only the tools that find the others (for an app that takes few tools)',
									'orillacart'
								),
							},
						] }
						onChange={ ( value ) =>
							setChoices( {
								...choices,
								list:
									value === 'find' || value === 'all'
										? value
										: 'everyday',
							} )
						}
					/>
					<Flex justify="flex-end">
						<Button variant="tertiary" onClick={ onClose }>
							{ __( 'Cancel', 'orillacart' ) }
						</Button>
						<Button
							variant="primary"
							type="submit"
							isBusy={ saving }
							disabled={ saving }
						>
							{ __( 'Save', 'orillacart' ) }
						</Button>
					</Flex>
				</form>
			) }
		</Modal>
	);
}
