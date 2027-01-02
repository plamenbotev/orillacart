import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import {
	changeSearchEngine,
	type Engine,
	fetchSearchEngine,
	rebuildSearchIndex,
	type SearchEngine,
	searchEngineKey,
} from './search';
import { remember, useServer } from '../shared/query';
import { useForm } from '../shared/useForm';
import { Field, notify, Section, Skeleton } from '../shared/ui';

interface EngineForm {
	engine: Engine;
	host: string;
	username: string;
	/** A new password; empty keeps the one saved. */
	password: string;
	clearPassword: boolean;
	index: string;
}

/**
 * The engine's settings as the form shows them: a password is never sent back, so its field starts empty.
 *
 * @param state The engine as the shop has it; null while it loads.
 */
const settingsOf = ( state: SearchEngine | null ): EngineForm => ( {
	engine: state?.engine ?? 'database',
	host: state?.host ?? '',
	username: state?.username ?? '',
	password: '',
	clearPassword: false,
	index: state?.index ?? 'orillacart',
} );

/**
 * Which engine the shop page searches with, and how far behind its index is. OpenSearch is checked before the
 * shop switches to it, so the button checks and switches rather than saves; the database answers until the index
 * is built.
 */
export function SearchEngineSection() {
	const [ error, setError ] = useState< string | null >( null );
	const fail = ( reason: unknown ) => setError( errorMessage( reason ) );
	const state =
		useServer( searchEngineKey, fetchSearchEngine, { onError: fail } )
			.data ?? null;
	const form = useForm( settingsOf( state ), { onError: fail } );
	const { engine, host, username, password, clearPassword, index } =
		form.draft;
	const busy = form.busy;
	const run = (
		work: ( sent: EngineForm ) => Promise< SearchEngine >,
		done: string
	) => {
		setError( null );
		void form
			.save( work, { form: ( result ) => settingsOf( result ) } )
			.then( ( result ) => {
				if ( result === undefined ) {
					return;
				}
				remember( searchEngineKey, result );
				if ( result.works !== false ) {
					notify( done );
				}
			} );
	};
	const parked = Object.entries( state?.parked ?? {} );

	return (
		<Section
			title={ __( 'Search', 'orillacart' ) }
			description={ __(
				'What answers the shop page’s search box. The database needs no setup; OpenSearch forgives typos and suits big catalogs.',
				'orillacart'
			) }
			footer={
				state !== null && (
					<>
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ () =>
								run(
									( sent ) =>
										changeSearchEngine( {
											engine: sent.engine,
											host: sent.host,
											username: sent.username,
											password: sent.password,
											index: sent.index,
											clear_password: sent.clearPassword,
										} ),
									__( 'Search settings saved.', 'orillacart' )
								)
							}
						>
							{ engine === 'opensearch'
								? __( 'Check and switch', 'orillacart' )
								: __( 'Save', 'orillacart' ) }
						</Button>
						<Button
							variant="secondary"
							disabled={ busy }
							onClick={ () =>
								run(
									() => rebuildSearchIndex(),
									__(
										'The index is being rebuilt.',
										'orillacart'
									)
								)
							}
						>
							{ __( 'Rebuild the index', 'orillacart' ) }
						</Button>
					</>
				)
			}
		>
			{ error !== null && (
				<Notice status="error" onRemove={ () => setError( null ) }>
					{ error }
				</Notice>
			) }
			{ state === null ? (
				! error && (
					<Skeleton lines={ 3 } widths={ [ '60%', '90%', '40%' ] } />
				)
			) : (
				<>
					{ state.works !== null && state.message !== '' && (
						<Notice
							status={ state.works ? 'success' : 'error' }
							isDismissible={ false }
						>
							{ state.message }
						</Notice>
					) }
					<Field size="l">
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Search with', 'orillacart' ) }
							value={ engine }
							options={ [
								{
									value: 'database',
									label: __(
										'The shop’s database (no setup)',
										'orillacart'
									),
								},
								{
									value: 'opensearch',
									label: __(
										'OpenSearch (typos forgiven, for big catalogs)',
										'orillacart'
									),
								},
							] }
							onChange={ ( value ) =>
								form.edit( 'engine', value )
							}
						/>
					</Field>
					{ engine === 'opensearch' && (
						<>
							<Field size="l">
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Address', 'orillacart' ) }
									help={ __(
										'Such as https://search.example.com:9200. The shop calls a public address only; one on the server’s own network is saved by whoever runs the server (on a network of sites, the network’s administrator).',
										'orillacart'
									) }
									value={ host }
									onChange={ ( value ) =>
										form.edit( 'host', value )
									}
								/>
							</Field>
							<Field size="m">
								<TextControl
									__next40pxDefaultSize
									label={ __( 'User name', 'orillacart' ) }
									value={ username }
									onChange={ ( value ) =>
										form.edit( 'username', value )
									}
								/>
							</Field>
							<Field size="m">
								<TextControl
									__next40pxDefaultSize
									type="password"
									autoComplete="off"
									label={ __( 'Password', 'orillacart' ) }
									help={
										state.password_set
											? __(
													'Saved. Leave empty to keep it.',
													'orillacart'
												)
											: ''
									}
									disabled={ clearPassword }
									value={ clearPassword ? '' : password }
									onChange={ ( value ) =>
										form.edit( 'password', value )
									}
								/>
							</Field>
							{ state.password_set && (
								<CheckboxControl
									label={ __(
										'Clear the saved one',
										'orillacart'
									) }
									checked={ clearPassword }
									onChange={ ( value ) =>
										form.edit( 'clearPassword', value )
									}
								/>
							) }
							<Field size="s">
								<TextControl
									__next40pxDefaultSize
									label={ __( 'Index', 'orillacart' ) }
									value={ index }
									onChange={ ( value ) =>
										form.edit( 'index', value )
									}
								/>
							</Field>
						</>
					) }
					<p className="oc-muted">
						{ state.engine === 'opensearch' && ! state.ready
							? __(
									'OpenSearch’s index is being built; the shop searches its database until it is.',
									'orillacart'
								)
							: sprintf(
									/* translators: 1: products to index now, 2: products waiting for a sale to start or end */
									__(
										'%1$d products are waiting to be indexed; %2$d wait for a sale to start or end.',
										'orillacart'
									),
									state.due,
									state.later
								) }{ ' ' }
						{ state.workers > 0
							? sprintf(
									/* translators: %d: number of workers */
									__(
										'%d workers build the index as products change.',
										'orillacart'
									),
									state.workers
								)
							: __(
									'WordPress builds the index after each change and every minute. For a busy shop, run workers: wp orillacart jobs work --loop.',
									'orillacart'
								) }{ ' ' }
						<a href="admin.php?page=orillacart-jobs">
							{ __( 'See the background jobs', 'orillacart' ) }
						</a>
					</p>
					{ parked.length > 0 && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'These products could not be indexed; they are tried again when they change, or when you retry them under Background jobs:',
								'orillacart'
							) }
							<ul>
								{ parked.map( ( [ product, reason ] ) => (
									<li key={ product }>
										#{ product }: { reason }
									</li>
								) ) }
							</ul>
						</Notice>
					) }
				</>
			) }
		</Section>
	);
}
