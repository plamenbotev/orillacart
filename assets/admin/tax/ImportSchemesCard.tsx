import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	TextControl,
} from '@wordpress/components';

import { __, sprintf } from '@wordpress/i18n';

import { money } from '../shared/money';
import { MoneyControl } from '../shared/MoneyControl';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import {
	fetchImportSchemes,
	saveImportSchemes,
	type ImportRegistration,
	type ImportSchemes,
	taxKeys,
} from './api';
import { Skeleton } from '../shared/ui';

/**
 * The registrations as the form holds them, by scheme.
 *
 * @param schemes The schemes as the shop has them; null while they load.
 */
const registrationsOf = (
	schemes: ImportSchemes | null
): Record< string, ImportRegistration > =>
	Object.fromEntries(
		( schemes?.schemes ?? [] ).map( ( registration ) => [
			registration.scheme,
			registration,
		] )
	);

/**
 * The import schemes the shop sells low-value goods under: with its number there, it charges their VAT or GST at
 * checkout up to the limit; without one, or over it, the goods go as exports and the customer pays at the border.
 * @param props
 * @param props.onSaved
 * @param props.onError
 */
export function ImportSchemesCard( {
	onSaved,
	onError,
}: {
	onSaved: () => void;
	onError: ( error: unknown ) => void;
} ) {
	const schemes =
		useServer( taxKeys.importSchemes, fetchImportSchemes, { onError } )
			.data ?? null;
	const form = useForm( registrationsOf( schemes ), { onError } );
	const draft = form.draft;
	const busy = form.busy;

	if ( schemes === null ) {
		return (
			<Card className="orillacart-card">
				<CardBody>
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				</CardBody>
			</Card>
		);
	}

	const put = ( registration: ImportRegistration ) =>
		form.edit( registration.scheme, registration );

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>
					{ __( 'Import schemes for low-value goods', 'orillacart' ) }
				</h2>
			</CardHeader>
			<CardBody>
				<p>
					{ __(
						'Selling goods into these places from outside them? Registered under a scheme, you charge their VAT or GST at checkout on orders up to its limit, and your number goes on the invoice. Without a number, or over the limit, no tax is charged: the goods go as exports, and checkout tells the customer that import VAT and duties may be due on delivery. Places you do not list are taxed as your settings above say.',
						'orillacart'
					) }
				</p>
				<table className="oc-table">
					<thead>
						<tr>
							<th>{ __( 'Scheme', 'orillacart' ) }</th>
							<th>{ __( 'Your number there', 'orillacart' ) }</th>
							<th>
								{ sprintf(
									/* translators: %s: currency code */
									__( 'Limit (%s)', 'orillacart' ),
									schemes.shop_currency
								) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ schemes.known.map( ( known ) => {
							const registration = draft[ known.scheme ];
							const legal = sprintf(
								/* translators: 1: an amount, 2: "per order" or "per item" */
								__( 'The law’s: %1$s %2$s.', 'orillacart' ),
								money( known.legal_limit, known.currency ),
								known.per_item
									? __( 'per item', 'orillacart' )
									: __( 'per order', 'orillacart' )
							);
							return (
								<tr key={ known.scheme }>
									<td>
										<CheckboxControl
											label={ known.label }
											checked={
												registration !== undefined
											}
											onChange={ ( listed ) => {
												if ( listed ) {
													put( {
														scheme: known.scheme,
														number: null,
														limit:
															known.currency ===
															schemes.shop_currency
																? known.legal_limit
																: '',
													} );
												} else {
													const {
														[ known.scheme ]:
															_removed,
														...rest
													} = draft;
													form.set( rest );
												}
											} }
										/>
									</td>
									<td>
										{ registration !== undefined && (
											<TextControl
												__next40pxDefaultSize
												label={ __(
													'Number',
													'orillacart'
												) }
												hideLabelFromVision
												placeholder={ known.example }
												help={ __(
													'Empty: not registered, the goods go as exports.',
													'orillacart'
												) }
												value={
													registration.number ?? ''
												}
												onChange={ ( number ) =>
													put( {
														...registration,
														number:
															number.trim() === ''
																? null
																: number,
													} )
												}
											/>
										) }
									</td>
									<td>
										{ registration !== undefined && (
											<MoneyControl
												label={ __(
													'Limit',
													'orillacart'
												) }
												hideLabelFromVision
												help={ legal }
												value={ registration.limit }
												onChange={ ( limit ) =>
													put( {
														...registration,
														limit,
													} )
												}
											/>
										) }
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
				<Button
					variant="secondary"
					isBusy={ busy }
					disabled={ busy }
					onClick={ () =>
						void form
							.save(
								( sent ) =>
									saveImportSchemes( Object.values( sent ) ),
								{ form: ( saved ) => registrationsOf( saved ) }
							)
							.then( ( saved ) => {
								if ( saved !== undefined ) {
									remember( taxKeys.importSchemes, saved );
									onSaved();
								}
							} )
					}
				>
					{ __( 'Save schemes', 'orillacart' ) }
				</Button>
			</CardBody>
		</Card>
	);
}
