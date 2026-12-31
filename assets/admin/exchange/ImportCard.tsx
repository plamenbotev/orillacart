import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Flex,
	FormFileUpload,
	Notice,
	ProgressBar,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import { downloadText } from '../shared/exports';
import { remember, useServer } from '../shared/query';
import {
	discardImport,
	fetchImport,
	importKey,
	latestImport,
	type ProductImport,
	startImport,
	uploadImport,
} from './api';

/** How often a running import is looked at again, in milliseconds. */
const POLL = 2000;

/**
 * Imports a products file, as the export writes it: the shop manager uploads it, sees which columns it changes
 * and which it leaves, and starts it; the shop imports it in the background and the card shows how far it got,
 * then the totals and the reasons kept for refused rows.
 *
 * @param props          The card's properties.
 * @param props.interval How often a running import is looked at again, in milliseconds.
 */
export function ImportCard( { interval = POLL }: { interval?: number } ) {
	const [ error, setError ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( false );
	const fail = ( reason: unknown ) => setError( errorMessage( reason ) );
	const current =
		useServer( importKey, latestImport, { onError: fail } ).data ?? null;
	const show = ( shown: ProductImport | null ) =>
		remember< ProductImport | null >( importKey, shown );

	useEffect( () => {
		if ( current?.status !== 'running' || current.stalled ) {
			return undefined;
		}
		const timer = window.setTimeout(
			() =>
				fetchImport( current.id )
					.then( ( found ) =>
						// Only while the card still shows that import: one discarded meanwhile stays gone.
						remember< ProductImport | null >( importKey, ( now ) =>
							now?.id === found.id ? found : now
						)
					)
					.catch( fail ),
			interval
		);

		return () => window.clearTimeout( timer );
	}, [ current, interval ] );

	const run = ( work: () => Promise< unknown > ) => {
		setBusy( true );
		setError( null );
		work()
			.catch( fail )
			.finally( () => setBusy( false ) );
	};

	return (
		<Card className="orillacart-card">
			<CardHeader>
				<h2>{ __( 'Import products', 'orillacart' ) }</h2>
			</CardHeader>
			<CardBody>
				{ error !== null && (
					<Notice status="error" onRemove={ () => setError( null ) }>
						{ error }
					</Notice>
				) }
				<p>
					{ __(
						'A CSV file as the export writes it. A row finds its product by variation_id, id or SKU and changes only the file’s columns; an empty cell clears what may be empty. A row that finds nothing adds a product. Variations are made on the product’s screen; rows change them.',
						'orillacart'
					) }
				</p>
				{ current?.status === 'ready' && (
					<>
						<p>
							{ sprintf(
								/* translators: 1: file name, 2: number of rows */
								_n(
									'%1$s has %2$d row. It changes:',
									'%1$s has %2$d rows. It changes:',
									current.rows,
									'orillacart'
								),
								current.filename,
								current.rows
							) }
						</p>
						<ul className="orillacart-import-columns">
							{ current.columns.map( ( column ) => (
								<li key={ column.id }>
									{ column.importable
										? column.label
										: sprintf(
												/* translators: %s: a column of the file, by which a product is found */
												__(
													'%s (finds the row)',
													'orillacart'
												),
												column.label
											) }
								</li>
							) ) }
						</ul>
						{ current.ignored.length > 0 && (
							<p>
								{ sprintf(
									/* translators: %s: column names */
									__( 'Left as they are: %s.', 'orillacart' ),
									current.ignored.join( ', ' )
								) }
							</p>
						) }
						<Flex justify="flex-start">
							<Button
								variant="primary"
								isBusy={ busy }
								disabled={ busy }
								onClick={ () =>
									run( () =>
										startImport( current.id ).then( show )
									)
								}
							>
								{ __( 'Start the import', 'orillacart' ) }
							</Button>
							<Button
								variant="tertiary"
								disabled={ busy }
								onClick={ () =>
									run( () =>
										discardImport( current.id ).then( () =>
											show( null )
										)
									)
								}
							>
								{ __( 'Choose another file', 'orillacart' ) }
							</Button>
						</Flex>
					</>
				) }
				{ current?.status === 'running' && (
					<>
						<p>
							{ sprintf(
								/* translators: 1: rows imported, 2: rows in all */
								__(
									'Importing: %1$d of %2$d rows.',
									'orillacart'
								),
								current.done,
								current.rows
							) }
						</p>
						<ProgressBar
							value={
								current.rows === 0
									? 0
									: ( 100 * current.done ) / current.rows
							}
						/>
						{ current.stalled && (
							<>
								<Notice
									status="warning"
									isDismissible={ false }
								>
									{ __(
										'The import stopped: no job is left to go on with it. Its rows imported so far stay. Discard it to import a file again.',
										'orillacart'
									) }
								</Notice>
								<Button
									variant="secondary"
									isDestructive
									isBusy={ busy }
									disabled={ busy }
									onClick={ () =>
										run( () =>
											discardImport( current.id ).then(
												() => show( null )
											)
										)
									}
								>
									{ __( 'Discard the import', 'orillacart' ) }
								</Button>
							</>
						) }
					</>
				) }
				{ ( current?.status === 'done' ||
					current?.status === 'failed' ) && (
					<ImportResult current={ current } />
				) }
				{ current?.status !== 'ready' &&
					current?.status !== 'running' && (
						<FormFileUpload
							accept=".csv,text/csv"
							disabled={ busy }
							onChange={ ( event ) => {
								const file = event.currentTarget.files?.[ 0 ];
								if ( file !== undefined ) {
									run( () =>
										uploadImport( file ).then( show )
									);
								}
							} }
						>
							{ busy
								? __( 'Reading the file…', 'orillacart' )
								: __( 'Choose a products file', 'orillacart' ) }
						</FormFileUpload>
					) }
			</CardBody>
		</Card>
	);
}

/**
 * @param props         The result's properties.
 * @param props.current The finished or stopped import.
 */
function ImportResult( { current }: { current: ProductImport } ) {
	const stopped = current.status === 'failed';
	const outcome = current.failed > 0 ? 'warning' : 'success';
	const reasons = stopped ? current.errors.slice( 0, -1 ) : current.errors;
	const stopReason = stopped ? current.errors.at( -1 ) : undefined;
	const format = stopped
		? /* translators: 1: file name, 2: products added, 3: rows updated, 4: rows refused */
			__(
				'The import of %1$s stopped before its end: %2$d added, %3$d updated, %4$d refused.',
				'orillacart'
			)
		: /* translators: 1: file name, 2: products added, 3: rows updated, 4: rows refused */
			__(
				'%1$s is imported: %2$d added, %3$d updated, %4$d refused.',
				'orillacart'
			);
	const summary = sprintf(
		format,
		current.filename,
		current.created,
		current.updated,
		current.failed
	);
	const partial =
		reasons.length < current.failed
			? sprintf(
					/* translators: 1: number of reasons shown, 2: total rows refused */
					__(
						'Showing reasons for the first %1$d of %2$d refused rows.',
						'orillacart'
					),
					reasons.length,
					current.failed
				)
			: null;
	const download = () =>
		downloadText(
			'product-import-errors.txt',
			[ summary, stopReason, partial, ...reasons ]
				.filter( Boolean )
				.join( '\n' ),
			'plain'
		);

	return (
		<>
			<Notice
				status={ stopped ? 'error' : outcome }
				isDismissible={ false }
			>
				{ summary }
			</Notice>
			{ stopReason && <p>{ stopReason }</p> }
			{ partial && <p role="status">{ partial }</p> }
			{ current.errors.length > 0 && (
				<Button variant="secondary" onClick={ download }>
					{ __( 'Download error summary', 'orillacart' ) }
				</Button>
			) }
			{ reasons.length > 0 && (
				<ul className="orillacart-import-errors">
					{ reasons.map( ( message, index ) => (
						<li key={ index }>{ message }</li>
					) ) }
				</ul>
			) }
		</>
	);
}
