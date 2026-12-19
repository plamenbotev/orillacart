import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	RadioControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { useConfirm } from '../shared/useConfirm';
import {
	type CustomerGroup,
	type CustomerSettings,
	customerKeys,
	deleteGroup,
	fetchCustomerSettings,
	fetchGroups,
	saveCustomerSettings,
	saveGroup,
} from './api';
import { NewsletterCard } from './NewsletterCard';
import { Page, notify } from '../shared/ui';
import { reload, remember, useServer } from '../shared/query';
import { useIntent } from '../shared/useIntent';

const MODES = [
	{
		value: 'optional',
		label: __(
			'Customers may make an account when they order',
			'orillacart'
		),
	},
	{
		value: 'required',
		label: __(
			'Customers must log in or make an account to order',
			'orillacart'
		),
	},
	{
		value: 'disabled',
		label: __( 'Everyone orders as a guest', 'orillacart' ),
	},
];

const NO_GROUPS: CustomerGroup[] = [];

/** The role the shop gives the accounts it makes: always a customers' role. */
const OWN_ROLE = 'orillacart_customer';

/**
 * The Shop → Customers → Accounts and groups screen: whether customers have accounts, the newsletter, and the
 * customer groups price rules can price for.
 */
export function CustomerSettingsScreen() {
	const [ error, setError ] = useState< string | null >( null );

	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const settings = useServer( customerKeys.settings, fetchCustomerSettings, {
		onError: fail,
	} ).data;
	const groups =
		useServer( customerKeys.groups, fetchGroups, { onError: fail } ).data ??
		NO_GROUPS;
	const reloadGroups = () => void reload( customerKeys.groups );

	return (
		<Page
			title={ __( 'Accounts and groups', 'orillacart' ) }
			error={ error }
			onDismissError={ () => setError( null ) }
		>
			{ settings !== undefined && (
				<AccountsCard saved={ settings } onError={ fail } />
			) }
			<NewsletterCard
				onSaved={ () => notify( __( 'Saved.', 'orillacart' ) ) }
				onError={ fail }
			/>
			<GroupsCard
				groups={ groups }
				onChanged={ reloadGroups }
				onError={ fail }
			/>
		</Page>
	);
}

/**
 * Whether customers have accounts, and who is one: each click saves the whole of what is ticked, one save after
 * another, so a quick second click is not undone by the first one's answer.
 *
 * @param props
 * @param props.saved   The settings as the server has them.
 * @param props.onError Receives a save that failed.
 */
function AccountsCard( {
	saved,
	onError,
}: {
	saved: CustomerSettings;
	onError: ( error: unknown ) => void;
} ) {
	const [ settings, change ] = useIntent( saved, saveCustomerSettings, {
		onSaved: ( answer ) => {
			remember( customerKeys.settings, answer );
			notify( __( 'Saved.', 'orillacart' ) );
		},
		onError,
	} );
	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ __( 'Accounts', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<RadioControl
					label={ __( 'Customer accounts', 'orillacart' ) }
					hideLabelFromVision
					selected={ settings.accounts }
					options={ MODES }
					onChange={ ( value ) =>
						change( ( meant ) => ( {
							...meant,
							accounts: value as CustomerSettings[ 'accounts' ],
						} ) )
					}
				/>
				{ settings.accounts !== 'disabled' && (
					<CheckboxControl
						label={ __(
							'A new account takes the orders placed with its email before',
							'orillacart'
						) }
						help={ __(
							'Its owner proved the address by following the link emailed to it. Off, an account takes only the order placed while asking for it.',
							'orillacart'
						) }
						checked={ settings.guest_orders }
						onChange={ ( guestOrders ) =>
							change( ( meant ) => ( {
								...meant,
								guest_orders: guestOrders,
							} ) )
						}
					/>
				) }
				<fieldset className="orillacart-customer-roles">
					<legend>{ __( 'Who is a customer', 'orillacart' ) }</legend>
					<p>
						{ __(
							'A user of the site is one of the shop’s customers when every role they have is ticked. Whoever has another role is not listed, read or changed as a customer, and takes no orders made in the admin. Roles that manage the site or the shop are never customers’.',
							'orillacart'
						) }
					</p>
					{ settings.available_roles.map( ( role ) => (
						<CheckboxControl
							key={ role.name }
							label={ role.label }
							checked={ settings.roles.includes( role.name ) }
							disabled={ role.name === OWN_ROLE }
							onChange={ ( on ) =>
								change( ( meant ) => ( {
									...meant,
									roles: on
										? [ ...meant.roles, role.name ]
										: meant.roles.filter(
												( name ) => name !== role.name
											),
								} ) )
							}
						/>
					) ) }
				</fieldset>
			</CardBody>
		</Card>
	);
}

function GroupsCard( {
	groups,
	onChanged,
	onError,
}: {
	groups: CustomerGroup[];
	onChanged: () => void;
	onError: ( error: unknown ) => void;
} ) {
	const [ name, setName ] = useState( '' );
	const [ renaming, setRenaming ] = useState< {
		id: number;
		name: string;
	} | null >( null );
	const [ confirmation, confirm ] = useConfirm();
	return (
		<Card className="orillacart-card">
			{ confirmation }
			<CardHeader>
				<h2>{ __( 'Customer groups', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'Groups such as Wholesale or VIP; price rules give them their own prices. Put customers in groups from their details below.',
						'orillacart'
					) }
				</p>
				{ groups.length > 0 && (
					<ul className="orillacart-groups">
						{ groups.map( ( group ) => (
							<li key={ group.id }>
								{ sprintf(
									/* translators: 1: group name, 2: number of customers */
									__( '%1$s (%2$d)', 'orillacart' ),
									group.name,
									group.members
								) }{ ' ' }
								{ renaming?.id === group.id ? (
									<form
										className="orillacart-groups__rename"
										onSubmit={ ( event ) => {
											event.preventDefault();
											if ( renaming.name.trim() === '' ) {
												return;
											}
											saveGroup( group.id, renaming.name )
												.then( () => {
													setRenaming( null );
													onChanged();
												} )
												.catch( onError );
										} }
									>
										<TextControl
											__next40pxDefaultSize
											label={ __(
												'New name',
												'orillacart'
											) }
											value={ renaming.name }
											onChange={ ( value ) =>
												setRenaming( {
													id: group.id,
													name: value,
												} )
											}
										/>
										<Button
											variant="secondary"
											type="submit"
										>
											{ __( 'Rename', 'orillacart' ) }
										</Button>{ ' ' }
										<Button
											variant="tertiary"
											onClick={ () =>
												setRenaming( null )
											}
										>
											{ __( 'Cancel', 'orillacart' ) }
										</Button>
									</form>
								) : (
									<Button
										variant="link"
										onClick={ () =>
											setRenaming( {
												id: group.id,
												name: group.name,
											} )
										}
									>
										{ __( 'Rename', 'orillacart' ) }
									</Button>
								) }{ ' ' }
								<Button
									variant="link"
									isDestructive
									onClick={ () =>
										confirm(
											sprintf(
												/* translators: %s: group name */
												__(
													'Delete the group %s? Its customers leave it, and its price rules apply to no one.',
													'orillacart'
												),
												group.name
											),
											() =>
												deleteGroup( group.id )
													.then( onChanged )
													.catch( onError )
										)
									}
								>
									{ __( 'Delete', 'orillacart' ) }
								</Button>
							</li>
						) ) }
					</ul>
				) }
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						saveGroup( null, name )
							.then( () => {
								setName( '' );
								onChanged();
							} )
							.catch( onError );
					} }
				>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'New group', 'orillacart' ) }
						value={ name }
						onChange={ setName }
					/>
					<Button variant="secondary" type="submit">
						{ __( 'Add the group', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
