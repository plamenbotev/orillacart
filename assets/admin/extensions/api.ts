import apiFetch from '@wordpress/api-fetch';

import type { Word, Words, WordTranslations } from '../shared/words';

import type { Recording } from './editor/replay';

const BASE = '/orillacart/v1';

export type ExtensionState = 'draft' | 'enabled' | 'disabled' | 'unapproved';

export interface ExtensionFile {
	path: string;
	/**
	 * Null in an answer that leaves it out (a save answers with the file saved only; a check, a delete or a
	 * settings save with none): as it was when last read. withContents() fills it in where the file is the same.
	 */
	content: string | null;
	updated_at: string;
}

/**
 * The extension as answered, with each file's content left out taken from the copy read before; one that somebody
 * else saved since stays left out, as the old text is not what the shop has.
 *
 * @param next   The extension as answered.
 * @param before The extension as read before, or null.
 */
export function withContents(
	next: Extension,
	before: Extension | null
): Extension {
	if ( next.files === undefined || next.files === null ) {
		return next;
	}
	const known = new Map(
		( before?.id === next.id ? ( before.files ?? [] ) : [] ).map(
			( file ) => [ `${ file.path } ${ file.updated_at }`, file.content ]
		)
	);
	return {
		...next,
		files: next.files.map( ( file ) =>
			file.content === null
				? {
						...file,
						content:
							known.get(
								`${ file.path } ${ file.updated_at }`
							) ?? null,
					}
				: file
		),
	};
}

/** A function that failed: how often (counted once a minute at most) and when. */
export interface Failure {
	/** In the script's words, `on order_paid`; `start` when the extension could not start. */
	what: string;
	times: number;
	first_at: string;
	last_at: string;
}

export interface ExtensionVersion {
	number: number;
	note: string;
	created_at: string;
	checksum: string;
	files: string[];
	current: boolean;
}

export interface ExtensionRun {
	at: string;
	what: string;
	outcome: 'ok' | 'refused' | 'unavailable' | 'error' | 'stopped' | 'browser';
	message: string | null;
	used: Record< string, number >;
	/** What the script logged with log.info, log.warn and log.error. */
	log: { level: 'info' | 'warn' | 'error'; message: string }[];
}

/** A declared setting with its shown value: secrets come as whether one is set. */
export interface ExtensionSetting {
	key: string;
	label: string;
	type: 'text' | 'secret' | 'boolean' | 'number' | 'choice';
	required: boolean;
	help: string;
	choices: Record< string, string >;
	value: string | boolean | null;
	set?: boolean;
}

export interface Extension {
	id: string;
	name: string;
	version: string;
	state: ExtensionState;
	/** The files changed since it was enabled: it runs the old ones until enabled again. */
	stale: boolean;
	granted: string[];
	needs: string[];
	/** What each permission it needs lets it do, in words; null in the list. */
	needs_said?: Record< string, string > | null;
	/** The sites `http` lets it call; null in the list and where the scripts do not compile. */
	hosts?: string[] | null;
	/** The headers of a request it reads besides the usual ones, to check who sent it. */
	headers?: string[] | null;
	/** Which of its functions failed in the last week; why is in its runs. */
	failures: Failure[];
	created_at: string;
	updated_at: string;
	files: ExtensionFile[] | null;
	/** Names the files as they are here: an enable says it was these that were shown. Null in the list. */
	files_digest?: string | null;
	settings: ExtensionSetting[] | null;
	findings: string[] | null;
	/** The routes the scripts declare, when they compile; the editor completes their paths. */
	routes?: ExtensionRoute[] | null;
	/**
	 * After an enable or a disable: its files on the web that could not be made what it serves (PHP may not
	 * write there), so old ones may still be served or new ones missing.
	 */
	files_not_right?: string[] | null;
}

export interface ExtensionRoute {
	method: string;
	path: string;
	who: string;
}

/** A function on a failed run's stack: innermost first. */
export interface StackEntry {
	fn: string;
	file: string;
	line: number;
}

/** A recording as a debugged run answers it (design 71): its id once kept, null when it was not. */
export type DebugRecording = Recording & { id: number | null };

export interface RunResult {
	ok: boolean;
	result: unknown;
	failure: { kind: string; message: string; data: unknown } | null;
	stopped: string | null;
	used: Record< string, number >;
	/** Where it failed, innermost first; empty for a run that did not. */
	stack?: StackEntry[];
	/** The run's recording, when it was debugged. */
	recording?: DebugRecording | null;
}

export interface TestResult {
	name: string;
	ok: boolean;
	message: string | null;
	file: string | null;
	line: number | null;
	http: { method: string; url: string; status: number }[];
	jobs: { name: string; payload: unknown; at: string | null }[];
	used: Record< string, number >;
	effects?: unknown;
	/** Where it failed, innermost first. */
	stack?: StackEntry[];
	/** The test's recording, for the one test debugged. */
	recording?: DebugRecording | null;
}

/** A recording kept for the debugger, as the list shows it. */
export interface RecordingSummary {
	id: number;
	source: 'test' | 'console' | 'live';
	what: string;
	outcome: string;
	message: string | null;
	/** How many steps it holds. */
	steps: number;
	recorded_at: string;
}

/** The live capture armed for an extension: what it records, how many runs are left, until when. */
export interface Capture {
	what: string | null;
	left: number;
	until: string;
}

/** A recording as opened: its summary with the whole run. */
export type KeptRecording = Omit< RecordingSummary, 'steps' > &
	Recording & { id: number };

export interface Reference {
	language: string;
	declarations: Record< string, string >;
	functions: {
		name: string;
		summary: string;
		arguments: [ number, number | null ];
		needs: string | null;
	}[];
	filters: string[];
	tests: string[];
	keywords: string[];
	/** Each of the shop's events, and what it hands `on`. */
	events: Record< string, string >;
	/** Those the shop's add-ons declare. */
	addon_events: Record< string, string >;
	/** Each slot, and what the page passes it. */
	slots: Record< string, string >;
	/** The tags a template may hold, and what each prints. */
	templates: Record< string, string >;
}

export const fetchExtensions = () =>
	apiFetch< { extensions: Extension[] } >( {
		path: `${ BASE }/addons/extensions`,
	} ).then( ( data ) => data.extensions );

/** Whether extensions keep small values in shoppers' browsers: never, once the visitor agreed, or always. */
export type ShopperValues = 'never' | 'agreed' | 'always';

const SHOPPER_VALUES = `${ BASE }/addons/extensions/shopper-values`;

export const fetchShopperValues = () =>
	apiFetch< { keep: ShopperValues } >( { path: SHOPPER_VALUES } );

export const saveShopperValues = ( keep: ShopperValues ) =>
	apiFetch< { keep: ShopperValues } >( {
		path: SHOPPER_VALUES,
		method: 'PUT',
		data: { keep },
	} );

const FAILURE_MAIL = `${ BASE }/addons/extensions/failure-mail`;

export const fetchFailureMail = () =>
	apiFetch< { send: boolean } >( { path: FAILURE_MAIL } );

export const saveFailureMail = ( send: boolean ) =>
	apiFetch< { send: boolean } >( {
		path: FAILURE_MAIL,
		method: 'PUT',
		data: { send },
	} );

export const fetchExtension = ( id: string ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }`,
	} );

export const installExtension = (
	id: string,
	name: string,
	files: Record< string, string > = {}
) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions`,
		method: 'POST',
		data: { id, name, files },
	} );

export const writeFile = ( id: string, path: string, content: string ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/files/${ encodeURIComponent( path ) }`,
		method: 'PUT',
		data: { content },
	} );

/**
 * Makes a new, empty file; a path the extension has already is refused (409 orillacart_extension_file_exists)
 * and its file kept.
 *
 * @param id   The extension's id.
 * @param path The new file's path.
 */
export const createFile = ( id: string, path: string ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/files/${ encodeURIComponent( path ) }`,
		method: 'PUT',
		data: { content: '', new: true },
	} );

/**
 * The keys of the extensions' data in the page's cache (shared/query). What hangs off one extension changes with
 * its files, so its key carries when they were last saved.
 */
export const extensionKeys = {
	shopperValues: [ 'extension-shopper-values' ] as const,
	failureMail: [ 'extension-failure-mail' ] as const,
	all: [ 'extensions' ] as const,
	/**
	 * One extension with its files' contents, as its editor shows it.
	 *
	 * @param id The extension's id.
	 */
	one: ( id: string ) => [ 'extensions', id ] as const,
	/**
	 * The static check of files as typed.
	 *
	 * @param id    The extension's id.
	 * @param files The files by path, as typed.
	 */
	check: ( id: string, files: Record< string, string > ) =>
		[ 'extensions', id, 'check', files ] as const,
	versions: ( id: string, saved: string ) =>
		[ 'extensions', id, 'versions', saved ] as const,
	translations: ( id: string, saved: string ) =>
		[ 'extensions', id, 'translations', saved ] as const,
	runs: ( id: string ) => [ 'extensions', id, 'runs' ] as const,
	recordings: ( id: string ) => [ 'extensions', id, 'recordings' ] as const,
	reference: [ 'script-reference' ] as const,
	views: ( id: string, saved: string ) =>
		[ 'extensions', id, 'views', saved ] as const,
	preview: ( id: string, saved: string, asked: PreviewAsked | undefined ) =>
		[ 'extensions', id, 'preview', saved, asked ?? null ] as const,
	/**
	 * What its tests say of the saved files.
	 *
	 * @param id    The extension's id.
	 * @param saved When the files were last saved.
	 */
	tests: ( id: string, saved: string ) =>
		[ 'extensions', id, 'tests', saved ] as const,
};

/** What an extension may show, by what the shop hands each (the server's Example::VIEWS). */
const GIVEN = {
	site_block: 'settings',
	product_block: 'settings',
	page: 'query',
	admin_page: 'query',
	route: 'query',
	slot: 'arguments',
	email_part: 'arguments',
} as const;
export type ViewKind = keyof typeof GIVEN;

/** The views of an extension and the situations it brings, for its preview. */
export interface PreviewableViews {
	views: { kind: ViewKind; name: string; title: string }[];
	examples: {
		name: string;
		title: string;
		shows: { kind: ViewKind; name: string; given: unknown }[];
	}[];
	version: string;
	/** Whether customers have these files now. */
	live: boolean;
}

export interface PreviewAsked {
	kind: ViewKind;
	name: string;
	example?: string;
	/** Its settings, query or arguments, as the example shows it. */
	given?: unknown;
}

export const fetchViews = ( id: string ) =>
	apiFetch< PreviewableViews >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/views`,
	} );

/**
 * One view of the saved files, drawn on made-up data, with the document of its sandboxed frame.
 *
 * @param id    The extension's id.
 * @param asked The view, and the example it is drawn in.
 */
export const previewPage = ( id: string, asked: PreviewAsked ) =>
	apiFetch< { document: string; view: { html: string; data: unknown } } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/preview-page`,
		method: 'POST',
		data: {
			kind: asked.kind,
			name: asked.name,
			...( asked.example === undefined
				? {}
				: {
						example: asked.example,
						[ GIVEN[ asked.kind ] ]: asked.given,
					} ),
		},
	} );

export const deleteFile = ( id: string, path: string ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/files/${ encodeURIComponent( path ) }`,
		method: 'DELETE',
	} );

export interface Finding {
	file: string;
	line: number;
	column: number;
	message: string;
}

/**
 * The static check over files as they are in the editor, saved nowhere.
 *
 * @param files The files by path.
 * @param id    The extension's id, for the scope of the check.
 */
export const checkFiles = ( files: Record< string, string >, id?: string ) =>
	apiFetch< { findings: Finding[] } >( {
		path: `${ BASE }/addons/extensions/script-check`,
		method: 'POST',
		data: { files, id },
	} );

export const checkExtension = ( id: string ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/check`,
		method: 'POST',
	} );

/**
 * Enables an extension with the files it was shown with: the shop refuses where one changed since.
 *
 * @param shown The extension as it was shown to whoever says yes.
 */
export const enableExtension = ( shown: Extension ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( shown.id ) }/enable`,
		method: 'POST',
		data: { files_digest: shown.files_digest, grant: shown.needs },
	} );

export const disableExtension = ( id: string ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/disable`,
		method: 'POST',
	} );

export const uninstallExtension = ( id: string ) =>
	apiFetch< void >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }`,
		method: 'DELETE',
	} );

export const saveSettings = (
	id: string,
	settings: Record< string, string | boolean >
) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/settings`,
		method: 'PUT',
		data: { settings },
	} );

/**
 * Runs one of the extension's functions from the console.
 *
 * @param id    The extension's id.
 * @param fn    The function's name.
 * @param args  Its arguments.
 * @param debug Whether to record the run for the debugger.
 */
export const runFunction = (
	id: string,
	fn: string,
	args: unknown[],
	debug = false
) =>
	apiFetch< RunResult >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/run`,
		method: 'POST',
		data: debug
			? { function: fn, arguments: args, debug: true }
			: { function: fn, arguments: args },
	} );

/**
 * Runs the extension's own tests, over the files given (the editor's buffers) or the saved ones.
 *
 * @param id    The extension's id.
 * @param files The files by path, in place of the saved ones.
 * @param debug A test's name: that test is recorded for the debugger.
 */
export const runTests = (
	id: string,
	files?: Record< string, string >,
	debug?: string
) =>
	apiFetch< { tests: TestResult[] } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/test`,
		method: 'POST',
		data: {
			...( files ? { files } : {} ),
			...( debug ? { debug } : {} ),
		},
	} );

/**
 * The recordings kept of the extension's runs, newest first, and its live capture, if one is armed.
 *
 * @param id The extension's id.
 */
export const fetchRecordings = ( id: string ) =>
	apiFetch< { recordings: RecordingSummary[]; capture: Capture | null } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/recordings`,
	} );

/**
 * One recording, whole.
 *
 * @param id        The extension's id.
 * @param recording The recording's id.
 */
export const fetchRecording = ( id: string, recording: number ) =>
	apiFetch< KeptRecording >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/recordings/${ recording }`,
	} );

export const deleteRecording = ( id: string, recording: number ) =>
	apiFetch< { deleted: boolean } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/recordings/${ recording }`,
		method: 'DELETE',
	} );

/**
 * Records the extension's next real runs (live): customers' data among what they hold.
 *
 * @param id              The extension's id.
 * @param capture         What to record: the handlers whose name starts with `what`, how many runs, for how long.
 * @param capture.what    The handlers' names start with this; every handler when empty.
 * @param capture.runs    How many runs, 1 to 20.
 * @param capture.minutes For how many minutes at most, 1 to 60.
 */
export const startCapture = (
	id: string,
	capture: { what?: string; runs: number; minutes: number }
) =>
	apiFetch< { capture: Capture | null } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/capture`,
		method: 'POST',
		data: capture.what
			? capture
			: { runs: capture.runs, minutes: capture.minutes },
	} );

export const stopCapture = ( id: string ) =>
	apiFetch< { capture: null } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/capture`,
		method: 'DELETE',
	} );

export const fetchVersions = ( id: string ) =>
	apiFetch< { versions: ExtensionVersion[] } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/versions`,
	} );

export const restoreVersion = ( id: string, number: number ) =>
	apiFetch< Extension >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/versions/${ number }/restore`,
		method: 'POST',
	} );

/** One of the extension's words, with its forms in each other language. */
export interface ExtensionWord extends Word {
	context: string;
	/** Where it stands: `main.ocs, line 12`, `settings: merchant_id, label`. */
	where: string[];
}

export type ExtensionWords = Words< ExtensionWord >;

export const fetchTranslations = ( id: string ) =>
	apiFetch< ExtensionWords >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/translations`,
	} );

/**
 * Saves translations by word key and locale; the words and languages not sent keep theirs.
 *
 * @param id           The extension's id.
 * @param translations The forms by word key, then locale.
 */
export const saveTranslations = (
	id: string,
	translations: WordTranslations
) =>
	apiFetch< ExtensionWords >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/translations`,
		method: 'PUT',
		data: { translations },
	} );

export const fetchRuns = ( id: string ) =>
	apiFetch< { runs: ExtensionRun[] } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/runs`,
	} );

/** The installed extension an import replaces, when the manager chose to, and whether its secrets stay. */
export interface Replacing {
	id: string;
	keepSecrets: boolean;
}

const importPath = ( kind: 'import' | 'upload', replacing?: Replacing ) =>
	replacing
		? `${ BASE }/addons/extensions/${ encodeURIComponent( replacing.id ) }/${ kind }${
				replacing.keepSecrets ? '?keep_secrets=1' : ''
			}`
		: `${ BASE }/addons/extensions/${ encodeURIComponent( kind ) }`;

/**
 * Puts an exported extension in place: a new one, or the installed one the manager chose to replace.
 *
 * @param payload   The exported extension.
 * @param replacing The installed extension it replaces.
 */
export const importExtension = ( payload: unknown, replacing?: Replacing ) =>
	apiFetch< Extension >( {
		path: importPath( 'import', replacing ),
		method: 'POST',
		data: payload as object,
	} );

/**
 * Installs an extension from a zip of its files: a new one, or the installed one the manager chose to replace.
 *
 * @param file      The zip.
 * @param replacing The installed extension it replaces.
 */
export const uploadExtension = ( file: File, replacing?: Replacing ) => {
	const body = new FormData();
	body.append( 'file', file );
	return apiFetch< { extension: Extension; skipped: string[] } >( {
		path: importPath( 'upload', replacing ),
		method: 'POST',
		body,
	} );
};

/**
 * The installed extension an import named without asking to replace it, from the answer that refused it.
 *
 * @param error Whatever the import rejected with.
 */
export const installedExtension = (
	error: unknown
): { id: string; name: string } | null => {
	if ( typeof error !== 'object' || error === null ) {
		return null;
	}
	const { code, data } = error as {
		code?: unknown;
		data?: { extension?: { id?: unknown; name?: unknown } };
	};
	const extension = data?.extension;
	return code === 'orillacart_extension_installed' &&
		typeof extension?.id === 'string' &&
		typeof extension.name === 'string'
		? { id: extension.id, name: extension.name }
		: null;
};

/**
 * The extension as a zip, base64, with its file name.
 *
 * @param id The extension's id.
 */
export const fetchArchive = ( id: string ) =>
	apiFetch< { filename: string; content: string; mime_type: string } >( {
		path: `${ BASE }/addons/extensions/${ encodeURIComponent( id ) }/archive`,
	} );

export const fetchReference = () =>
	apiFetch< Reference >( {
		path: `${ BASE }/addons/extensions/script-reference`,
	} );
