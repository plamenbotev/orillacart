import {
	Button,
	Modal,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { errorMessage } from '../shared/api';
import { notify, Section } from '../shared/ui';
import { useConfirm } from '../shared/useConfirm';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import {
	addStaffRole,
	AREAS,
	type Area,
	changeStaffRole,
	fetchStaffRoles,
	type Level,
	levelsOf,
	removeStaffRole,
	restoreStaffRole,
	rightsOf,
	staffRolesKey,
	type StaffRole,
} from './roles';

/** What each area of the shop's work is called, and what its right covers. */
const areaLabels = (): Record< string, { name: string; covers: string } > => ( {
	orders: {
		name: __( 'Orders', 'orillacart' ),
		covers: __( 'Orders, shipments, returns and invoices.', 'orillacart' ),
	},
	refunds: {
		name: __( 'Refunds', 'orillacart' ),
		covers: __(
			'Giving money back, marking an order paid by hand, and store credit.',
			'orillacart'
		),
	},
	customers: {
		name: __( 'Customers', 'orillacart' ),
		covers: __(
			'Customers, their groups, tax exemptions and erasing a person’s data.',
			'orillacart'
		),
	},
	catalog: {
		name: __( 'Catalog', 'orillacart' ),
		covers: __( 'Products, prices, stock and imports.', 'orillacart' ),
	},
	marketing: {
		name: __( 'Marketing', 'orillacart' ),
		covers: __( 'Coupons, discounts and gift cards.', 'orillacart' ),
	},
	reports: {
		name: __( 'Reports', 'orillacart' ),
		covers: __( 'Home and the sales figures.', 'orillacart' ),
	},
	settings: {
		name: __( 'Settings', 'orillacart' ),
		covers: __(
			'Tax, shipping, payment methods, emails and the shop’s pages.',
			'orillacart'
		),
	},
	extensions: {
		name: __( 'Extensions and keys', 'orillacart' ),
		covers: __(
			'Installing code in the shop, API keys, AI assistants and webhooks. Whoever may change these can make the shop do anything.',
			'orillacart'
		),
	},
} );

function levelOptions( area: Area ) {
	const options: { label: string; value: Level }[] = [
		{ label: __( 'No', 'orillacart' ), value: 'none' },
	];
	if ( area.look !== null ) {
		options.push( {
			label: __( 'Look', 'orillacart' ),
			value: 'look',
		} );
	}
	if ( area.change !== null ) {
		options.push( {
			label:
				area.look !== null
					? __( 'Look and change', 'orillacart' )
					: __( 'Yes', 'orillacart' ),
			value: 'change',
		} );
	}
	return options;
}

/**
 * What a role may do, in words: "Orders: look and change · Catalog: look".
 *
 * @param role The role.
 */
function summary( role: StaffRole ): string {
	const labels = areaLabels();
	const levels = levelsOf( role.rights );
	return AREAS.filter( ( area ) => levels[ area.id ] !== 'none' )
		.map( ( area ) => {
			const name = labels[ area.id ]?.name ?? area.id;
			if ( area.look === null || area.change === null ) {
				return name;
			}
			return levels[ area.id ] === 'change'
				? sprintf(
						/* translators: %s: an area of the shop's work, such as Orders */
						__( '%s: look and change', 'orillacart' ),
						name
					)
				: sprintf(
						/* translators: %s: an area of the shop's work, such as Orders */
						__( '%s: look', 'orillacart' ),
						name
					);
		} )
		.join( ' · ' );
}

/**
 * A role's name and how far it goes in each area.
 *
 * @param props
 * @param props.role    The role to change, or null for a new one.
 * @param props.onClose Closes the dialog.
 * @param props.onSaved Called with the roles as they are now.
 */
function RoleModal( {
	role,
	onClose,
	onSaved,
}: {
	role: StaffRole | null;
	onClose: () => void;
	onSaved: ( roles: StaffRole[] ) => void;
} ) {
	const [ error, setError ] = useState< string | null >( null );
	// Closing with changes not saved asks first.
	const [ leaving, guard, , scope ] = useLeaveGuard();
	const form = useForm(
		{ name: role?.name ?? '', levels: levelsOf( role?.rights ?? [] ) },
		{ onError: ( failure ) => setError( errorMessage( failure ) ), scope }
	);
	const { name, levels } = form.draft;
	const saving = form.busy;
	const labels = areaLabels();
	const rights = rightsOf( levels );
	const close = () => guard( onClose );

	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		void form
			.save(
				( sent ) =>
					role === null
						? addStaffRole( sent.name, rightsOf( sent.levels ) )
						: changeStaffRole(
								role.slug,
								sent.name,
								rightsOf( sent.levels )
							),
				{ form: ( _roles, sent ) => sent }
			)
			.then( ( now ) => {
				if ( now !== undefined ) {
					onSaved( now );
				}
			} );
	};

	return (
		<Modal
			title={
				role === null
					? __( 'Add a role', 'orillacart' )
					: __( 'Change the role', 'orillacart' )
			}
			onRequestClose={ close }
		>
			{ leaving }
			<form onSubmit={ submit } className="oc-form">
				{ error !== null && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ role !== null && role.holders > 0 && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %d: how many people */
							_n(
								'%d person has this role. What you change here changes for them at once, and for every API key and assistant held to the role.',
								'%d people have this role. What you change here changes for them at once, and for every API key and assistant held to the role.',
								role.holders,
								'orillacart'
							),
							role.holders
						) }
					</Notice>
				) }
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Name', 'orillacart' ) }
					value={ name }
					maxLength={ 60 }
					onChange={ ( value ) => form.edit( 'name', value ) }
				/>
				{ AREAS.map( ( area ) => (
					<SelectControl
						key={ area.id }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ labels[ area.id ]?.name ?? area.id }
						help={ labels[ area.id ]?.covers }
						value={ levels[ area.id ] ?? 'none' }
						options={ levelOptions( area ) }
						onChange={ ( value ) =>
							form.edit( 'levels', {
								...levels,
								[ area.id ]: value,
							} )
						}
					/>
				) ) }
				<div className="oc-actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ saving }
						disabled={
							saving || name.trim() === '' || rights.length === 0
						}
					>
						{ role === null
							? __( 'Add the role', 'orillacart' )
							: __( 'Save', 'orillacart' ) }
					</Button>
					<Button variant="tertiary" onClick={ close }>
						{ __( 'Cancel', 'orillacart' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

/**
 * The shop's staff roles (design 78): what each narrower role may do, and roles of the owner's own. A full
 * manager's: the screen shows it to nobody else, and the server answers nobody else.
 */
export function StaffRolesSection() {
	const [ error, setError ] = useState< string | null >( null );
	const [ editing, setEditing ] = useState< StaffRole | null | undefined >(
		undefined
	);
	const [ confirmation, confirm ] = useConfirm();
	const fail = ( failure: unknown ) => setError( errorMessage( failure ) );
	const roles =
		useServer( staffRolesKey, fetchStaffRoles, { onError: fail } ).data ??
		null;

	const done = ( message: string ) => ( now: StaffRole[] ) => {
		remember( staffRolesKey, now );
		setError( null );
		notify( message );
	};

	return (
		<Section
			title={ __( 'Staff roles', 'orillacart' ) }
			description={ __(
				'What each role may do in the shop. Give a person their role under Users; an API key or an AI assistant is given one when it is made. A Shop manager may do everything and is not listed.',
				'orillacart'
			) }
			action={
				<Button
					variant="secondary"
					onClick={ () => setEditing( null ) }
				>
					{ __( 'Add a role', 'orillacart' ) }
				</Button>
			}
		>
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			{ roles !== null && (
				<table className="oc-table">
					<thead>
						<tr>
							<th>{ __( 'Role', 'orillacart' ) }</th>
							<th>{ __( 'May', 'orillacart' ) }</th>
							<th>{ __( 'People', 'orillacart' ) }</th>
							<th>
								<span className="screen-reader-text">
									{ __( 'Actions', 'orillacart' ) }
								</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ roles.map( ( role ) => (
							<tr key={ role.slug }>
								<td>{ role.name }</td>
								<td>{ summary( role ) }</td>
								<td>{ role.holders }</td>
								<td className="oc-table__actions">
									<Button
										variant="link"
										aria-label={ sprintf(
											/* translators: %s: a role's name */
											__( 'Change %s', 'orillacart' ),
											role.name
										) }
										onClick={ () => setEditing( role ) }
									>
										{ __( 'Change', 'orillacart' ) }
									</Button>
									{ role.shipped ? (
										<Button
											variant="link"
											aria-label={ sprintf(
												/* translators: %s: a role's name */
												__(
													'Put %s back as shipped',
													'orillacart'
												),
												role.name
											) }
											onClick={ () =>
												confirm(
													sprintf(
														/* translators: %s: a role's name */
														__(
															'Put "%s" back as the shop ships it? Whoever has the role, and every key held to it, follows at once.',
															'orillacart'
														),
														role.name
													),
													() =>
														void restoreStaffRole(
															role.slug
														)
															.then(
																done(
																	__(
																		'The role is as shipped again.',
																		'orillacart'
																	)
																)
															)
															.catch( fail ),
													__(
														'Put back',
														'orillacart'
													)
												)
											}
										>
											{ __(
												'Put back as shipped',
												'orillacart'
											) }
										</Button>
									) : (
										<Button
											variant="link"
											isDestructive
											aria-label={ sprintf(
												/* translators: %s: a role's name */
												__( 'Remove %s', 'orillacart' ),
												role.name
											) }
											onClick={ () =>
												confirm(
													sprintf(
														/* translators: %s: a role's name */
														__(
															'Remove the role "%s"? Every API key and assistant held to it can do nothing from then on.',
															'orillacart'
														),
														role.name
													),
													() =>
														void removeStaffRole(
															role.slug
														)
															.then(
																done(
																	__(
																		'The role was removed.',
																		'orillacart'
																	)
																)
															)
															.catch( fail ),
													__( 'Remove', 'orillacart' )
												)
											}
										>
											{ __( 'Remove', 'orillacart' ) }
										</Button>
									) }
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			) }
			{ editing !== undefined && (
				<RoleModal
					role={ editing }
					onClose={ () => setEditing( undefined ) }
					onSaved={ ( now ) => {
						setEditing( undefined );
						done(
							editing === null
								? __( 'The role was added.', 'orillacart' )
								: __( 'The role was changed.', 'orillacart' )
						)( now );
					} }
				/>
			) }
			{ confirmation }
		</Section>
	);
}
