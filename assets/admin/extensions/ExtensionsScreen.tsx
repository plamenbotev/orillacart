import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { errorMessage } from '../shared/api';
import {
	reload,
	remember,
	useAction,
	useServer,
	useSettled,
} from '../shared/query';
import {
	Badge,
	DataTable,
	EmptyState,
	Field,
	Page,
	Row,
	Section,
	Skeleton,
	notify,
	type Tone,
	Dot,
} from '../shared/ui';
import { useForm } from '../shared/useForm';
import { useLeaveGuard } from '../shared/useLeaveGuard';
import { WordsForm } from '../shared/WordsForm';
import {
	checkExtension,
	checkFiles,
	createFile,
	deleteFile,
	extensionKeys,
	deleteRecording,
	disableExtension,
	enableExtension,
	fetchArchive,
	fetchExtension,
	fetchExtensions,
	fetchRecording,
	fetchRecordings,
	fetchReference,
	fetchRuns,
	withContents,
	fetchTranslations,
	fetchVersions,
	importExtension,
	installedExtension,
	installExtension,
	uploadExtension,
	type Replacing,
	restoreVersion,
	runFunction,
	runTests,
	saveSettings,
	saveTranslations,
	startCapture,
	stopCapture,
	uninstallExtension,
	writeFile,
	type Capture,
	type Extension,
	type ExtensionRun,
	type ExtensionSetting,
	type ExtensionVersion,
	type Failure,
	type Finding,
	type RecordingSummary,
	type Reference,
	type RunResult,
	type TestResult,
} from './api';
import { FailureMailSection } from './FailureMailSection';
import { ShopperValuesSection } from './ShopperValuesSection';
import { PreviewModal } from './PreviewModal';
import { CodeEditor } from './editor/CodeEditor';
import { Debugger } from './editor/Debugger';
import { outcomeTone } from './editor/debugging';
import type { Recording } from './editor/replay';
import { may } from '../shared/rights';

const STATES: Record< Extension[ 'state' ], { label: string; tone: Tone } > = {
	draft: { label: __( 'Draft', 'orillacart' ), tone: 'neutral' },
	enabled: { label: __( 'Enabled', 'orillacart' ), tone: 'success' },
	disabled: { label: __( 'Disabled', 'orillacart' ), tone: 'neutral' },
	unapproved: {
		label: __( 'Needs enabling again', 'orillacart' ),
		tone: 'danger',
	},
};

/**
 * What failed, in words.
 *
 * @param failure      One function that failed.
 * @param failure.what Its name in the script's words.
 */
const failureName = ( { what }: Failure ) =>
	what === 'start' ? __( 'Its start', 'orillacart' ) : what;

const STARTER = `extension "my_extension" {
  name: "My extension"
  version: "0.1.0"
  needs: { }
}

# What it keeps of people beyond records and fields that name a customer or an order: nothing.
# When it does keep more, take the event and forget event.person here.
on person_erased nothing

fn hello(name) {
  return "Hello, " ~ name ~ "!"
}
`;

/**
 * Settings › Extensions: the extensions written in the shop's script language (design 56). The list, then one
 * extension's files in an editor with the static check's findings, its permissions and settings, a console to run
 * one of its functions, and the buttons that enable, disable, export and uninstall it.
 */
export function ExtensionsScreen() {
	const [ error, setError ] = useState< string | null >( null );
	// The extension open in the editor, by its id: it is read, and kept, under its key.
	const [ openId, setOpen ] = useState< string | null >( null );
	const [ adding, setAdding ] = useState( false );

	const fail = ( e: unknown ) => setError( errorMessage( e ) );
	const extensions =
		useServer( extensionKeys.all, fetchExtensions, { onError: fail } )
			.data ?? null;
	const open =
		useServer(
			extensionKeys.one( openId ?? '' ),
			() => fetchExtension( openId ?? '' ),
			{ enabled: openId !== null, onError: fail }
		).data ?? null;
	const readAgain = () => void reload( extensionKeys.all );

	/**
	 * Keeps an extension the shop answered where it is shown, and opens it.
	 *
	 * @param answered The extension as answered.
	 */
	const show = ( answered: Extension ) => {
		const key = extensionKeys.one( answered.id );
		// An answer to a save carries the saved file's content only: the others are as this screen read them.
		remember< Extension >( key, ( shown ) =>
			withContents( answered, shown ?? null )
		);
		// A file somebody else saved meanwhile is in neither: the whole extension is read again.
		if (
			withContents( answered, open ).files?.some(
				( file ) => file.content === null
			)
		) {
			void reload( key );
		}
		remember< Extension[] >( extensionKeys.all, ( list ) =>
			list?.map( ( item ) =>
				item.id === answered.id ? withContents( answered, item ) : item
			)
		);
		setOpen( answered.id );
	};

	if ( openId !== null && open !== null ) {
		return (
			<ExtensionEditor
				extension={ open }
				onChange={ show }
				onBack={ () => {
					setOpen( null );
					readAgain();
				} }
				onRemoved={ () => {
					setOpen( null );
					readAgain();
				} }
			/>
		);
	}

	return (
		<Page
			title={ __( 'Extensions', 'orillacart' ) }
			error={ error }
			onDismissError={ () => setError( null ) }
			actions={
				<>
					<ImportButton
						onImported={ ( extension ) => show( extension ) }
						onError={ fail }
					/>
					<Button
						variant="primary"
						onClick={ () => setAdding( true ) }
					>
						{ __( 'New extension', 'orillacart' ) }
					</Button>
				</>
			}
		>
			{ adding && (
				<NewExtensionDialog
					onClose={ () => setAdding( false ) }
					onCreated={ ( extension ) => {
						setAdding( false );
						show( extension );
					} }
				/>
			) }
			{ extensions === null ? (
				<Skeleton lines={ 3 } />
			) : (
				<Section>
					<DataTable
						caption={ __( 'Extensions', 'orillacart' ) }
						rows={ extensions }
						rowKey={ ( row ) => row.id }
						empty={
							<EmptyState
								title={ __(
									'No extensions yet',
									'orillacart'
								) }
								description={ __(
									'An extension adds to this shop in its script language: a payment or shipping provider, endpoints and pages, records and fields, templates. Write one here, or import one.',
									'orillacart'
								) }
							/>
						}
						columns={ [
							{
								id: 'name',
								label: __( 'Extension', 'orillacart' ),
								render: ( row ) => (
									<Button
										variant="link"
										onClick={ () => setOpen( row.id ) }
									>
										{ row.name }
									</Button>
								),
							},
							{
								id: 'id',
								label: __( 'Id', 'orillacart' ),
								render: ( row ) => <code>{ row.id }</code>,
							},
							{
								id: 'version',
								label: __( 'Version', 'orillacart' ),
								render: ( row ) => row.version || '—',
							},
							{
								id: 'state',
								label: __( 'State', 'orillacart' ),
								render: ( row ) => (
									<>
										<Badge
											tone={ STATES[ row.state ].tone }
										>
											{ STATES[ row.state ].label }
										</Badge>
										{ row.stale && (
											<>
												{ ' ' }
												<Badge tone="warning">
													{ __(
														'Changed since enabled',
														'orillacart'
													) }
												</Badge>
											</>
										) }
									</>
								),
							},
							{
								id: 'problem',
								label: __( 'Failed lately', 'orillacart' ),
								render: ( row ) =>
									row.failures.length === 0 ? (
										'—'
									) : (
										<span className="oc-clamp">
											{ row.failures
												.map( failureName )
												.join( ', ' ) }
										</span>
									),
							},
						] }
					/>
				</Section>
			) }
			{ extensions?.some( ( { needs } ) =>
				needs.includes( 'browser:keep' )
			) && <ShopperValuesSection onError={ setError } /> }
			{ extensions !== null && extensions.length > 0 && (
				<FailureMailSection onError={ setError } />
			) }
		</Page>
	);
}

function NewExtensionDialog( {
	onClose,
	onCreated,
}: {
	onClose: () => void;
	onCreated: ( extension: Extension ) => void;
} ) {
	const [ id, setId ] = useState( '' );
	const [ name, setName ] = useState( '' );
	const [ error, setError ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( false );

	const create = () => {
		setBusy( true );
		installExtension( id, name, {
			'main.ocs': STARTER.replace( 'my_extension', id ).replace(
				'My extension',
				name
			),
		} )
			.then( onCreated )
			.catch( ( e ) => setError( errorMessage( e ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Modal
			title={ __( 'New extension', 'orillacart' ) }
			onRequestClose={ onClose }
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Name', 'orillacart' ) }
				value={ name }
				onChange={ ( value ) => {
					setName( value );
					if ( id === '' || id === slugOf( name ) ) {
						setId( slugOf( value ) );
					}
				} }
			/>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Id', 'orillacart' ) }
				help={ __(
					'Lowercase letters, digits and underscores; names its routes, objects and settings. It cannot change later.',
					'orillacart'
				) }
				value={ id }
				onChange={ setId }
			/>
			<div className="oc-actions">
				<Button
					variant="primary"
					onClick={ create }
					isBusy={ busy }
					disabled={ busy || id === '' || name === '' }
				>
					{ __( 'Create', 'orillacart' ) }
				</Button>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'orillacart' ) }
				</Button>
			</div>
		</Modal>
	);
}

function ImportButton( {
	onImported,
	onError,
}: {
	onImported: ( extension: Extension ) => void;
	onError: ( e: unknown ) => void;
} ) {
	// The file whose id an installed extension has, while the manager decides whether it replaces it.
	const [ asking, setAsking ] = useState< {
		file: File;
		installed: { id: string; name: string };
	} | null >( null );
	const [ keepSecrets, setKeepSecrets ] = useState( false );
	const put = ( file: File, replacing?: Replacing ) => {
		const imported = file.name.toLowerCase().endsWith( '.json' )
			? file
					.text()
					.then( ( text ) =>
						importExtension( JSON.parse( text ), replacing )
					)
					.then( ( extension ) => ( {
						extension,
						skipped: [] as string[],
					} ) )
			: uploadExtension( file, replacing );
		imported
			.then( ( { extension, skipped } ) => {
				notify(
					skipped.length === 0
						? sprintf(
								/* translators: %s: the extension's name */
								__( 'Imported %s.', 'orillacart' ),
								extension.name
							)
						: sprintf(
								/* translators: 1: the extension's name; 2: files of the zip, such as "LICENSE, package.json" */
								__(
									'Imported %1$s. Left out what is not an extension’s file: %2$s.',
									'orillacart'
								),
								extension.name,
								skipped.join( ', ' )
							)
				);
				onImported( extension );
			} )
			.catch( ( e: unknown ) => {
				const installed = replacing ? null : installedExtension( e );
				if ( installed ) {
					setKeepSecrets( false );
					setAsking( { file, installed } );
					return;
				}
				onError( e );
			} );
	};
	return (
		<>
			<Button
				variant="secondary"
				onClick={ () =>
					document
						.getElementById( 'orillacart-extension-import' )
						?.click()
				}
			>
				{ __( 'Import', 'orillacart' ) }
			</Button>
			<input
				id="orillacart-extension-import"
				type="file"
				accept="application/zip,.zip,application/json,.json"
				className="oc-visually-hidden"
				aria-label={ __( 'Import an extension file', 'orillacart' ) }
				onChange={ ( event ) => {
					const file = event.target.files?.[ 0 ];
					event.target.value = '';
					if ( file ) {
						put( file );
					}
				} }
			/>
			{ asking && (
				<Modal
					title={ __(
						'Replace an installed extension?',
						'orillacart'
					) }
					onRequestClose={ () => setAsking( null ) }
				>
					<p>
						{ sprintf(
							/* translators: 1: the installed extension's name; 2: its id */
							__(
								'%1$s (%2$s) is installed, and this file has its id. Replacing it puts the file’s scripts and templates in its place: they get its settings, its records and its scheduled jobs. It keeps running its old files, with its translations, until you enable it again: those of the file come with it then.',
								'orillacart'
							),
							asking.installed.name,
							asking.installed.id
						) }
					</p>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'This file is a new version of the same extension, from the same author: keep its secret settings (keys and passwords)',
							'orillacart'
						) }
						help={ __(
							'Otherwise they are forgotten, and you type them again before enabling it.',
							'orillacart'
						) }
						checked={ keepSecrets }
						onChange={ setKeepSecrets }
					/>
					<div className="oc-actions">
						<Button
							variant="primary"
							onClick={ () => {
								const { file, installed } = asking;
								setAsking( null );
								put( file, { id: installed.id, keepSecrets } );
							} }
						>
							{ __( 'Replace it', 'orillacart' ) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ () => setAsking( null ) }
						>
							{ __( 'Cancel', 'orillacart' ) }
						</Button>
					</div>
				</Modal>
			) }
		</>
	);
}

function ExtensionEditor( {
	extension,
	onChange,
	onBack,
	onRemoved,
}: {
	extension: Extension;
	onChange: ( extension: Extension ) => void;
	onBack: () => void;
	onRemoved: () => void;
} ) {
	const files = useMemo( () => extension.files ?? [], [ extension.files ] );
	const [ path, setPath ] = useState( files[ 0 ]?.path ?? '' );
	const [ error, setError ] = useState< string | null >( null );
	// Switching file, adding one and going back ask first while the open file has changes not saved.
	const [ leaveDialog, guard, , scope ] = useLeaveGuard();
	const [ busy, setBusy ] = useState( false );
	const [ newPath, setNewPath ] = useState( '' );
	const [ previewing, setPreviewing ] = useState( false );
	const [ granting, setGranting ] = useState( false );
	const [ removing, setRemoving ] = useState( false );
	const [ debugging, setDebugging ] = useState< Recording | null >( null );
	// Counts the recordings made here, so the list reads them again.
	const [ recorded, setRecorded ] = useState( 0 );
	const reference = useReference();
	const debug = ( recording: Recording ) => {
		setDebugging( recording );
		setRecorded( ( count ) => count + 1 );
	};
	const current = files.find( ( file ) => file.path === path );
	// The open file: what is typed, against the file as saved; a save keeps what is typed while it runs.
	const buffer = useForm( current?.content ?? '', {
		onError: ( e ) => setError( errorMessage( e ) ),
		scope,
	} );
	const content = buffer.draft;
	const dirty = current !== undefined && buffer.dirty;
	// The files as saved with this buffer in place of its file: what the check and the tests run over.
	const edited = useMemo( () => {
		const sources: Record< string, string > = {};
		for ( const file of files ) {
			sources[ file.path ] =
				file.path === path ? content : ( file.content ?? '' );
		}
		return sources;
	}, [ files, path, content ] );

	// The static check as the manager types: the files as saved with this buffer in place of its file, asked once
	// the typing has been still for a moment; only the answer for the latest files shows.
	const checkable = path.endsWith( '.ocs' ) && dirty;
	const checked = useSettled( edited, 400 );
	const checkedNow = useServer(
		extensionKeys.check( extension.id, checked ),
		() => checkFiles( checked, extension.id ),
		{ enabled: checkable, keepPrevious: true }
	).data;
	const live: Finding[] | null = checkable
		? ( checkedNow?.findings ?? null )
		: null;

	/**
	 * Runs a change of the extension and shows what it answers.
	 *
	 * @param work    The change.
	 * @param message What the toast says once it is done.
	 * @return Whether it was done.
	 */
	const act = async (
		work: Promise< Extension >,
		message?: string
	): Promise< boolean > => {
		setBusy( true );
		try {
			onChange( await work );
			if ( message ) {
				notify( message );
			}
			return true;
		} catch ( e ) {
			setError( errorMessage( e ) );
			return false;
		} finally {
			setBusy( false );
		}
	};

	/** Asks for the yes to what the shop has now: it may have changed since this screen read it. */
	const askToEnable = async () => {
		if ( await act( fetchExtension( extension.id ) ) ) {
			setGranting( true );
		}
	};

	const openFile = ( next: string, text?: string ) => {
		setPath( next );
		buffer.reset(
			text ?? files.find( ( item ) => item.path === next )?.content ?? ''
		);
	};

	const saveFile = () => {
		const saving = path;
		void buffer
			.save( ( text ) => writeFile( extension.id, saving, text ), {
				form: ( _answer, sent ) => sent,
				saved: __( 'File saved.', 'orillacart' ),
			} )
			.then( ( answer ) => {
				if ( answer !== undefined ) {
					onChange( answer );
				}
			} );
	};

	// A path the extension has opens that file: "Add file" never writes over one.
	const addFile = () => {
		const added = newPath.trim();
		if ( files.some( ( file ) => file.path === added ) ) {
			guard( () => {
				openFile( added );
				setNewPath( '' );
			} );
			return;
		}
		guard( () => {
			void act( createFile( extension.id, added ) ).then( ( made ) => {
				if ( made ) {
					openFile( added, '' );
					setNewPath( '' );
				}
			} );
		} );
	};

	const state = STATES[ extension.state ];

	return (
		<Page
			title={ extension.name }
			error={ error }
			onDismissError={ () => setError( null ) }
			actions={
				<>
					<Button
						variant="tertiary"
						onClick={ () => guard( onBack ) }
					>
						{ __( 'All extensions', 'orillacart' ) }
					</Button>
					<Button
						variant="secondary"
						onClick={ () =>
							fetchArchive( extension.id )
								.then( ( archive ) =>
									download(
										archive.filename,
										Uint8Array.from(
											atob( archive.content ),
											( c ) => c.charCodeAt( 0 )
										),
										archive.mime_type
									)
								)
								.catch( ( e ) => setError( errorMessage( e ) ) )
						}
					>
						{ __( 'Export', 'orillacart' ) }
					</Button>
					{ may( 'orillacart_extensions' ) && (
						<Button
							variant="secondary"
							onClick={ () => setPreviewing( true ) }
							disabled={ ( extension.findings ?? [] ).length > 0 }
						>
							{ __( 'Preview', 'orillacart' ) }
						</Button>
					) }
					{ extension.state === 'enabled' ? (
						<Button
							variant="secondary"
							onClick={ () =>
								act(
									disableExtension( extension.id ),
									__( 'Extension disabled.', 'orillacart' )
								)
							}
							disabled={ busy }
						>
							{ __( 'Disable', 'orillacart' ) }
						</Button>
					) : (
						<Button
							variant="primary"
							onClick={ () => void askToEnable() }
							disabled={
								busy || ( extension.findings ?? [] ).length > 0
							}
						>
							{ extension.stale ||
							extension.state === 'unapproved'
								? __( 'Enable again', 'orillacart' )
								: __( 'Enable', 'orillacart' ) }
						</Button>
					) }
					{ extension.state === 'enabled' && extension.stale && (
						<Button
							variant="primary"
							onClick={ () => void askToEnable() }
							disabled={ busy }
						>
							{ __( 'Enable the new files', 'orillacart' ) }
						</Button>
					) }
				</>
			}
		>
			{ leaveDialog }
			<h2>{ extension.name }</h2>
			<p className="oc-muted">
				<code>{ extension.id }</code>{ ' ' }
				{ extension.version && `· ${ extension.version } ` }·{ ' ' }
				<Badge tone={ state.tone }>{ state.label }</Badge>
				{ extension.state === 'enabled' && (
					<>
						<Dot />
						{ extension.granted.length > 0
							? sprintf(
									/* translators: %s: the permissions an extension has */
									__( 'Granted: %s', 'orillacart' ),
									extension.granted.join( ', ' )
								)
							: __( 'Granted: nothing', 'orillacart' ) }
					</>
				) }
			</p>
			{ ( extension.files_not_right ?? [] ).length > 0 && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: files and folders on the server */
						__(
							'Its files on the web could not all be changed, so old ones may still be served or new ones missing. Let PHP write there; Tools → Site Health then puts them right. %s',
							'orillacart'
						),
						( extension.files_not_right ?? [] ).join( ', ' )
					) }
				</Notice>
			) }
			{ extension.state === 'unapproved' && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'This extension does not run: what the database holds of it is not what a manager enabled. That is so after some updates, after the site was moved or copied, or when its security keys changed. If none of these happened, somebody may have changed the database. Look through its files and what it asks for, then enable it again.',
						'orillacart'
					) }
				</Notice>
			) }
			{ extension.state !== 'unapproved' &&
				extension.failures.length > 0 && (
					<Notice status="warning" isDismissible={ false }>
						<p>
							{ may( 'orillacart_extensions' )
								? __(
										'These functions failed in the last week. The extension stays enabled; its recent runs below say why they failed. Enabling it again clears this list.',
										'orillacart'
									)
								: __(
										'These functions failed in the last week. The extension stays enabled. Someone who may change extensions can see why.',
										'orillacart'
									) }
						</p>
						<ul>
							{ extension.failures.map( ( failure ) => (
								<li key={ failure.what }>
									{ sprintf(
										/* translators: 1: a function of the extension, such as "on order_paid"; 2: a date and time */
										__(
											'%1$s, last on %2$s',
											'orillacart'
										),
										failureName( failure ),
										new Date(
											failure.last_at
										).toLocaleString()
									) }
								</li>
							) ) }
						</ul>
					</Notice>
				) }

			<Section
				title={ __( 'Files', 'orillacart' ) }
				description={ __(
					'Scripts end in .ocs and compile together; templates go under templates/, scripts, styles and SVGs for the browser under assets/, and examples (.json) for its tests under examples/. A change to an enabled extension runs once it is enabled again.',
					'orillacart'
				) }
			>
				<Row>
					<Field size="m">
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'File', 'orillacart' ) }
							value={ path }
							options={ files.map( ( file ) => ( {
								value: file.path,
								label: file.path,
							} ) ) }
							onChange={ ( next ) =>
								guard( () => openFile( next ) )
							}
						/>
					</Field>
					<Field size="m">
						<TextControl
							__next40pxDefaultSize
							label={ __( 'New file', 'orillacart' ) }
							placeholder="templates/support.html"
							value={ newPath }
							onChange={ setNewPath }
						/>
					</Field>
					<Field size="xs" className="oc-field--aligned">
						<Button
							variant="secondary"
							disabled={ newPath.trim() === '' || busy }
							onClick={ addFile }
						>
							{ __( 'Add file', 'orillacart' ) }
						</Button>
					</Field>
				</Row>
				<Field size="full">
					<CodeEditor
						label={ path || __( 'Contents', 'orillacart' ) }
						value={ content }
						onChange={ ( text ) => buffer.set( text ) }
						path={ path }
						findings={ ( live ?? [] ).filter(
							( finding ) => finding.file === path
						) }
						reference={ reference }
						routes={ extension.routes ?? null }
						disabled={ current === undefined }
					/>
				</Field>
				<div className="oc-actions">
					<Button
						variant="primary"
						disabled={ ! dirty || busy || buffer.busy }
						isBusy={ buffer.busy }
						onClick={ saveFile }
					>
						{ __( 'Save file', 'orillacart' ) }
					</Button>
					<Button
						variant="secondary"
						disabled={ busy }
						onClick={ () => act( checkExtension( extension.id ) ) }
					>
						{ __( 'Check', 'orillacart' ) }
					</Button>
					<Button
						variant="tertiary"
						isDestructive
						disabled={ current === undefined || busy }
						onClick={ () =>
							act( deleteFile( extension.id, path ) ).then(
								( deleted ) =>
									deleted &&
									openFile(
										files.find( ( f ) => f.path !== path )
											?.path ?? ''
									)
							)
						}
					>
						{ __( 'Delete file', 'orillacart' ) }
					</Button>
				</div>
				<Findings
					findings={
						live === null
							? extension.findings
							: live.map( describeFinding )
					}
					unsaved={ live !== null }
				/>
			</Section>

			{ debugging !== null && (
				<Debugger
					recording={ debugging }
					onClose={ () => setDebugging( null ) }
				/>
			) }

			<Versions
				extension={ extension }
				onChange={ onChange }
				onError={ setError }
			/>

			{ /* What its runs touched holds customers' data: the full extensions right's alone. */ }
			{ may( 'orillacart_extensions' ) && (
				<Runs extension={ extension } />
			) }

			{ extension.settings !== null && extension.settings.length > 0 && (
				<SettingsSection
					extension={ extension }
					onChange={ onChange }
					onError={ setError }
				/>
			) }

			<Translations extension={ extension } onError={ setError } />

			<Console
				extension={ extension }
				files={ edited }
				onError={ setError }
				onDebug={ debug }
			/>

			{ may( 'orillacart_extensions' ) && (
				<Recordings
					extension={ extension }
					recorded={ recorded }
					onOpen={ setDebugging }
					onError={ setError }
				/>
			) }

			<Section
				title={ __( 'Uninstall', 'orillacart' ) }
				description={ __(
					'Removes the extension with its files and settings. Export it first to keep a copy.',
					'orillacart'
				) }
			>
				{ removing ? (
					<div className="oc-actions">
						<Button
							variant="primary"
							isDestructive
							onClick={ () =>
								uninstallExtension( extension.id )
									.then( () => {
										notify(
											__(
												'Extension uninstalled.',
												'orillacart'
											)
										);
										onRemoved();
									} )
									.catch( ( e ) =>
										setError( errorMessage( e ) )
									)
							}
						>
							{ __( 'Yes, uninstall it', 'orillacart' ) }
						</Button>
						<Button
							variant="tertiary"
							onClick={ () => setRemoving( false ) }
						>
							{ __( 'Keep it', 'orillacart' ) }
						</Button>
					</div>
				) : (
					<Button
						variant="secondary"
						isDestructive
						onClick={ () => setRemoving( true ) }
					>
						{ __( 'Uninstall', 'orillacart' ) }
					</Button>
				) }
			</Section>

			{ previewing && (
				<PreviewModal
					extension={ extension }
					onClose={ () => setPreviewing( false ) }
				/>
			) }
			{ granting && (
				<GrantDialog
					extension={ extension }
					onClose={ () => setGranting( false ) }
					onGrant={ () => {
						setGranting( false );
						void act(
							enableExtension( extension ),
							__( 'Extension enabled.', 'orillacart' )
						);
					} }
				/>
			) }
		</Page>
	);
}

/**
 * A finding as the saved check writes it: file, message, line and column.
 *
 * @param finding The finding as the site answered it.
 */
function describeFinding( finding: Finding ): string {
	return `${ finding.file ? finding.file + ': ' : '' }${
		finding.message
	} (line ${ finding.line }, column ${ finding.column })`;
}

/** The site's script reference, fetched once per screen; null until it arrives or when it cannot. */
function useReference(): Reference | null {
	// The editor works without it: a failure shows none.
	return useServer( extensionKeys.reference, fetchReference ).data ?? null;
}

function Findings( {
	findings,
	unsaved = false,
}: {
	findings: string[] | null;
	unsaved?: boolean;
} ) {
	if ( findings === null ) {
		return null;
	}
	if ( findings.length === 0 ) {
		return (
			<Notice status="success" isDismissible={ false }>
				{ unsaved
					? __( 'The scripts compile as edited.', 'orillacart' )
					: __( 'The scripts compile.', 'orillacart' ) }
			</Notice>
		);
	}
	return (
		<Notice status="error" isDismissible={ false }>
			<ul>
				{ findings.map( ( finding ) => (
					<li key={ finding }>{ finding }</li>
				) ) }
			</ul>
		</Notice>
	);
}

/**
 * What the extension's own tests say of the files about to be enabled (design 93). It warns and refuses nothing: an urgent
 * fix does not wait for an old example.
 *
 * @param props
 * @param props.extension The extension.
 */
function TestsBefore( { extension }: { extension: Extension } ) {
	const ran = useServer(
		extensionKeys.tests( extension.id, extension.updated_at ),
		() => runTests( extension.id )
	);
	if ( ran.error !== null ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ sprintf(
					/* translators: %s: the problem */
					__( 'Its tests could not run: %s', 'orillacart' ),
					errorMessage( ran.error )
				) }
			</Notice>
		);
	}
	if ( ran.data === undefined ) {
		return <p>{ __( 'Running its tests…', 'orillacart' ) }</p>;
	}
	const { tests } = ran.data;
	const failing = tests.filter( ( test ) => ! test.ok );
	if ( tests.length === 0 ) {
		return (
			<p>
				{ __(
					'It brings no tests, so nothing says yet that it works.',
					'orillacart'
				) }
			</p>
		);
	}
	if ( failing.length === 0 ) {
		return (
			<p>
				{ sprintf(
					/* translators: %d: how many tests */
					_n(
						'Its %d test passes.',
						'All its %d tests pass.',
						tests.length,
						'orillacart'
					),
					tests.length
				) }
			</p>
		);
	}
	return (
		<Notice status="warning" isDismissible={ false }>
			<p>
				{ sprintf(
					/* translators: 1: how many tests fail, 2: how many there are */
					__(
						'%1$d of its %2$d tests fail. You can enable it all the same.',
						'orillacart'
					),
					failing.length,
					tests.length
				) }
			</p>
			<ul>
				{ failing.map( ( test, index ) => (
					<li key={ index }>
						<strong>{ test.name }</strong>: { test.message }
					</li>
				) ) }
			</ul>
		</Notice>
	);
}

function GrantDialog( {
	extension,
	onClose,
	onGrant,
}: {
	extension: Extension;
	onClose: () => void;
	onGrant: () => void;
} ) {
	const [ agreed, setAgreed ] = useState( extension.needs.length === 0 );
	const headers = extension.headers ?? [];
	return (
		<Modal
			title={ __( 'Enable the extension', 'orillacart' ) }
			onRequestClose={ onClose }
		>
			{ extension.needs.length === 0 ? (
				<p>
					{ __(
						'It asks for no permissions: it can read nothing of the shop, change no price, take no payment and call nothing outside the shop.',
						'orillacart'
					) }
				</p>
			) : (
				<>
					<p>
						{ __(
							'It asks for these permissions. It will have them, and nothing more, as long as it runs:',
							'orillacart'
						) }
					</p>
					<ul>
						{ extension.needs.map( ( need ) => (
							<li key={ need }>
								<code>{ need }</code>
								{ extension.needs_said?.[ need ] &&
									` (${ extension.needs_said[ need ] })` }
							</li>
						) ) }
					</ul>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'I grant these permissions',
							'orillacart'
						) }
						checked={ agreed }
						onChange={ setAgreed }
					/>
				</>
			) }
			<div className="oc-extension-tests">
				<TestsBefore extension={ extension } />
			</div>
			{ headers.length > 0 && (
				<p>
					{ sprintf(
						/* translators: %s: names of request headers, such as "x-acme-signature" */
						__(
							'To check who sent a request, it also reads these headers: %s',
							'orillacart'
						),
						headers.join( ', ' )
					) }
				</p>
			) }
			<div className="oc-actions">
				<Button
					variant="primary"
					disabled={ ! agreed }
					onClick={ onGrant }
				>
					{ __( 'Enable', 'orillacart' ) }
				</Button>
				<Button variant="tertiary" onClick={ onClose }>
					{ __( 'Cancel', 'orillacart' ) }
				</Button>
			</div>
		</Modal>
	);
}

function SettingsSection( {
	extension,
	onChange,
	onError,
}: {
	extension: Extension;
	onChange: ( extension: Extension ) => void;
	onError: ( message: string ) => void;
} ) {
	const declared = extension.settings ?? [];
	const form = useForm( initial( declared ), {
		onError: ( e ) => onError( errorMessage( e ) ),
	} );
	const values = form.draft;
	const busy = form.busy;

	const save = () => {
		void form
			.save( ( sent ) => saveSettings( extension.id, sent ), {
				form: ( next ) => initial( next.settings ?? [] ),
				saved: __( 'Settings saved.', 'orillacart' ),
			} )
			.then( ( next ) => {
				if ( next !== undefined ) {
					onChange( next );
				}
			} );
	};

	return (
		<Section
			title={ __( 'Settings', 'orillacart' ) }
			description={ __(
				'What the extension declares; secrets are kept sealed and never shown again.',
				'orillacart'
			) }
		>
			{ declared.map( ( setting ) => (
				<SettingField
					key={ setting.key }
					setting={ setting }
					value={ values[ setting.key ] }
					onChange={ ( value ) => form.edit( setting.key, value ) }
				/>
			) ) }
			<div className="oc-actions">
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ busy }
					disabled={ busy }
				>
					{ __( 'Save settings', 'orillacart' ) }
				</Button>
			</div>
		</Section>
	);
}

function SettingField( {
	setting,
	value,
	onChange,
}: {
	setting: ExtensionSetting;
	value: string | boolean | undefined;
	onChange: ( value: string | boolean ) => void;
} ) {
	if ( setting.type === 'boolean' ) {
		return (
			<ToggleControl
				__nextHasNoMarginBottom
				label={ setting.label }
				help={ setting.help }
				checked={ value === true }
				onChange={ onChange }
			/>
		);
	}
	if ( setting.type === 'choice' ) {
		return (
			<Field size="m">
				<SelectControl
					__next40pxDefaultSize
					label={ setting.label }
					help={ setting.help }
					value={ String( value ?? '' ) }
					options={ [
						{ value: '', label: '—' },
						...Object.entries( setting.choices ).map(
							( [ v, label ] ) => ( { value: v, label } )
						),
					] }
					onChange={ onChange }
				/>
			</Field>
		);
	}
	return (
		<Field size="m">
			<TextControl
				__next40pxDefaultSize
				type={ INPUT_TYPES[ setting.type ] ?? 'text' }
				label={ setting.label }
				help={
					setting.type === 'secret' && setting.set
						? sprintf(
								/* translators: %s: the setting's help text */
								__(
									'%s Set; leave empty to keep it.',
									'orillacart'
								),
								setting.help
							).trim()
						: setting.help
				}
				placeholder={
					setting.type === 'secret' && setting.set
						? '••••••••'
						: undefined
				}
				value={ String( value ?? '' ) }
				onChange={ onChange }
			/>
		</Field>
	);
}

/** The input type of each setting type; text for the rest. */
const INPUT_TYPES: Record< string, 'password' | 'number' > = {
	secret: 'password',
	number: 'number',
};

function initial(
	declared: ExtensionSetting[]
): Record< string, string | boolean > {
	const values: Record< string, string | boolean > = {};
	for ( const setting of declared ) {
		if ( setting.type === 'boolean' ) {
			values[ setting.key ] = setting.value === true;
		} else if ( setting.type === 'secret' ) {
			values[ setting.key ] = '';
		} else {
			values[ setting.key ] = String( setting.value ?? '' );
		}
	}
	return values;
}

function Console( {
	extension,
	files,
	onError,
	onDebug,
}: {
	extension: Extension;
	files: Record< string, string >;
	onError: ( message: string ) => void;
	onDebug: ( recording: Recording ) => void;
} ) {
	const [ fn, setFn ] = useState( '' );
	const [ args, setArgs ] = useState( '[]' );
	const failed = ( e: unknown ) => onError( errorMessage( e ) );
	// What the latest run of a function answered.
	const ran = useAction(
		( call: { args: unknown[]; debug: boolean } ) =>
			runFunction( extension.id, fn, call.args, call.debug ),
		{ onError: failed }
	);
	const result: RunResult | null = ran.result ?? null;
	const busy = ran.busy;
	// The tests' outcomes from the latest run, of them all or of one recorded.
	const tested = useAction(
		( only: string | undefined ) => runTests( extension.id, files, only ),
		{ onError: failed }
	);
	const tests: TestResult[] | null = tested.result?.tests ?? null;
	const [ debuggingTest, setDebuggingTest ] = useState< string | null >(
		null
	);
	const testing = tested.busy && debuggingTest === null;

	const test = () => void tested.run( undefined );

	// One test again over the same files, recorded: its result replaces the list's and its recording opens.
	const debugTest = ( name: string ) => {
		setDebuggingTest( name );
		void tested
			.run( name )
			.then( ( answer ) => {
				if ( answer === undefined ) {
					return;
				}
				const recording = answer.tests.find(
					( t ) => t.name === name
				)?.recording;
				if ( recording ) {
					onDebug( recording );
				} else {
					onError(
						__(
							'The test ran but left no recording to debug.',
							'orillacart'
						)
					);
				}
			} )
			.finally( () => setDebuggingTest( null ) );
	};

	const run = ( debug = false ) => {
		let parsed: unknown;
		try {
			parsed = JSON.parse( args || '[]' );
		} catch {
			onError(
				__(
					'The arguments are a JSON list, such as ["Ada", 3].',
					'orillacart'
				)
			);
			return;
		}
		if ( ! Array.isArray( parsed ) ) {
			onError(
				__(
					'The arguments are a JSON list, such as ["Ada", 3].',
					'orillacart'
				)
			);
			return;
		}
		void ran.run( { args: parsed, debug } ).then( ( answer ) => {
			if ( answer === undefined || ! debug ) {
				return;
			}
			if ( answer.recording ) {
				onDebug( answer.recording );
			} else {
				onError(
					__(
						'The function ran but left no recording to debug.',
						'orillacart'
					)
				);
			}
		} );
	};

	return (
		<Section
			title={ __( 'Console', 'orillacart' ) }
			description={ __(
				'Runs one top-level function of the extension and shows what it returned and what the run used. An enabled extension runs the files it was enabled with, under its granted permissions; a draft or a disabled one runs its saved files with nothing granted.',
				'orillacart'
			) }
		>
			<Row>
				<Field size="s">
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Function', 'orillacart' ) }
						value={ fn }
						onChange={ setFn }
						placeholder="hello"
					/>
				</Field>
				<Field size="m">
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Arguments (JSON list)', 'orillacart' ) }
						value={ args }
						onChange={ setArgs }
					/>
				</Field>
				<Field size="xs" className="oc-field--aligned">
					<Button
						variant="secondary"
						onClick={ () => run() }
						isBusy={ busy }
						disabled={ busy || fn === '' }
					>
						{ __( 'Run', 'orillacart' ) }
					</Button>
				</Field>
				<Field size="xs" className="oc-field--aligned">
					<Button
						variant="tertiary"
						onClick={ () => run( true ) }
						disabled={ busy || fn === '' }
						label={ __(
							'Run the function recorded, and open the recording in the debugger',
							'orillacart'
						) }
						showTooltip
					>
						{ __( 'Debug', 'orillacart' ) }
					</Button>
				</Field>
			</Row>
			{ result && (
				<Notice
					status={ result.ok ? 'success' : 'warning' }
					isDismissible={ false }
				>
					<pre className="oc-code">
						{ result.ok
							? JSON.stringify( result.result, null, 2 )
							: ( result.stopped ??
								`${ result.failure?.kind }: ${ result.failure?.message }` ) }
					</pre>
					<p className="oc-muted">
						{ sprintf(
							/* translators: 1: steps, 2: calls, 3: seconds */
							__(
								'Used %1$d steps, %2$d calls, %3$s s.',
								'orillacart'
							),
							result.used.steps ?? 0,
							result.used.calls ?? 0,
							String( result.used.seconds ?? 0 )
						) }
					</p>
				</Notice>
			) }
			<Row>
				<Field size="xs" className="oc-field--aligned">
					<Button
						variant="secondary"
						onClick={ test }
						isBusy={ testing }
						disabled={ testing }
					>
						{ __( 'Run tests', 'orillacart' ) }
					</Button>
				</Field>
				<Field size="l">
					<p className="oc-muted">
						{ __(
							"Runs the test declarations of the files as edited, with HTTP answered from each test's map and what it writes rolled back.",
							'orillacart'
						) }
					</p>
				</Field>
			</Row>
			{ tests && (
				<TestResults
					tests={ tests }
					debugging={ debuggingTest }
					onDebug={ debugTest }
				/>
			) }
		</Section>
	);
}

/**
 * The tests' outcomes, each with a button that runs it again recorded, for the debugger.
 *
 * @param props
 * @param props.tests     The tests' results.
 * @param props.debugging The test being run for the debugger, if one is.
 * @param props.onDebug   Runs a test, by name, for the debugger.
 */
function TestResults( {
	tests,
	debugging = null,
	onDebug,
}: {
	tests: TestResult[];
	debugging?: string | null;
	onDebug?: ( name: string ) => void;
} ) {
	if ( tests.length === 0 ) {
		return (
			<Notice status="info" isDismissible={ false }>
				{ __(
					'The extension declares no tests. Add test "name" { } fn() { assert … } to a script.',
					'orillacart'
				) }
			</Notice>
		);
	}
	const failed = tests.filter( ( t ) => ! t.ok ).length;
	return (
		<Notice
			status={ failed === 0 ? 'success' : 'warning' }
			isDismissible={ false }
		>
			<p>
				{ failed === 0
					? sprintf(
							/* translators: %d: how many tests */
							_n(
								'%d test passed.',
								'%d tests passed.',
								tests.length,
								'orillacart'
							),
							tests.length
						)
					: sprintf(
							/* translators: 1: how many failed, 2: how many tests */
							__( '%1$d of %2$d tests failed.', 'orillacart' ),
							failed,
							tests.length
						) }
			</p>
			<ul className="oc-tests">
				{ tests.map( ( t ) => (
					<li
						key={ t.name }
						className={ `oc-tests__line oc-tests__line--${ t.ok ? 'ok' : 'failed' }` }
					>
						<Badge tone={ t.ok ? 'success' : 'danger' }>
							{ t.ok
								? __( 'ok', 'orillacart' )
								: __( 'failed', 'orillacart' ) }
						</Badge>{ ' ' }
						<strong>{ t.name }</strong>
						{ t.message && <span>{ ': ' + t.message }</span> }
						{ t.message && t.line !== null && (
							<span>
								{ ' ' }
								{ t.file
									? sprintf(
											/* translators: 1: a file's name, 2: a line number */
											__(
												'(%1$s line %2$d)',
												'orillacart'
											),
											t.file,
											t.line
										)
									: sprintf(
											/* translators: %d: a line number */
											__( '(line %d)', 'orillacart' ),
											t.line
										) }
							</span>
						) }
						{ t.http.length > 0 && (
							<span className="oc-muted">
								{ ' · ' +
									t.http
										.map(
											( h ) =>
												`${ h.method } ${ h.url } → ${ h.status }`
										)
										.join( ', ' ) }
							</span>
						) }
						{ onDebug && (
							<>
								{ ' ' }
								<Button
									variant="link"
									isBusy={ debugging === t.name }
									disabled={ debugging !== null }
									label={ sprintf(
										/* translators: %s: a test's name */
										__(
											'Debug the test %s: run it again recorded',
											'orillacart'
										),
										t.name
									) }
									onClick={ () => onDebug( t.name ) }
								>
									{ __( 'Debug', 'orillacart' ) }
								</Button>
							</>
						) }
					</li>
				) ) }
			</ul>
		</Notice>
	);
}

/**
 * The versions kept of the extension's files, with a restore for each.
 *
 * @param props
 * @param props.extension The extension.
 * @param props.onChange  Takes the extension as a restore answers it.
 * @param props.onError   Takes a message when a request fails.
 */
function Versions( {
	extension,
	onChange,
	onError,
}: {
	extension: Extension;
	onChange: ( extension: Extension ) => void;
	onError: ( message: string ) => void;
} ) {
	const versions =
		useServer(
			extensionKeys.versions( extension.id, extension.updated_at ),
			() => fetchVersions( extension.id ),
			{ onError: ( e ) => onError( errorMessage( e ) ) }
		).data?.versions ?? null;
	const [ busy, setBusy ] = useState( false );
	const restore = async ( number: number ) => {
		setBusy( true );
		try {
			onChange( await restoreVersion( extension.id, number ) );
			notify(
				sprintf(
					/* translators: %d: a version's number */
					__( 'Version %d restored.', 'orillacart' ),
					number
				)
			);
		} catch ( e ) {
			onError( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};
	return (
		<Section
			title={ __( 'Versions', 'orillacart' ) }
			description={ __(
				'The files as they stood after each save, delete, import and restore; the last thirty are kept. Restoring makes a version the newest; an enabled extension runs what it was enabled with until enabled again.',
				'orillacart'
			) }
		>
			<DataTable
				columns={ [
					{
						id: 'number',
						label: __( 'Version', 'orillacart' ),
						width: '6rem',
						render: ( v: ExtensionVersion ) => (
							<>
								{ v.number }
								{ v.current && (
									<>
										{ ' ' }
										<Badge tone="success">
											{ __( 'current', 'orillacart' ) }
										</Badge>
									</>
								) }
							</>
						),
					},
					{
						id: 'note',
						label: __( 'Change', 'orillacart' ),
						render: ( v: ExtensionVersion ) => v.note,
					},
					{
						id: 'files',
						label: __( 'Files', 'orillacart' ),
						render: ( v: ExtensionVersion ) => v.files.length,
						align: 'end',
					},
					{
						id: 'at',
						label: __( 'When', 'orillacart' ),
						nowrap: true,
						render: ( v: ExtensionVersion ) =>
							new Date( v.created_at ).toLocaleString(),
					},
					{
						id: 'restore',
						label: '',
						align: 'end',
						render: ( v: ExtensionVersion ) =>
							v.current ? null : (
								<Button
									variant="tertiary"
									disabled={ busy }
									onClick={ () => restore( v.number ) }
								>
									{ __( 'Restore', 'orillacart' ) }
								</Button>
							),
					},
				] }
				rows={ versions ?? [] }
				rowKey={ ( v ) => v.number }
				loading={ versions === null }
				empty={ __( 'No versions kept yet.', 'orillacart' ) }
			/>
		</Section>
	);
}

/**
 * The extension's words in the site's other languages. Nothing on a site in one language, or for an extension without
 * words.
 *
 * @param props
 * @param props.extension The extension.
 * @param props.onError   Takes a message when a request fails.
 */
function Translations( {
	extension,
	onError,
}: {
	extension: Extension;
	onError: ( message: string ) => void;
} ) {
	const key = extensionKeys.translations(
		extension.id,
		extension.updated_at
	);
	const shown = useServer( key, () => fetchTranslations( extension.id ), {
		onError: ( e ) => onError( errorMessage( e ) ),
	} ).data;
	if (
		shown === undefined ||
		shown.languages.length === 0 ||
		shown.words.length === 0
	) {
		return null;
	}
	return (
		<Section
			title={ __( 'Translations', 'orillacart' ) }
			description={ __(
				'The words the extension shows people, from its declarations and its __() calls, in the site’s other languages. A word left empty shows the shop’s own translation of it, or the words as written.',
				'orillacart'
			) }
		>
			<WordsForm
				shown={ shown }
				save={ ( sent ) => saveTranslations( extension.id, sent ) }
				onSaved={ ( answer ) => remember( key, answer ) }
				onError={ onError }
				note={ ( word ) => (
					<>
						{ word.context !== '' && (
							<span className="oc-muted">
								{ ' ' }
								({ word.context })
							</span>
						) }
						<p className="oc-muted">{ word.where.join( '; ' ) }</p>
					</>
				) }
			/>
		</Section>
	);
}

const LOG_TONES: Record< ExtensionRun[ 'log' ][ number ][ 'level' ], Tone > = {
	info: 'neutral',
	warn: 'warning',
	error: 'danger',
};

const OUTCOME_TONES: Record< ExtensionRun[ 'outcome' ], Tone > = {
	ok: 'success',
	refused: 'info',
	unavailable: 'warning',
	error: 'danger',
	stopped: 'danger',
	browser: 'warning',
};

/**
 * The latest runs of the extension's handlers and console functions.
 *
 * @param props
 * @param props.extension The extension.
 */
function Runs( { extension }: { extension: Extension } ) {
	const read = useServer( extensionKeys.runs( extension.id ), () =>
		fetchRuns( extension.id )
	);
	// A failure shows none.
	const runs = read.error !== null ? [] : ( read.data?.runs ?? null );
	const load = read.reload;
	return (
		<Section
			title={ __( 'Recent runs', 'orillacart' ) }
			description={ __(
				'What the extension ran lately, how each run ended and the budget it used. Kept for as long as the shop keeps its history.',
				'orillacart'
			) }
			action={
				<Button variant="tertiary" onClick={ load }>
					{ __( 'Refresh', 'orillacart' ) }
				</Button>
			}
		>
			<DataTable
				columns={ [
					{
						id: 'at',
						label: __( 'When', 'orillacart' ),
						nowrap: true,
						render: ( r: ExtensionRun ) =>
							new Date( r.at ).toLocaleString(),
					},
					{
						id: 'what',
						label: __( 'What ran', 'orillacart' ),
						render: ( r: ExtensionRun ) => <code>{ r.what }</code>,
					},
					{
						id: 'outcome',
						label: __( 'Outcome', 'orillacart' ),
						render: ( r: ExtensionRun ) => (
							<>
								<Badge tone={ OUTCOME_TONES[ r.outcome ] }>
									{ r.outcome }
								</Badge>
								{ r.message && (
									<span className="oc-muted">
										{ ' ' + r.message }
									</span>
								) }
								{ ( r.log ?? [] ).map( ( line, index ) => (
									<div key={ index } className="oc-muted">
										<Badge tone={ LOG_TONES[ line.level ] }>
											{ line.level }
										</Badge>{ ' ' }
										{ line.message }
									</div>
								) ) }
							</>
						),
					},
					{
						id: 'used',
						label: __( 'Used', 'orillacart' ),
						nowrap: true,
						align: 'end',
						render: ( r: ExtensionRun ) =>
							sprintf(
								/* translators: 1: steps, 2: calls, 3: seconds */
								__(
									'%1$d steps, %2$d calls, %3$s s',
									'orillacart'
								),
								r.used.steps ?? 0,
								r.used.calls ?? 0,
								String( r.used.seconds ?? 0 )
							),
					},
				] }
				rows={ runs ?? [] }
				rowKey={ ( r ) => r.at + r.what }
				loading={ runs === null }
				empty={ __( 'Nothing has run yet.', 'orillacart' ) }
			/>
		</Section>
	);
}

const SOURCES: Record< RecordingSummary[ 'source' ], string > = {
	test: __( 'Test', 'orillacart' ),
	console: __( 'Console', 'orillacart' ),
	live: __( 'Live', 'orillacart' ),
};

/**
 * The recordings kept of the extension's runs for the debugger (design 71), each to open or delete, and the form
 * that records its next real runs live.
 *
 * @param props
 * @param props.extension The extension.
 * @param props.recorded  Counts the recordings made on this screen: a change reads the list again.
 * @param props.onOpen    Opens a recording in the debugger.
 * @param props.onError   Takes a message when a request fails.
 */
function Recordings( {
	extension,
	recorded,
	onOpen,
	onError,
}: {
	extension: Extension;
	recorded: number;
	onOpen: ( recording: Recording ) => void;
	onError: ( message: string ) => void;
} ) {
	const key = extensionKeys.recordings( extension.id );
	const listed = [ ...key, recorded ];
	const read = useServer( listed, () => fetchRecordings( extension.id ), {
		onError: ( e ) => onError( errorMessage( e ) ),
	} );
	const recordings =
		read.error !== null ? [] : ( read.data?.recordings ?? null );
	const capture: Capture | null = read.data?.capture ?? null;
	const [ what, setWhat ] = useState( '' );
	const [ runs, setRuns ] = useState( '5' );
	const [ minutes, setMinutes ] = useState( '15' );
	const [ busy, setBusy ] = useState( false );
	const [ opening, setOpening ] = useState< number | null >( null );

	const load = () => void reload( key );
	type Listed = Awaited< ReturnType< typeof fetchRecordings > >;
	// The list as the server now has it, after a change it answered.
	const change = ( next: ( answer: Listed ) => Listed ) =>
		remember< Listed >( listed, ( answer ) => answer && next( answer ) );

	const open = ( id: number ) => {
		setOpening( id );
		fetchRecording( extension.id, id )
			.then( onOpen )
			.catch( ( e ) => onError( errorMessage( e ) ) )
			.finally( () => setOpening( null ) );
	};
	const remove = ( id: number ) => {
		setBusy( true );
		deleteRecording( extension.id, id )
			.then( () => {
				change( ( answer ) => ( {
					...answer,
					recordings: answer.recordings.filter(
						( item ) => item.id !== id
					),
				} ) );
				notify( __( 'Recording deleted.', 'orillacart' ) );
			} )
			.catch( ( e ) => onError( errorMessage( e ) ) )
			.finally( () => setBusy( false ) );
	};
	const start = () => {
		setBusy( true );
		startCapture( extension.id, {
			what: what.trim(),
			runs: clamp( runs, 1, 20, 5 ),
			minutes: clamp( minutes, 1, 60, 15 ),
		} )
			.then( ( started ) => {
				change( ( answer ) => ( {
					...answer,
					capture: started.capture,
				} ) );
				notify( __( 'Recording the next runs.', 'orillacart' ) );
			} )
			.catch( ( e ) => onError( errorMessage( e ) ) )
			.finally( () => setBusy( false ) );
	};
	const stop = () => {
		setBusy( true );
		stopCapture( extension.id )
			.then( () => {
				change( ( answer ) => ( { ...answer, capture: null } ) );
				notify( __( 'Live recording stopped.', 'orillacart' ) );
			} )
			.catch( ( e ) => onError( errorMessage( e ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Section
			title={ __( 'Recordings', 'orillacart' ) }
			description={ __(
				'Runs recorded for the debugger: a test or a console run debugged, and the real runs recorded live. Open one to step through it, forwards and backwards. Each is kept 24 hours.',
				'orillacart'
			) }
			action={
				<Button variant="tertiary" onClick={ load }>
					{ __( 'Refresh', 'orillacart' ) }
				</Button>
			}
		>
			<DataTable
				caption={ __( 'Recordings', 'orillacart' ) }
				columns={ [
					{
						id: 'at',
						label: __( 'When', 'orillacart' ),
						nowrap: true,
						render: ( r: RecordingSummary ) =>
							new Date( r.recorded_at ).toLocaleString(),
					},
					{
						id: 'source',
						label: __( 'From', 'orillacart' ),
						render: ( r: RecordingSummary ) => (
							<Badge
								tone={
									r.source === 'live' ? 'warning' : 'neutral'
								}
							>
								{ SOURCES[ r.source ] ?? r.source }
							</Badge>
						),
					},
					{
						id: 'what',
						label: __( 'What ran', 'orillacart' ),
						render: ( r: RecordingSummary ) => (
							<code>{ r.what }</code>
						),
					},
					{
						id: 'outcome',
						label: __( 'Outcome', 'orillacart' ),
						render: ( r: RecordingSummary ) => (
							<>
								<Badge tone={ outcomeTone( r.outcome ) }>
									{ r.outcome }
								</Badge>
								{ r.message && (
									<span className="oc-muted">
										{ ' ' + r.message }
									</span>
								) }
							</>
						),
					},
					{
						id: 'steps',
						label: __( 'Steps', 'orillacart' ),
						align: 'end',
						render: ( r: RecordingSummary ) => r.steps,
					},
					{
						id: 'actions',
						label: '',
						align: 'end',
						nowrap: true,
						render: ( r: RecordingSummary ) => (
							<>
								<Button
									variant="tertiary"
									isBusy={ opening === r.id }
									disabled={ opening !== null }
									label={ sprintf(
										/* translators: %s: what ran, such as "fn total" */
										__(
											'Open the recording of %s in the debugger',
											'orillacart'
										),
										r.what
									) }
									onClick={ () => open( r.id ) }
								>
									{ __( 'Open', 'orillacart' ) }
								</Button>
								<Button
									variant="tertiary"
									isDestructive
									disabled={ busy }
									label={ sprintf(
										/* translators: %s: what ran, such as "fn total" */
										__(
											'Delete the recording of %s',
											'orillacart'
										),
										r.what
									) }
									onClick={ () => remove( r.id ) }
								>
									{ __( 'Delete', 'orillacart' ) }
								</Button>
							</>
						),
					},
				] }
				rows={ recordings ?? [] }
				rowKey={ ( r ) => r.id }
				loading={ recordings === null }
				empty={ __(
					'No recordings. Debug a test or a console run, or record the next real runs below.',
					'orillacart'
				) }
			/>

			<h3>{ __( 'Record the next real runs', 'orillacart' ) }</h3>
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'A live recording holds everything those runs saw, customers’ data among it: names, addresses, orders. Recordings are deleted after 24 hours; delete one sooner once it has served.',
					'orillacart'
				) }
			</Notice>
			{ capture ? (
				<>
					<p>
						{ sprintf(
							/* translators: 1: how many runs are left; 2: what is recorded, such as "on order_paid", or "every handler"; 3: a date and time */
							__(
								'Recording %1$d more runs of %2$s, until %3$s.',
								'orillacart'
							),
							capture.left,
							capture.what
								? capture.what
								: __( 'every handler', 'orillacart' ),
							new Date( capture.until ).toLocaleString()
						) }
					</p>
					<div className="oc-actions">
						<Button
							variant="secondary"
							isDestructive
							onClick={ stop }
							disabled={ busy }
						>
							{ __( 'Stop recording', 'orillacart' ) }
						</Button>
					</div>
				</>
			) : (
				<Row>
					<Field size="m">
						<TextControl
							__next40pxDefaultSize
							label={ __( 'Handlers', 'orillacart' ) }
							help={ __(
								'Only the handlers whose name starts with this, such as on order_paid; every handler when empty.',
								'orillacart'
							) }
							value={ what }
							onChange={ setWhat }
						/>
					</Field>
					<Field size="xs">
						<TextControl
							__next40pxDefaultSize
							type="number"
							min={ 1 }
							max={ 20 }
							label={ __( 'Runs', 'orillacart' ) }
							help={ __( '1 to 20', 'orillacart' ) }
							value={ runs }
							onChange={ setRuns }
						/>
					</Field>
					<Field size="xs">
						<TextControl
							__next40pxDefaultSize
							type="number"
							min={ 1 }
							max={ 60 }
							label={ __( 'Minutes', 'orillacart' ) }
							help={ __( '1 to 60', 'orillacart' ) }
							value={ minutes }
							onChange={ setMinutes }
						/>
					</Field>
					<Field size="xs" className="oc-field--aligned">
						<Button
							variant="secondary"
							onClick={ start }
							isBusy={ busy }
							disabled={ busy }
						>
							{ __( 'Start recording', 'orillacart' ) }
						</Button>
					</Field>
				</Row>
			) }
		</Section>
	);
}

/**
 * A number typed in a field, kept within bounds; the fallback when it is no number.
 *
 * @param value    What was typed.
 * @param min      The least.
 * @param max      The most.
 * @param fallback When it is no number.
 */
function clamp( value: string, min: number, max: number, fallback: number ) {
	const number = Math.round( Number( value ) );
	if ( value.trim() === '' || ! Number.isFinite( number ) ) {
		return fallback;
	}
	return Math.max( min, Math.min( max, number ) );
}

function slugOf( name: string ): string {
	return name
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^[^a-z]+|_+$/g, '' )
		.slice( 0, 40 );
}

function download(
	filename: string,
	content: string | Uint8Array< ArrayBuffer >,
	type = 'application/json'
) {
	const url = URL.createObjectURL( new Blob( [ content ], { type } ) );
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = filename;
	link.click();
	URL.revokeObjectURL( url );
}
