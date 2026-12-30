import {
	Button,
	CheckboxControl,
	ComboboxControl,
	FormToggle,
	Notice,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';

import { couponKeys, fetchCoupons } from '../coupons/api';
import { EMAIL_LABELS } from '../orders/labels';
import { errorMessage } from '../shared/api';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { reload, remember, useSearch, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import {
	emailKeys,
	type EmailItem,
	type EmailSettings,
	fetchEmails,
	fetchEmailSettings,
	saveEmailSettings,
} from './api';
import './emails.css';
import { EmailEditor } from './EmailEditor';
import { emailName } from './labels';
import { LookEditor } from './LookEditor';
import {
	Badge,
	DataTable,
	Field,
	Page,
	SaveBar,
	Section,
	Skeleton,
} from '../shared/ui';

type Message = { status: 'success' | 'error'; text: string } | null;

const NONE: EmailItem[] = [];

/** What is open in place of the list, when it is no email: their look. */
const LOOK = 'look';

const FORM = 'orillacart-email-settings';

/** The emails that are sent some time after something, which the shop chooses. */
const REMINDERS = [ 'payment_reminder', 'cart_reminder' ];

/**
 * The name of a kind of emails.
 *
 * @param kind The kind, "order_shipped".
 */
const kindName = ( kind: string ): string => EMAIL_LABELS[ kind ] ?? kind;

/**
 * Says that the shop wrote an email itself.
 *
 * @param props
 * @param props.emails The email, or all of a kind.
 */
function Edited( { emails }: { emails: EmailItem[] } ) {
	return emails.some( ( email ) => email.edited ) ? (
		<Badge tone="info">{ __( 'The shop’s own', 'orillacart' ) }</Badge>
	) : null;
}

/**
 * Opens an email; one link for each where a kind has several, as a refund in full and one in part.
 *
 * @param props
 * @param props.emails The emails.
 * @param props.onEdit Receives the name of the one to open.
 */
function EditEmails( {
	emails,
	onEdit,
}: {
	emails: EmailItem[];
	onEdit: ( name: string ) => void;
} ) {
	return (
		<span className="orillacart-email-links">
			{ emails.map( ( email ) => (
				<Button
					key={ email.name }
					variant="link"
					aria-label={ sprintf(
						/* translators: %s: the email whose text is edited, such as Order shipped */
						__( 'Edit: %s', 'orillacart' ),
						emailName( email.name, email.title )
					) }
					onClick={ () => onEdit( email.name ) }
				>
					{ emails.length === 1
						? __( 'Edit', 'orillacart' )
						: emailName( email.name, email.title ) }
				</Button>
			) ) }
		</span>
	);
}

/**
 * Emails that are not turned on and off here, each with the link to edit it.
 *
 * @param props
 * @param props.caption What the table lists.
 * @param props.emails  The emails.
 * @param props.onEdit  Receives the name of the one to open.
 */
function EmailTable( {
	caption,
	emails,
	onEdit,
}: {
	caption: string;
	emails: EmailItem[];
	onEdit: ( name: string ) => void;
} ) {
	return (
		<DataTable
			caption={ caption }
			columns={ [
				{
					id: 'name',
					label: __( 'Email', 'orillacart' ),
					render: ( email ) => (
						<>
							{ emailName( email.name, email.title ) }{ ' ' }
							{ email.extension !== null && (
								<Badge>{ email.extension }</Badge>
							) }{ ' ' }
							<Edited emails={ [ email ] } />
						</>
					),
				},
				{
					id: 'edit',
					label: '',
					align: 'end',
					render: ( email ) => (
						<EditEmails emails={ [ email ] } onEdit={ onEdit } />
					),
				},
			] }
			rows={ emails }
			rowKey={ ( email ) => email.name }
		/>
	);
}

/**
 * The Shop → Emails screen: who the shop's emails come from, where the shop's own go, which are sent, how they look, and
 * what each says, which the shop writes in place (design 90).
 */
export function EmailsScreen() {
	// Another screen may lead straight to one (`email` in the address).
	const [ editing, setEditing ] = useState< string | null >( () =>
		new URLSearchParams( window.location.search ).get( 'email' )
	);
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	const [ message, setMessage ] = useState< Message >( null );
	const fail = ( error: unknown ) =>
		setMessage( { status: 'error', text: errorMessage( error ) } );
	const saved =
		useServer( emailKeys.settings, fetchEmailSettings, { onError: fail } )
			.data ?? null;
	// The settings form keeps its changes while an email is open: leaving the page asks first.
	const form = useForm< EmailSettings | null >( saved, { onError: fail } );
	const settings = form.draft;
	const setSettings = ( next: EmailSettings ) => form.set( next );

	// The codes that match what is typed, from all of them: the newest first while nothing is. Only the answer
	// for the words typed last shows.
	const [ couponSearch, setCouponSearch ] = useState( '' );
	const coupons = (
		useSearch(
			couponKeys.list( { page: 1, per_page: 20 } ),
			couponSearch.trim(),
			( words ) =>
				fetchCoupons( {
					search: words === '' ? undefined : words,
					page: 1,
					per_page: 20,
				} ),
			{ delay: 250 }
		).data?.coupons ?? []
	).map( ( coupon ) => coupon.code );

	const emails = useServer( emailKeys.emails, fetchEmails ).data ?? NONE;
	const ofExtensions = emails.filter( ( email ) => email.extension !== null );
	const ofKind = ( kind: string ) =>
		emails.filter( ( email ) => email.kind === kind );
	const close = () => {
		setEditing( null );
		// The list says which emails the shop has written.
		void reload( emailKeys.emails );
	};

	if ( editing !== null ) {
		return (
			<>
				{ leaving }
				<Guarded>
					{ editing === LOOK ? (
						<LookEditor onClose={ () => guard( close ) } />
					) : (
						<EmailEditor
							name={ editing }
							siteName={ saved?.default_name ?? '' }
							onClose={ () => guard( close ) }
						/>
					) }
				</Guarded>
			</>
		);
	}

	const notice = message !== null && (
		<Notice status={ message.status } onRemove={ () => setMessage( null ) }>
			{ message.text }
		</Notice>
	);
	if ( settings === null ) {
		return (
			<Page title={ __( 'Emails', 'orillacart' ) }>
				{ message !== null ? (
					notice
				) : (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				) }
			</Page>
		);
	}

	const text = ( value: string | null ) => value ?? '';
	const blank = ( value: string ) => ( value.trim() === '' ? null : value );
	const submit = ( event: FormEvent ) => {
		event.preventDefault();
		void form
			.save(
				( sent ) =>
					sent === null
						? Promise.reject( new Error( 'Not loaded.' ) )
						: saveEmailSettings( {
								from_name: sent.from_name,
								from_address: sent.from_address,
								shop_address: sent.shop_address,
								disabled: sent.disabled,
								reminder_days: sent.reminder_days,
								cart_reminder_hours: sent.cart_reminder_hours,
								cart_reminder_coupon: sent.cart_reminder_coupon,
								item_fields: sent.item_fields,
							} ),
				{ form: ( answer ) => answer }
			)
			.then( ( answer ) => {
				if ( answer !== undefined ) {
					remember( emailKeys.settings, answer );
					setMessage( {
						status: 'success',
						text: __( 'Email settings saved.', 'orillacart' ),
					} );
				}
			} );
	};

	return (
		<Page title={ __( 'Emails', 'orillacart' ) }>
			{ notice }
			<form id={ FORM } onSubmit={ submit }>
				<Section title={ __( 'Sender', 'orillacart' ) }>
					<Field size="l">
						<TextControl
							__next40pxDefaultSize
							label={ __( 'From name', 'orillacart' ) }
							placeholder={ settings.default_name }
							value={ text( settings.from_name ) }
							onChange={ ( value ) =>
								setSettings( {
									...settings,
									from_name: blank( value ),
								} )
							}
						/>
					</Field>
					<Field size="l">
						<TextControl
							__next40pxDefaultSize
							type="email"
							label={ __( 'From address', 'orillacart' ) }
							placeholder={ settings.default_address }
							value={ text( settings.from_address ) }
							onChange={ ( value ) =>
								setSettings( {
									...settings,
									from_address: blank( value ),
								} )
							}
						/>
					</Field>
					<Field size="l">
						<TextControl
							__next40pxDefaultSize
							type="email"
							label={ __(
								'The shop’s own emails go to',
								'orillacart'
							) }
							placeholder={ settings.default_address }
							value={ text( settings.shop_address ) }
							onChange={ ( value ) =>
								setSettings( {
									...settings,
									shop_address: blank( value ),
								} )
							}
						/>
					</Field>
				</Section>
				<Section
					title={ __( 'Look', 'orillacart' ) }
					description={ __(
						'The logo, colors and foot of every email.',
						'orillacart'
					) }
				>
					<Button
						variant="secondary"
						onClick={ () => setEditing( LOOK ) }
					>
						{ __( 'Change the look', 'orillacart' ) }
					</Button>
				</Section>
				<Section
					title={ __( 'Emails sent', 'orillacart' ) }
					description={ __(
						'Switch off the ones you do not want. Edit opens what the email says.',
						'orillacart'
					) }
				>
					<DataTable
						caption={ __( 'Emails sent', 'orillacart' ) }
						columns={ [
							{
								id: 'on',
								label: __( 'Sent', 'orillacart' ),
								width: '5rem',
								render: ( kind ) => (
									<FormToggle
										aria-label={ kindName( kind ) }
										checked={
											! settings.disabled.includes( kind )
										}
										onChange={ () =>
											setSettings( {
												...settings,
												disabled:
													settings.disabled.includes(
														kind
													)
														? settings.disabled.filter(
																( current ) =>
																	current !==
																	kind
															)
														: [
																...settings.disabled,
																kind,
															],
											} )
										}
									/>
								),
							},
							{
								id: 'email',
								label: __( 'Email', 'orillacart' ),
								render: ( kind ) => (
									<>
										{ kindName( kind ) }{ ' ' }
										<Edited emails={ ofKind( kind ) } />
									</>
								),
							},
							{
								id: 'edit',
								label: '',
								align: 'end',
								render: ( kind ) => (
									<EditEmails
										emails={ ofKind( kind ) }
										onEdit={ setEditing }
									/>
								),
							},
						] }
						rows={ settings.kinds }
						rowKey={ ( kind ) => kind }
					/>
				</Section>
				{ REMINDERS.some(
					( kind ) => ! settings.disabled.includes( kind )
				) && (
					<Section title={ __( 'Reminders', 'orillacart' ) }>
						{ ! settings.disabled.includes(
							'payment_reminder'
						) && (
							<TextControl
								__next40pxDefaultSize
								type="number"
								min={ 1 }
								max={ 60 }
								label={ __(
									'Remind to pay after (days)',
									'orillacart'
								) }
								help={ __(
									'Orders on hold for a bank transfer or cheque; not cash on delivery.',
									'orillacart'
								) }
								value={ String( settings.reminder_days ) }
								onChange={ ( value ) =>
									setSettings( {
										...settings,
										reminder_days: Number( value ),
									} )
								}
							/>
						) }
						{ ! settings.disabled.includes( 'cart_reminder' ) && (
							<>
								<TextControl
									__next40pxDefaultSize
									type="number"
									min={ 1 }
									max={ 168 }
									label={ __(
										'Remind of a cart left at checkout after (hours)',
										'orillacart'
									) }
									help={ __(
										'Once, to customers who ticked the box at checkout. The cart counts abandoned then, for the report.',
										'orillacart'
									) }
									value={ String(
										settings.cart_reminder_hours
									) }
									onChange={ ( value ) =>
										setSettings( {
											...settings,
											cart_reminder_hours:
												Number( value ),
										} )
									}
								/>
								<ComboboxControl
									__next40pxDefaultSize
									label={ __(
										'Coupon in the cart reminder',
										'orillacart'
									) }
									help={ __(
										'Its code shows in the email, and the link puts it in the cart. Type to find a code; clear it for none.',
										'orillacart'
									) }
									value={
										settings.cart_reminder_coupon ?? null
									}
									options={ [
										...new Set( [
											...coupons,
											...( settings.cart_reminder_coupon
												? [
														settings.cart_reminder_coupon,
													]
												: [] ),
										] ),
									].map( ( code ) => ( {
										label: code,
										value: code,
									} ) ) }
									onFilterValueChange={ setCouponSearch }
									onChange={ ( value ) =>
										setSettings( {
											...settings,
											cart_reminder_coupon: blank(
												value ?? ''
											),
										} )
									}
								/>
							</>
						) }
					</Section>
				) }
				{ settings.item_fields_offered.length > 0 && (
					<Section
						title={ __(
							'Under each item of an order',
							'orillacart'
						) }
						description={ __(
							'What your extensions know of the products, shown in the emails that list an order’s items.',
							'orillacart'
						) }
					>
						{ settings.item_fields_offered.map( ( field ) => (
							<CheckboxControl
								key={ field.name }
								label={ field.label }
								help={ field.extension ?? undefined }
								checked={ settings.item_fields.includes(
									field.name
								) }
								onChange={ ( shown ) =>
									setSettings( {
										...settings,
										item_fields: shown
											? [
													...settings.item_fields,
													field.name,
												]
											: settings.item_fields.filter(
													( name ) =>
														name !== field.name
												),
									} )
								}
							/>
						) ) }
					</Section>
				) }
				<SaveBar
					dirty={ form.dirty }
					busy={ form.busy }
					form={ FORM }
					label={ __( 'Save', 'orillacart' ) }
				/>
			</form>
			<Section
				title={ __( 'Emails always sent', 'orillacart' ) }
				description={ __(
					'A customer asked for them, or cannot go on without them.',
					'orillacart'
				) }
			>
				<EmailTable
					caption={ __( 'Emails always sent', 'orillacart' ) }
					emails={ emails.filter(
						( email ) =>
							email.extension === null &&
							! settings.kinds.includes( email.kind )
					) }
					onEdit={ setEditing }
				/>
			</Section>
			{ ofExtensions.length > 0 && (
				<Section
					title={ __( 'Emails of extensions', 'orillacart' ) }
					description={ __(
						'The extension decides when each goes out; what it says is yours to change.',
						'orillacart'
					) }
				>
					<EmailTable
						caption={ __( 'Emails of extensions', 'orillacart' ) }
						emails={ ofExtensions }
						onEdit={ setEditing }
					/>
				</Section>
			) }
		</Page>
	);
}
