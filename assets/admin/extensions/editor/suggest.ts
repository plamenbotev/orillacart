import type { Reference } from '../api';
import { DECLARATIONS, KEYWORDS, TYPES, type Types } from './ocs';

/**
 * What to offer while writing a script, from the site's reference (host functions with arity, summary and
 * permission; filters; tests; keywords) and the names the buffer declares. Pure: no editor in sight, so the
 * admin's CodeMirror and the VS Code language server share it and the two never disagree.
 */

export interface ReferenceFunction {
	name: string;
	summary: string;
	arguments: [ number, number | null ];
	needs: string | null;
}

export type SuggestionKind =
	| 'filter'
	| 'test'
	| 'namespace'
	| 'function'
	| 'keyword'
	| 'declaration'
	| 'option'
	| 'slot'
	| 'event'
	| 'tag'
	| 'variable'
	| 'own-function';

export interface Suggestion {
	label: string;
	kind: SuggestionKind;
	detail?: string;
	info?: string;
	/** What to insert when it differs from the label (a call's opening paren). */
	insert?: string;
}

export interface Suggestions {
	/** How many characters before the cursor the suggestions replace. */
	replace: number;
	items: Suggestion[];
}

function arity( fn: ReferenceFunction ): string {
	const [ least, most ] = fn.arguments;
	if ( most === null ) {
		return `${ least }+ args`;
	}
	return least === most
		? `${ least } arg${ least === 1 ? '' : 's' }`
		: `${ least }–${ most } args`;
}

/**
 * The names the buffer itself declares, by a scan good enough for completion.
 *
 * @param text The whole buffer.
 */
export function localNames( text: string ): {
	variables: string[];
	functions: string[];
	objects: string[];
} {
	const variables = new Set< string >();
	const functions = new Set< string >();
	const objects = new Set< string >();
	for ( const m of text.matchAll( /\blet\s+([A-Za-z_][A-Za-z0-9_]*)/g ) ) {
		variables.add( m[ 1 ] ?? '' );
	}
	for ( const m of text.matchAll(
		/\bfor\s+([A-Za-z_][A-Za-z0-9_]*)(?:\s*,\s*([A-Za-z_][A-Za-z0-9_]*))?\s+in\b/g
	) ) {
		variables.add( m[ 1 ] ?? '' );
		if ( m[ 2 ] ) {
			variables.add( m[ 2 ] );
		}
	}
	for ( const m of text.matchAll(
		/\bfn\b\s*([A-Za-z_][A-Za-z0-9_]*)?\s*\(([^)]*)\)/g
	) ) {
		if ( m[ 1 ] ) {
			functions.add( m[ 1 ] );
		}
		for ( const param of ( m[ 2 ] ?? '' ).split( ',' ) ) {
			const name = param.trim();
			if ( /^[A-Za-z_][A-Za-z0-9_]*$/.test( name ) ) {
				variables.add( name );
			}
		}
	}
	for ( const m of text.matchAll( /\bcatch\s+([A-Za-z_][A-Za-z0-9_]*)/g ) ) {
		variables.add( m[ 1 ] ?? '' );
	}
	for ( const m of text.matchAll( /\bobject\s+"([a-z][a-z0-9_]*)"/g ) ) {
		objects.add( m[ 1 ] ?? '' );
	}
	variables.delete( '' );
	objects.delete( '' );
	return {
		variables: [ ...variables ],
		functions: [ ...functions ],
		objects: [ ...objects ],
	};
}

/**
 * The functions of the reference with `*` replaced by each object kind the buffer declares.
 *
 * @param functions The reference's functions.
 * @param objects   The object kinds the buffer declares.
 */
export function expand(
	functions: ReferenceFunction[],
	objects: string[]
): ReferenceFunction[] {
	const out: ReferenceFunction[] = [];
	for ( const fn of functions ) {
		if ( ! fn.name.includes( '*' ) ) {
			out.push( fn );
			continue;
		}
		for ( const kind of objects ) {
			out.push( { ...fn, name: fn.name.replace( '*', kind ) } );
		}
	}
	return out;
}

/**
 * What a declaration is and how it is written, as the site's reference says it.
 *
 * @param reference The site's reference.
 * @param kind      The declaration's kind.
 */
function declared(
	reference: Reference,
	kind: string
): { written: string; what: string } | null {
	if ( ! Object.hasOwn( DECLARATIONS, kind ) ) {
		return null;
	}
	const starts = new RegExp( `(?:^|, )${ kind }(?= |$)` );
	const found = Object.entries( reference.declarations ).find(
		( [ written ] ) => starts.test( written )
	);
	return found ? { written: found[ 0 ], what: found[ 1 ] } : null;
}

const QUOTED = /"""[\s\S]*?"""|"(?:[^"\\\n]|\\.)*"|'[^'\n]*'|#.*/g;

/**
 * The declaration whose own block the cursor is in, where one of its options is written; null anywhere else.
 *
 * @param upTo The buffer up to the word being typed.
 */
function optionsAt(
	upTo: string
): { kind: string; functionsOnly: boolean } | null {
	const key = /[{,;\n]\s*(fn\s+)?$/.exec( upTo );
	if ( ! key ) {
		return null;
	}
	const code = upTo.replace( QUOTED, '' );
	const last = [ ...code.matchAll( /^[a-z_]+\b/gm ) ]
		.filter( ( match ) => Object.hasOwn( DECLARATIONS, match[ 0 ] ) )
		.at( -1 );
	if ( ! last ) {
		return null;
	}
	let depth = 0;
	for ( const mark of code.slice( last.index ).match( /[{}()[\]]/g ) ?? [] ) {
		depth += '{(['.includes( mark ) ? 1 : -1;
		if ( depth === 0 ) {
			// The block is closed: what follows is the handler's.
			return null;
		}
	}
	return depth === 1
		? { kind: last[ 0 ], functionsOnly: key[ 1 ] !== undefined }
		: null;
}

const option = (
	label: string,
	insert: string,
	detail: string
): Suggestion => ( { label, kind: 'option', detail, insert } );

/**
 * The blocks open at the end of a script, each by what is written before its brace; null inside a list or a call.
 *
 * @param code The script, without its texts and comments.
 */
function openBlocks( code: string ): { heads: string[]; tail: string } | null {
	const open: { mark: string; head: string }[] = [];
	let from = 0;
	for ( const { 0: mark, index } of code.matchAll( /[{}()[\],;\n]/g ) ) {
		if ( '{(['.includes( mark ) ) {
			open.push( { mark, head: code.slice( from, index ).trim() } );
		} else if ( '})]'.includes( mark ) ) {
			open.pop();
		}
		from = index + 1;
	}
	return open.every( ( { mark } ) => mark === '{' )
		? { heads: open.map( ( { head } ) => head ), tail: code.slice( from ) }
		: null;
}

/**
 * The types that may be declared in the blocks the cursor is in, and the blocks further in than where they are named.
 *
 * @param heads The blocks open there.
 */
function typesAt( heads: string[] ): { types: Types; within: string[] } | null {
	const [ first = '', second = '' ] = heads;
	const kind = /^[a-z_]*/.exec( first )?.[ 0 ] ?? '';
	if ( first === 'settings' ) {
		return { types: TYPES.settings, within: heads.slice( 1 ) };
	}
	const owner = /^fields\s+on\s+([a-z]+)$/.exec( first )?.[ 1 ];
	if ( owner !== undefined && Object.hasOwn( TYPES.fields, owner ) ) {
		return { types: TYPES.fields[ owner ] ?? {}, within: heads.slice( 1 ) };
	}
	const own = Object.hasOwn( DECLARATIONS, kind )
		? DECLARATIONS[ kind ]
		: undefined;
	const within = heads.slice( 2 );
	if ( second === 'settings' && own?.blocks.includes( second ) ) {
		return { types: TYPES.settings, within };
	}
	if ( kind === 'site_block' && /^settings\s*:$/.test( second ) ) {
		return { types: TYPES.block, within };
	}
	return kind === 'object' && /^fields\s*:$/.test( second )
		? { types: TYPES.object, within }
		: null;
}

/**
 * Where settings or fields are declared: their types after a name, and what one may say of itself in its braces.
 * Nothing where the name goes, which is the writer's; null anywhere else.
 *
 * @param upTo     The buffer up to the word being typed.
 * @param typed    The word.
 * @param explicit Whether the writer asked.
 */
function suggestDeclared(
	upTo: string,
	typed: string,
	explicit: boolean
): Suggestions | null {
	const replace = typed.length;
	const line = upTo.slice( upTo.lastIndexOf( '\n' ) + 1 );
	if ( /^fields\s+$/.test( line ) ) {
		return { replace, items: [ { label: 'on', kind: 'keyword' } ] };
	}
	if ( /^fields\s+on\s+$/.test( line ) ) {
		return {
			replace,
			items: Object.keys( TYPES.fields ).map( ( label ) =>
				option( label, `${ label } {`, 'fields' )
			),
		};
	}
	const code = upTo.replace( QUOTED, '' );
	const start = [ ...code.matchAll( /^[a-z_]+\b(?!\s*:)/gm ) ].at(
		-1
	)?.index;
	// A quote left open: the cursor is in a text.
	if ( start === undefined || /["']/.test( code.slice( start ) ) ) {
		return null;
	}
	const open = openBlocks( code.slice( start ) );
	const place = open && typesAt( open.heads );
	if ( ! place ) {
		return null;
	}
	let { types } = place;
	let within = [ ...place.within ];
	// The items of a block's list have fields of their own, none a list.
	while ( /:\s*list$/.test( within[ 0 ] ?? '' ) && within.length > 1 ) {
		if ( ! types.list?.includes( 'fields' ) || within[ 1 ] !== 'fields:' ) {
			return null;
		}
		const { list, ...others } = types;
		types = others;
		within = within.slice( 2 );
	}
	const tail = open.tail.trim();
	if ( within.length === 0 ) {
		if ( tail === '' ) {
			return { replace, items: [] };
		}
		return /^[a-z][a-z0-9_]*\s*:$/.test( tail )
			? {
					replace,
					items: Object.keys( types ).map( ( label ) => ( {
						label,
						kind: 'keyword',
						detail: 'type',
					} ) ),
				}
			: null;
	}
	const type = /:\s*([a-z_]+)$/.exec( within[ 0 ] ?? '' )?.[ 1 ] ?? '';
	if (
		within.length > 1 ||
		tail !== '' ||
		! Object.hasOwn( types, type ) ||
		( typed === '' && ! explicit )
	) {
		return null;
	}
	return {
		replace,
		items: ( types[ type ] ?? [] ).map( ( name ) =>
			option( name, `${ name }: `, type )
		),
	};
}

/** The event an extension that keeps nothing of people answers with a word in place of a handler. */
const ERASED = 'person_erased';

/**
 * What follows `on`: an event, and after it its handler.
 *
 * @param reference The site's reference.
 * @param before    The line up to the cursor.
 */
function suggestEvent(
	reference: Reference,
	before: string
): Suggestions | null {
	const event = /^\s*on\s+([a-z0-9_]*)$/.exec( before );
	if ( event ) {
		return {
			replace: event[ 1 ]?.length ?? 0,
			items: Object.entries( {
				...reference.events,
				...reference.addon_events,
			} ).map( ( [ label, info ] ) => ( {
				label,
				kind: 'event',
				info,
			} ) ),
		};
	}
	const handler = /^\s*on\s+([a-z0-9_]+)\s+([a-z]*)$/.exec( before );
	if ( ! handler ) {
		return null;
	}
	return {
		replace: handler[ 2 ]?.length ?? 0,
		items: [
			...( handler[ 1 ] === ERASED
				? [
						{
							label: 'nothing',
							kind: 'keyword' as const,
							info: 'The extension keeps nothing of people, so there is nothing to forget.',
						},
					]
				: [] ),
			{ label: 'fn(event)', kind: 'keyword', insert: 'fn(event) {' },
		],
	};
}

/**
 * The suggestions at a cursor.
 *
 * @param reference the site's reference
 * @param upTo      the buffer up to the cursor
 * @param text      the whole buffer
 * @param explicit  whether the writer asked (Ctrl+Space) rather than typed
 */
export function suggest(
	reference: Reference,
	upTo: string,
	text: string,
	explicit = false
): Suggestions | null {
	const before = upTo.slice( upTo.lastIndexOf( '\n' ) + 1 );
	const slot = /^\s*slot\s+"([a-z_]*)$/.exec( before );
	if ( slot ) {
		return {
			replace: slot[ 1 ]?.length ?? 0,
			items: Object.entries( reference.slots ).map(
				( [ label, info ] ) => ( { label, kind: 'slot', info } )
			),
		};
	}
	const event = suggestEvent( reference, before );
	if ( event ) {
		return event;
	}
	const filter = /\|\s*([A-Za-z_][A-Za-z0-9_]*)?$/.exec( before );
	if ( filter ) {
		return {
			replace: filter[ 1 ]?.length ?? 0,
			items: reference.filters.map( ( label ) => ( {
				label,
				kind: 'filter',
				detail: 'filter',
			} ) ),
		};
	}
	const test = /\bis\s+(?:not\s+)?([A-Za-z_][A-Za-z0-9_]*)?$/.exec( before );
	if ( test ) {
		return {
			replace: test[ 1 ]?.length ?? 0,
			items: reference.tests.map( ( label ) => ( {
				label,
				kind: 'test',
				detail: 'test',
			} ) ),
		};
	}
	const word = /([A-Za-z_][A-Za-z0-9_.]*)$/.exec( before );
	const typed = word?.[ 1 ] ?? '';
	const written = upTo.slice( 0, upTo.length - typed.length );
	const names = suggestDeclared( written, typed, explicit );
	if ( names ) {
		return names;
	}
	if ( typed === '' && ! explicit ) {
		return null;
	}
	const within = optionsAt( written );
	const own = within ? DECLARATIONS[ within.kind ] : undefined;
	if (
		within &&
		own &&
		own.options.length + own.blocks.length + own.functions.length > 0
	) {
		return {
			replace: typed.length,
			items: [
				...( within.functionsOnly
					? []
					: [
							...own.options.map( ( name ) =>
								option( name, `${ name }: `, within.kind )
							),
							...own.blocks.map( ( name ) =>
								option( name, `${ name } {`, within.kind )
							),
						] ),
				...own.functions.map( ( name ) =>
					option(
						name,
						`${ within.functionsOnly ? '' : 'fn ' }${ name }(`,
						`fn of ${ within.kind }`
					)
				),
			],
		};
	}
	const locals = localNames( text );
	const functions = expand( reference.functions, locals.objects );

	if ( typed.includes( '.' ) ) {
		const prefix = typed.slice( 0, typed.lastIndexOf( '.' ) + 1 );
		const items = new Map< string, Suggestion >();
		for ( const fn of functions ) {
			if ( ! fn.name.startsWith( prefix ) ) {
				continue;
			}
			const rest = fn.name.slice( prefix.length );
			const segment = rest.split( '.' )[ 0 ] ?? rest;
			if ( rest.includes( '.' ) ) {
				items.set( segment, {
					label: prefix + segment,
					kind: 'namespace',
					detail: 'namespace',
				} );
			} else {
				items.set( segment, {
					label: fn.name,
					kind: 'function',
					detail: arity( fn ),
					info:
						fn.summary +
						( fn.needs ? `  [needs ${ fn.needs }]` : '' ),
					insert: fn.name + '(',
				} );
			}
		}
		return { replace: typed.length, items: [ ...items.values() ] };
	}

	const items: Suggestion[] = [];
	if ( before.trim() === typed ) {
		for ( const label of Object.keys( DECLARATIONS ) ) {
			const known = declared( reference, label );
			items.push( {
				label,
				kind: 'declaration',
				detail: 'declaration',
				...( known
					? { info: `${ known.written }\n\n${ known.what }` }
					: {} ),
			} );
		}
	}
	for ( const label of reference.keywords ?? KEYWORDS ) {
		items.push( { label, kind: 'keyword' } );
	}
	// Namespaces come from the reference as it is, so `objects` is offered before any kind is declared.
	const namespaces = new Set< string >();
	for ( const fn of reference.functions ) {
		if ( fn.name.includes( '.' ) ) {
			namespaces.add( fn.name.split( '.' )[ 0 ] ?? fn.name );
		}
	}
	for ( const fn of functions ) {
		if ( ! fn.name.includes( '.' ) ) {
			items.push( {
				label: fn.name,
				kind: 'function',
				detail: arity( fn ),
				info: fn.summary,
				insert: fn.name + '(',
			} );
		}
	}
	for ( const label of namespaces ) {
		items.push( { label, kind: 'namespace', detail: 'namespace' } );
	}
	for ( const label of locals.variables ) {
		items.push( { label, kind: 'variable' } );
	}
	for ( const label of locals.functions ) {
		items.push( {
			label,
			kind: 'own-function',
			detail: 'this extension',
			insert: label + '(',
		} );
	}
	return { replace: typed.length, items };
}

/**
 * The dotted name around an offset in a line, with where it starts and ends.
 *
 * @param line   The line's text.
 * @param offset Where in the line.
 */
function nameAt(
	line: string,
	offset: number
): { name: string; start: number; end: number } | null {
	let start = offset;
	let end = offset;
	while ( start > 0 && /[A-Za-z0-9_.]/.test( line[ start - 1 ] ?? '' ) ) {
		start--;
	}
	while ( end < line.length && /[A-Za-z0-9_.]/.test( line[ end ] ?? '' ) ) {
		end++;
	}
	const name = line.slice( start, end );
	return name === '' ? null : { name, start, end };
}

/**
 * What stands under the pointer: a host function with its arguments and permission, or a declaration as it is
 * written; null for anything else.
 *
 * @param reference The site's reference.
 * @param text      The whole buffer.
 * @param line      The line's text.
 * @param offset    Where in the line.
 */
export function explain(
	reference: Reference,
	text: string,
	line: string,
	offset: number
): { title: string; body: string; start: number; end: number } | null {
	const at = nameAt( line, offset );
	if ( ! at ) {
		return null;
	}
	const { name, start, end } = at;
	const kind =
		line.slice( 0, start ).trim() === ''
			? declared( reference, name )
			: null;
	if ( kind ) {
		return { title: kind.written, body: kind.what, start, end };
	}
	const fn = expand( reference.functions, localNames( text ).objects ).find(
		( one ) => one.name === name
	);
	return fn
		? {
				title: `${ fn.name } · ${ arity( fn ) }${
					fn.needs ? ` · needs ${ fn.needs }` : ''
				}`,
				body: fn.summary,
				start,
				end,
			}
		: null;
}

/**
 * The tags a template may hold, offered after `{{`; null anywhere else in it.
 *
 * @param reference The site's reference.
 * @param before    The line up to the cursor.
 */
export function suggestTag(
	reference: Reference,
	before: string
): Suggestions | null {
	const open = /\{\{[#^>!]?$/.exec( before );
	if ( ! open ) {
		return null;
	}
	return {
		replace: open[ 0 ].length,
		items: Object.entries( reference.templates ).map(
			( [ written, info ] ) => ( {
				label: written,
				kind: 'tag',
				info,
				// The first of the forms it is written in; "…" stands for what goes between.
				insert: ( written.split( ', {{' )[ 0 ] ?? written ).replace(
					'…',
					''
				),
			} )
		),
	};
}
