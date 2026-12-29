import { Button, SelectControl, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { exemptionFileUrl } from '../shared/exports';
import { useConfirm } from '../shared/useConfirm';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { Badge, Section, type Tone } from '../shared/ui';
import {
	addTaxExemption,
	approveTaxExemption,
	customerKeys,
	refuseTaxExemption,
	EXEMPTION_REASONS,
	fetchTaxExemptions,
	removeTaxExemption,
	type TaxExemption,
	type TaxExemptionInput,
} from './api';

const REASON_LABELS: Record< TaxExemption[ 'reason' ], string > = {
	resale: __( 'Resale', 'orillacart' ),
	nonprofit: __( 'Nonprofit', 'orillacart' ),
	government: __( 'Government', 'orillacart' ),
	other: __( 'Other', 'orillacart' ),
};

const STATUS_LABELS: Record< TaxExemption[ 'status' ], string > = {
	pending: __( 'Sent by the customer: check it', 'orillacart' ),
	approved: __( 'Approved', 'orillacart' ),
	refused: __( 'Refused', 'orillacart' ),
};

const STATUS_TONES: Record< TaxExemption[ 'status' ], Tone > = {
	pending: 'warning',
	approved: 'success',
	refused: 'neutral',
};

/** The form of a new exemption: the regions as typed, separated by commas. */
type ExemptionForm = Omit< TaxExemptionInput, 'regions' > & { regions: string };

const EMPTY: ExemptionForm = {
	reason: 'resale',
	certificate: '',
	regions: '',
	expires_on: null,
	note: '',
};

const NONE: TaxExemption[] = [];

/**
 * Where an exemption holds, and until when where it ends.
 *
 * @param exemption The exemption.
 */
function heldWhere( exemption: TaxExemption ): string {
	const where =
		exemption.regions.length === 0
			? __( 'Everywhere', 'orillacart' )
			: exemption.regions.join( ', ' );

	return exemption.expires_on === null
		? where
		: sprintf(
				/* translators: 1: where a tax exemption holds, such as "Everywhere" or states, 2: a date */
				__( '%1$s, until %2$s', 'orillacart' ),
				where,
				exemption.expires_on
			);
}

/**
 * A customer's exemptions from tax: the certificates they gave the shop, where and until when each holds. Their
 * orders taxed where one holds are sold without tax, and keep the exemption.
 * @param props
 * @param props.customerId
 * @param props.onError
 */
export function TaxExemptions( {
	customerId,
	onError,
}: {
	customerId: number;
	onError: ( error: unknown ) => void;
} ) {
	const key = customerKeys.exemptions( customerId );
	const exemptions =
		useServer( key, () => fetchTaxExemptions( customerId ), { onError } )
			.data ?? NONE;
	const shown = ( change: ( list: TaxExemption[] ) => TaxExemption[] ) =>
		remember< TaxExemption[] >( key, ( list ) => change( list ?? [] ) );
	const form = useForm( EMPTY, { onError } );
	const { draft, busy } = form;
	const [ confirmation, confirm ] = useConfirm();
	const [ adding, setAdding ] = useState( false );

	return (
		<Section
			title={ __( 'Tax exemptions', 'orillacart' ) }
			action={
				<Button
					variant="tertiary"
					size="compact"
					aria-expanded={ adding }
					onClick={ () => {
						form.reset( EMPTY );
						setAdding( ! adding );
					} }
				>
					{ adding
						? __( 'Cancel', 'orillacart' )
						: __( 'Add an exemption', 'orillacart' ) }
				</Button>
			}
		>
			{ confirmation }
			{ exemptions.length === 0 && ! adding && (
				<p className="oc-muted">
					{ __(
						'None: the customer’s orders are taxed as everyone’s.',
						'orillacart'
					) }
				</p>
			) }
			<ul className="orillacart-notes">
				{ exemptions.map( ( exemption ) => (
					<li key={ exemption.id }>
						<p>
							<strong>
								{ REASON_LABELS[ exemption.reason ] }
							</strong>
							{ ` ${ exemption.certificate } ` }
							<Badge tone={ STATUS_TONES[ exemption.status ] }>
								{ STATUS_LABELS[ exemption.status ] }
							</Badge>
						</p>
						<p>
							{ heldWhere( exemption ) }
							{ exemption.refusal !== null &&
								`. ${ exemption.refusal }` }
							{ exemption.file !== null && (
								<>
									{ ' ' }
									<a
										href={ exemptionFileUrl(
											customerId,
											exemption.id
										) }
										download
									>
										{ exemption.file }
									</a>
								</>
							) }
						</p>
						{ exemption.status === 'pending' && (
							<Review
								customerId={ customerId }
								exemption={ exemption }
								onReviewed={ ( reviewed ) =>
									shown( ( list ) =>
										list.map( ( other ) =>
											other.id === reviewed.id
												? reviewed
												: other
										)
									)
								}
								onError={ onError }
							/>
						) }
						{ exemption.note !== '' && (
							<small>{ exemption.note }</small>
						) }{ ' ' }
						<Button
							variant="link"
							isDestructive
							onClick={ () =>
								confirm(
									__(
										'Remove this exemption? Orders it covered keep it.',
										'orillacart'
									),
									() =>
										void removeTaxExemption(
											customerId,
											exemption.id
										)
											.then( () =>
												shown( ( list ) =>
													list.filter(
														( other ) =>
															other.id !==
															exemption.id
													)
												)
											)
											.catch( onError )
								)
							}
						>
							{ __( 'Remove', 'orillacart' ) }
						</Button>
					</li>
				) ) }
			</ul>
			{ adding && (
				<>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Reason', 'orillacart' ) }
						value={ draft.reason }
						options={ EXEMPTION_REASONS.map( ( value ) => ( {
							value,
							label: REASON_LABELS[ value ],
						} ) ) }
						onChange={ ( reason ) => form.edit( 'reason', reason ) }
					/>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Certificate number', 'orillacart' ) }
						value={ draft.certificate }
						onChange={ ( certificate ) =>
							form.edit( 'certificate', certificate )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Where it holds', 'orillacart' ) }
						help={ __(
							'Countries and states, such as US-TX, US-CA or DE, separated by commas. Empty for everywhere.',
							'orillacart'
						) }
						value={ draft.regions }
						onChange={ ( regions ) =>
							form.edit( 'regions', regions )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						type="date"
						label={ __( 'Expires after', 'orillacart' ) }
						help={ __(
							'Its last day; empty when it does not expire.',
							'orillacart'
						) }
						value={ draft.expires_on ?? '' }
						onChange={ ( day ) =>
							form.edit( 'expires_on', day === '' ? null : day )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Note', 'orillacart' ) }
						value={ draft.note }
						onChange={ ( note ) => form.edit( 'note', note ) }
					/>
					<Button
						variant="secondary"
						isBusy={ busy }
						disabled={ busy || draft.certificate.trim() === '' }
						onClick={ () =>
							void form.save(
								( sent ) =>
									addTaxExemption( customerId, {
										...sent,
										regions: sent.regions
											.split( ',' )
											.map( ( region ) =>
												region.trim().toUpperCase()
											)
											.filter(
												( region ) => region !== ''
											),
									} ).then( ( added ) => {
										shown( ( list ) => [ added, ...list ] );
										setAdding( false );
										return added;
									} ),
								{ form: () => EMPTY }
							)
						}
					>
						{ __( 'Add exemption', 'orillacart' ) }
					</Button>
				</>
			) }
		</Section>
	);
}

/**
 * Approves a certificate the customer sent, or refuses it with the reason they are told.
 * @param props
 * @param props.customerId
 * @param props.exemption
 * @param props.onReviewed
 * @param props.onError
 */
function Review( {
	customerId,
	exemption,
	onReviewed,
	onError,
}: {
	customerId: number;
	exemption: TaxExemption;
	onReviewed: ( reviewed: TaxExemption ) => void;
	onError: ( error: unknown ) => void;
} ) {
	const [ reason, setReason ] = useState( '' );
	// As the customer typed them, for the shop to check against the copy.
	const [ regions, setRegions ] = useState( exemption.regions.join( ', ' ) );
	const [ expires, setExpires ] = useState( exemption.expires_on ?? '' );
	const [ busy, setBusy ] = useState( false );
	const held = regions
		.split( ',' )
		.map( ( region ) => region.trim().toUpperCase() )
		.filter( ( region ) => region !== '' );
	const run = ( work: Promise< TaxExemption > ) => {
		setBusy( true );
		work.then( onReviewed )
			.catch( onError )
			.finally( () => setBusy( false ) );
	};

	return (
		<div>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Where it holds, as the copy says', 'orillacart' ) }
				help={ __(
					'Countries and states, such as US-TX, separated by commas.',
					'orillacart'
				) }
				value={ regions }
				onChange={ setRegions }
			/>
			<TextControl
				__next40pxDefaultSize
				type="date"
				label={ __( 'Its last day, as the copy says', 'orillacart' ) }
				help={ __( 'Empty when it does not expire.', 'orillacart' ) }
				value={ expires }
				onChange={ setExpires }
			/>
			<Button
				variant="primary"
				isBusy={ busy }
				disabled={ busy || held.length === 0 }
				onClick={ () =>
					run(
						approveTaxExemption( customerId, exemption.id, {
							regions: held,
							expires_on: expires === '' ? null : expires,
						} )
					)
				}
			>
				{ __( 'Approve', 'orillacart' ) }
			</Button>
			<TextControl
				__next40pxDefaultSize
				label={ __(
					'Or refuse it, telling the customer why',
					'orillacart'
				) }
				value={ reason }
				maxLength={ 200 }
				onChange={ setReason }
			/>
			<Button
				variant="secondary"
				isDestructive
				disabled={ busy || reason.trim() === '' }
				onClick={ () =>
					run(
						refuseTaxExemption(
							customerId,
							exemption.id,
							reason.trim()
						)
					)
				}
			>
				{ __( 'Refuse', 'orillacart' ) }
			</Button>
		</div>
	);
}
