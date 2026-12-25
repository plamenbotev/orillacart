/**
 * An extension's scripts for its frame on the shop's pages (design 83, PLAN 1291). The page names each by its address
 * and its hash; the page's script fetches them, so the browser keeps them from one page to the next, and gives the
 * frame their text, which its window hands to the worker and never runs. The frame itself connects nowhere.
 */

/** A script the page names: what is fetched is used only when it is exactly what the page's hash says. */
type Named = { name: string; url: string; integrity: string };
export type Script = { name: string; code: string };

/** Where the server leaves room for them in the frame's page, after nothing but the shop's own tags. */
const PLACE = '<!--orillacart-scripts-->';
const HELD = 'orillacart-scripts';
/** A hash the browser checks: it ignores one it cannot read, and would take any script. */
const HASH = /^sha256-[A-Za-z0-9+/]{43}=$/;

/** What was asked for on this page, by hash: two frames of an extension fetch its script once. */
const asked = new Map< string, Promise< string > >();

async function ask( { url, integrity }: Named ): Promise< string > {
	const { href, origin } = new URL( url, window.location.href );
	if ( origin !== window.location.origin || ! HASH.test( integrity ) ) {
		throw new Error( `Not a script of this site: ${ url }` );
	}
	// The server says whether a kept copy is still good: a file it took down is not used again (PLAN 980).
	const answer = await fetch( href, {
		integrity,
		mode: 'same-origin',
		redirect: 'error',
	} );
	if ( ! answer.ok ) {
		throw new Error( `${ answer.status } for ${ url }` );
	}
	return answer.text();
}

/**
 * The frame's page with its scripts in the place kept for them, or with word that they could not be had: a page
 * kept by a cache may name a file the extension no longer has.
 *
 * @param page  The frame's page.
 * @param named The scripts the page names, as the server wrote them; none when the page holds their text.
 */
export async function withScripts(
	page: string,
	named: string | undefined
): Promise< string > {
	if ( named === undefined ) {
		return page;
	}
	let scripts: Script[] | null = null;
	try {
		scripts = await Promise.all(
			( JSON.parse( named ) as Named[] ).map( async ( script ) => {
				const kept = asked.get( script.integrity ) ?? ask( script );
				asked.set( script.integrity, kept );
				return { name: script.name, code: await kept };
			} )
		);
	} catch ( error ) {
		// eslint-disable-next-line no-console
		console.warn(
			"OrillaCart: an extension's script was not loaded.",
			error
		);
	}
	// No "<" in it: nothing of the extension's can end the element it is held in.
	const held = JSON.stringify( scripts ).replace( /</g, '\\u003c' );
	return page.replace(
		PLACE,
		() =>
			`<script type="application/json" id="${ HELD }">${ held }</script>`
	);
}

/** Before the extension's own in the worker's one file: the shop's document, and what it starts with. */
const LINES_BEFORE = 2;

/**
 * The worker's one file: the shop's document and then the extension's scripts.
 *
 * @param document The address of the shop's document.
 * @param begin    What it starts with.
 * @param scripts  The extension's scripts.
 */
export function inOne(
	document: string,
	begin: unknown,
	scripts: Script[]
): string[] {
	return [
		`importScripts(${ JSON.stringify( document ) });\n`,
		`orillacartStart(${ JSON.stringify( begin ) });\n`,
		...scripts.map( ( { code } ) => `${ code }\n;\n` ),
		`//# sourceURL=${ nameOf( scripts ) }\n`,
	];
}

const nameOf = ( scripts: Script[] ): string =>
	scripts.map( ( { name } ) => name.replace( /[^\w./-]/g, '' ) ).join( '+' );

/**
 * The script and its line for a line of that file: "gifts/gift.js:12"; the extension's scripts by name when the line is
 * none of theirs.
 *
 * @param scripts The extension's scripts.
 * @param line    The line.
 */
export function placeOf( scripts: Script[], line: number ): string {
	let first = LINES_BEFORE + 1;
	for ( const script of scripts ) {
		const lines = script.code.split( /\r\n|[\n\r\u2028\u2029]/ ).length;
		if ( line >= first && line < first + lines ) {
			return `${ nameOf( [ script ] ) }:${ line - first + 1 }`;
		}
		first += lines + 1;
	}
	return scripts.length === 1 ? nameOf( scripts ) : '';
}

/**
 * The line of that file an error was made on, of what the browser says of its way there; 0 when it says none.
 *
 * @param scripts The extension's scripts.
 * @param stack   The error's stack.
 */
export function lineIn( scripts: Script[], stack: string ): number {
	const name = nameOf( scripts );
	for ( const step of stack.split( '\n' ) ) {
		const [ , file = '', line ] =
			/([^\s(@]+?):(\d+)(?::\d+)?\)?$/.exec( step ) ?? [];
		// By the name it was given, or, as WebKit has it, by the address it was made at.
		if ( line && ( file === name || file.startsWith( 'blob:' ) ) ) {
			return Number( line );
		}
	}
	return 0;
}

/**
 * The scripts the page's script put in the frame's page; null when it had none to put.
 *
 * @param from The frame's page.
 */
export function broughtScripts( from: Document ): Script[] | null {
	return JSON.parse( from.getElementById( HELD )?.textContent ?? 'null' ) as
		Script[] | null;
}
