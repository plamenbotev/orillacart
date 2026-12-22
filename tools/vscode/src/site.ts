/**
 * The shop over REST, with an API key: the two routes an editor needs (the static check over files sent in the
 * request, and the reference of the site's functions) and the extension routes the pull and push commands use.
 * Node's fetch, so the language server and the client share this file.
 */

import type { Recording } from '../../../assets/admin/extensions/editor/replay';

export interface Finding {
	file: string;
	line: number;
	column: number;
	message: string;
}

export interface ReferenceFunction {
	name: string;
	summary: string;
	arguments: [ number, number | null ];
	needs: string | null;
}

export interface Reference {
	language: string;
	declarations: Record< string, string >;
	functions: ReferenceFunction[];
	filters: string[];
	tests: string[];
	keywords: string[];
	slots: Record< string, string >;
	templates: Record< string, string >;
}

export interface TestResult {
	name: string;
	ok: boolean;
	message: string | null;
	file: string | null;
	line: number | null;
	http: { method: string; url: string; status: number }[];
	/** The run recorded for the debugger: only on the test named in `debug`, and null when the shop kept none. */
	recording?: ( Recording & { id: number | null } ) | null;
}

/** An answer of `POST /addons/extensions/{id}/run`. */
export interface RunAnswer {
	ok: boolean;
	result: unknown;
	failure: string | null;
	stopped: string | null;
	recording: ( Recording & { id?: number | null } ) | null;
}

/** A recording the shop keeps, summed up: from a debugged test, the console or a live capture. */
export interface RecordingSummary {
	id: number;
	source: 'test' | 'console' | 'live';
	what: string;
	outcome: string;
	message: string | null;
	steps: number;
	recorded_at: string;
}

export interface ExtensionFile {
	path: string;
	/** Null in an answer that leaves it out: a save answers with the file saved only. */
	content: string | null;
}

export interface Extension {
	id: string;
	name: string;
	version: string;
	state: string;
	files: ExtensionFile[] | null;
	findings: string[] | null;
}

export class SiteError extends Error {
	constructor(
		message: string,
		public readonly status: number
	) {
		super( message );
	}
}

export class Site {
	constructor(
		private readonly url: string,
		private readonly key: string
	) {}

	get configured(): boolean {
		return this.url !== '' && this.key !== '';
	}

	check(
		files: Record< string, string >,
		id?: string
	): Promise< { findings: Finding[] } > {
		return this.call( 'POST', '/addons/extensions/script-check', {
			files,
			id,
		} );
	}

	/**
	 * Runs an extension's tests over `files`, or over its saved files when null; `debug` names a test to record.
	 */
	test(
		id: string,
		files: Record< string, string > | null,
		debug?: string
	): Promise< { tests: TestResult[] } > {
		return this.call( 'POST', `/addons/extensions/${ id }/test`, {
			...( files === null ? {} : { files } ),
			...( debug === undefined ? {} : { debug } ),
		} );
	}

	/** Runs one of an extension's functions with a recording for the debugger. */
	run( id: string, fn: string, args: unknown[] ): Promise< RunAnswer > {
		return this.call( 'POST', `/addons/extensions/${ id }/run`, {
			function: fn,
			arguments: args,
			debug: true,
		} );
	}

	recordings(
		id: string
	): Promise< { recordings: RecordingSummary[]; capture: unknown } > {
		return this.call( 'GET', `/addons/extensions/${ id }/recordings` );
	}

	recording(
		id: string,
		recording: number
	): Promise< Omit< Recording, 'steps' > & { steps: unknown } > {
		return this.call(
			'GET',
			`/addons/extensions/${ id }/recordings/${ recording }`
		);
	}

	reference(): Promise< Reference > {
		return this.call( 'GET', '/addons/extensions/script-reference' );
	}

	extension( id: string ): Promise< Extension > {
		return this.call( 'GET', `/addons/extensions/${ id }` );
	}

	install(
		id: string,
		name: string,
		files: Record< string, string >
	): Promise< Extension > {
		return this.call( 'POST', '/addons/extensions', { id, name, files } );
	}

	writeFile(
		id: string,
		path: string,
		content: string
	): Promise< Extension > {
		return this.call(
			'PUT',
			`/addons/extensions/${ id }/files/${ encodeURIComponent( path ) }`,
			{ content }
		);
	}

	private async call< T >(
		method: string,
		path: string,
		body?: unknown
	): Promise< T > {
		const base = this.url.replace( /\/+$/, '' );
		const response = await fetch(
			`${ base }/wp-json/orillacart/v1${ path }`,
			{
				method,
				headers: {
					Authorization: `Bearer ${ this.key }`,
					'X-OrillaCart-Key': this.key,
					Accept: 'application/json',
					...( body === undefined
						? {}
						: { 'Content-Type': 'application/json' } ),
				},
				...( body === undefined
					? {}
					: { body: JSON.stringify( body ) } ),
			}
		);
		const text = await response.text();
		let parsed: unknown = null;
		try {
			parsed = text === '' ? null : JSON.parse( text );
		} catch {
			parsed = null;
		}
		if ( ! response.ok ) {
			const message =
				parsed &&
				typeof parsed === 'object' &&
				typeof ( parsed as { message?: unknown } ).message === 'string'
					? ( parsed as { message: string } ).message
					: `${ response.status } from ${ path }`;
			throw new SiteError( message, response.status );
		}
		return parsed as T;
	}
}
