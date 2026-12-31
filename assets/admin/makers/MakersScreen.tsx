import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	Notice,
	SelectControl,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { DataViews, type Field, type View } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { fetchInvoiceSettings, invoiceSettingsKey } from '../settings/invoices';
import { fetchSettings, settingsKey } from '../settings/api';
import { errorMessage } from '../shared/api';
import { termsKey } from '../shared/catalogChoices';
import { fetchTerms, type Named, TermTokens } from '../shared/CatalogTokens';
import {
	type Country,
	fetchCountries,
	geographyKeys,
} from '../shared/geography';
import { reload, useServer } from '../shared/query';
import { Badge, EmptyState, Page } from '../shared/ui';
import { useConfirm } from '../shared/useConfirm';
import { useForm } from '../shared/useForm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import {
	deleteMaker,
	fetchMakers,
	type Maker,
	type MakerFields,
	makerKeys,
	NEW_MAKER,
	saveMaker,
} from './api';

type Message = { status: 'success' | 'error'; text: string } | null;

const NO_TERMS: Named[] = [];
const NO_COUNTRIES: Country[] = [];
const NO_MAKERS: Maker[] = [];

/**
 * The Products → Makers screen: the companies the product pages name as makers, and as responsible persons in the
 * EU, with the brands and categories each makes.
 */
export function MakersScreen() {
	const [ confirmation, confirm ] = useConfirm();
	const [ editing, setEditingNow ] = useState< Maker | 'new' | null >( null );
	const [ leaving, guard, Guarded ] = useLeaveGuard();
	// Another row, or none, only once unsaved changes are let go; the row open stays as it is.
	const setEditing = ( next: Maker | 'new' | null ) =>
		next !== editing && guard( () => setEditingNow( next ) );
	const [ message, setMessage ] = useState< Message >( null );
	const [ view, setView ] = useState< View >( {
		type: 'table',
		page: 1,
		perPage: 50,
		fields: [ 'country', 'makes', 'responsible' ],
		titleField: 'name',
		layout: {},
	} );

	const fail = ( error: unknown ) =>
		setMessage( {
			status: 'error',
			text: errorMessage( error, {
				name: __( 'Name', 'orillacart' ),
				address: __( 'Postal address', 'orillacart' ),
				country: __( 'Country', 'orillacart' ),
				contact: __( 'Email or web page', 'orillacart' ),
				responsible_id: __(
					'Responsible person in the EU',
					'orillacart'
				),
			} ),
		} );
	const makers = useServer( makerKeys.makers, fetchMakers, {
		onError: fail,
	} ).data;
	const countries =
		useServer( geographyKeys.countries, fetchCountries, {
			once: true,
			onError: fail,
		} ).data ?? NO_COUNTRIES;
	const load = () => void reload( makerKeys.makers );

	const fields: Field< Maker >[] = [
		{
			id: 'name',
			label: __( 'Maker', 'orillacart' ),
			enableHiding: false,
			enableSorting: false,
		},
		{
			id: 'country',
			label: __( 'Country', 'orillacart' ),
			enableSorting: false,
			getValue: ( { item } ) =>
				countries.find( ( one ) => one.code === item.country )?.name ??
				item.country,
		},
		{
			id: 'makes',
			label: __( 'Makes', 'orillacart' ),
			enableSorting: false,
			getValue: ( { item } ) => makesLabel( item ),
		},
		{
			id: 'responsible',
			label: __( 'Responsible person in the EU', 'orillacart' ),
			enableSorting: false,
			getValue: ( { item } ) => responsibleLabel( item, makers ),
			render: ( { item } ) =>
				item.lacks_responsible ? (
					<Badge tone="warning">
						{ responsibleLabel( item, makers ) }
					</Badge>
				) : (
					<>{ responsibleLabel( item, makers ) }</>
				),
		},
	];

	return (
		<Page
			title={ __( 'Makers', 'orillacart' ) }
			description={ __(
				'Who makes the products you sell. To consumers in the EU and Northern Ireland, each product page must show the maker’s name, postal address and email or web page and, for a maker outside the EU, the same of a responsible person there. Name each company once, with the brands or categories it makes; a product can name another.',
				'orillacart'
			) }
			actions={
				editing === null && (
					<Button
						variant="primary"
						onClick={ () => setEditing( 'new' ) }
					>
						{ __( 'Add a maker', 'orillacart' ) }
					</Button>
				)
			}
		>
			{ confirmation }
			{ leaving }
			{ message !== null && (
				<Notice
					status={ message.status }
					onRemove={ () => setMessage( null ) }
				>
					{ message.text }
				</Notice>
			) }
			{ editing !== null && (
				<Guarded>
					<MakerForm
						key={ editing === 'new' ? 'new' : editing.id }
						maker={ editing === 'new' ? null : editing }
						makers={ makers ?? NO_MAKERS }
						countries={ countries }
						onClose={ () => setEditing( null ) }
						onSaved={ ( saved ) => {
							setEditingNow( null );
							load();
							setMessage( {
								status: 'success',
								text: sprintf(
									/* translators: %s: the maker's name */
									__( '%s was saved.', 'orillacart' ),
									saved.name
								),
							} );
						} }
						onError={ fail }
					/>
				</Guarded>
			) }
			<DataViews< Maker >
				view={ view }
				onChangeView={ setView }
				fields={ fields }
				data={ makers ?? NO_MAKERS }
				getItemId={ ( item ) => String( item.id ) }
				isLoading={ makers === undefined }
				paginationInfo={ {
					totalItems: makers?.length ?? 0,
					totalPages: 1,
				} }
				defaultLayouts={ { table: {} } }
				search={ false }
				onClickItem={ setEditing }
				isItemClickable={ () => true }
				actions={ [
					{
						id: 'edit',
						label: __( 'Edit', 'orillacart' ),
						isPrimary: true,
						callback: ( [ item ] ) => setEditing( item ?? null ),
					},
					{
						id: 'delete',
						label: __( 'Delete', 'orillacart' ),
						callback: ( [ item ] ) => {
							if ( item ) {
								confirm(
									sprintf(
										/* translators: %s: the maker's name */
										__(
											'Delete %s? The product pages no longer show it.',
											'orillacart'
										),
										item.name
									),
									() =>
										deleteMaker( item.id )
											.then( load )
											.catch( fail )
								);
							}
						},
					},
				] }
				empty={
					<EmptyState
						title={ __( 'No makers yet.', 'orillacart' ) }
						description={ __(
							'Start with the one that makes most of what you sell: yourself, if the products carry your name.',
							'orillacart'
						) }
					/>
				}
			/>
		</Page>
	);
}

/**
 * What a maker makes, in a few words.
 *
 * @param maker The maker.
 */
function makesLabel( maker: Maker ): string {
	return [
		maker.brand_ids.length > 0 &&
			sprintf(
				/* translators: %d: how many brands */
				__( 'brands: %d', 'orillacart' ),
				maker.brand_ids.length
			),
		maker.category_ids.length > 0 &&
			sprintf(
				/* translators: %d: how many categories */
				__( 'categories: %d', 'orillacart' ),
				maker.category_ids.length
			),
		maker.makes_the_rest &&
			__( 'everything no other maker is named for', 'orillacart' ),
	]
		.filter( Boolean )
		.join( '; ' );
}

/**
 * Who answers for a maker's products in the EU.
 *
 * @param maker  The maker.
 * @param makers Every maker of the shop's, once loaded.
 */
function responsibleLabel( maker: Maker, makers: Maker[] | undefined ): string {
	if ( maker.lacks_responsible ) {
		return __( 'Missing', 'orillacart' );
	}
	return maker.in_eu
		? __( 'Not needed: it is in the EU', 'orillacart' )
		: ( makers?.find( ( one ) => one.id === maker.responsible_id )?.name ??
				'' );
}

interface MakerFormProps {
	maker: Maker | null;
	makers: Maker[];
	countries: Country[];
	onClose: () => void;
	onSaved: ( maker: Maker ) => void;
	onError: ( error: unknown ) => void;
}

function MakerForm( {
	maker,
	makers,
	countries,
	onClose,
	onSaved,
	onError,
}: MakerFormProps ) {
	const form = useForm< MakerFields >( maker ?? NEW_MAKER, { onError } );
	const { draft: fields, busy } = form;
	const set = form.edit;
	const categories =
		useServer(
			termsKey( 'orillacart_category' ),
			() => fetchTerms( 'orillacart_category' ),
			{ onError }
		).data ?? NO_TERMS;
	const brands =
		useServer(
			termsKey( 'orillacart_brand' ),
			() => fetchTerms( 'orillacart_brand' ),
			{ onError }
		).data ?? NO_TERMS;
	// Someone who may edit products may not see the shop's settings: the button is then not there.
	const seller = useServer( invoiceSettingsKey, fetchInvoiceSettings, {
		once: true,
	} ).data;
	const shop = useServer( settingsKey, fetchSettings, { once: true } ).data;

	const outsideEu =
		countries.find( ( one ) => one.code === fields.country )?.in_eu ===
		false;
	const inEu = makers.filter( ( one ) => one.in_eu && one.id !== maker?.id );

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>
					{ maker === null
						? __( 'New maker', 'orillacart' )
						: maker.name }
				</h2>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Close', 'orillacart' ) }
				</Button>
			</CardHeader>
			<CardBody>
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						void form
							.save(
								( sent ) =>
									saveMaker( maker?.id ?? null, sent ),
								{ form: ( saved ) => saved }
							)
							.then( ( saved ) => saved && onSaved( saved ) );
					} }
				>
					<p>
						{ __(
							'Everyone who opens a product page sees the name, the address and the email or web page. For a person who works from home, that is their home address: a business address or a postal box with a street address keeps it private.',
							'orillacart'
						) }
					</p>
					{ seller !== undefined && seller.legal_name !== '' && (
						<p>
							<Button
								variant="secondary"
								onClick={ () => {
									set( 'name', seller.legal_name );
									set( 'address', seller.address );
									set( 'contact', seller.email );
									set( 'country', shop?.shop_country ?? '' );
								} }
							>
								{ __(
									'We make it: fill in our own details',
									'orillacart'
								) }
							</Button>
						</p>
					) }
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Name', 'orillacart' ) }
						help={ __(
							'The registered name or trade mark, as on the product.',
							'orillacart'
						) }
						value={ fields.name }
						onChange={ ( value ) => set( 'name', value ) }
						required
					/>
					<TextareaControl
						label={ __( 'Postal address', 'orillacart' ) }
						help={ __(
							'Without the country, which is added below it.',
							'orillacart'
						) }
						value={ fields.address }
						onChange={ ( value ) => set( 'address', value ) }
						required
					/>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Country', 'orillacart' ) }
						value={ fields.country }
						options={ [
							{
								value: '',
								label: __( 'Choose a country', 'orillacart' ),
							},
							...countries.map( ( country ) => ( {
								value: country.code,
								label: country.name,
							} ) ),
						] }
						onChange={ ( value ) => set( 'country', value ) }
						required
					/>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Email or web page', 'orillacart' ) }
						help={ __(
							'Where a buyer can write to them, such as safety@example.com or https://example.com/contact.',
							'orillacart'
						) }
						value={ fields.contact }
						onChange={ ( value ) => set( 'contact', value ) }
						required
					/>
					{ outsideEu && (
						<SelectControl
							__next40pxDefaultSize
							label={ __(
								'Responsible person in the EU',
								'orillacart'
							) }
							help={ __(
								'The importer, or a company the maker appointed. Add them here as a maker of their own first. Without one, the products may not be offered to consumers in the EU.',
								'orillacart'
							) }
							value={ String( fields.responsible_id ?? '' ) }
							options={ [
								{
									value: '',
									label: __( 'Not known yet', 'orillacart' ),
								},
								...inEu.map( ( one ) => ( {
									value: String( one.id ),
									label: one.name,
								} ) ),
							] }
							onChange={ ( value ) =>
								set(
									'responsible_id',
									value === '' ? null : Number( value )
								)
							}
						/>
					) }

					<h3>{ __( 'What it makes', 'orillacart' ) }</h3>
					<p>
						{ __(
							'A product’s brand counts before its category. Leave these empty for one that only some products name.',
							'orillacart'
						) }
					</p>
					<TermTokens
						label={ __(
							'Everything of these brands',
							'orillacart'
						) }
						terms={ brands }
						ids={ fields.brand_ids }
						onChange={ ( ids ) => set( 'brand_ids', ids ) }
					/>
					<TermTokens
						label={ __(
							'Everything in these categories and those below them',
							'orillacart'
						) }
						terms={ categories }
						ids={ fields.category_ids }
						onChange={ ( ids ) => set( 'category_ids', ids ) }
					/>
					<CheckboxControl
						label={ __(
							'Every product no other maker is named for',
							'orillacart'
						) }
						checked={ fields.makes_the_rest }
						onChange={ ( value ) => set( 'makes_the_rest', value ) }
					/>
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __( 'Save the maker', 'orillacart' ) }
					</Button>
				</form>
			</CardBody>
		</Card>
	);
}
