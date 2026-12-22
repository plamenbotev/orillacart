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

/**
 * The scripts the page's script put in the frame's page; null when it had none to put.
 *
 * @param from The frame's page.
 */
export function broughtScripts( from: Document ): Script[] | null {
	return JSON.parse( from.getElementById( HELD )?.textContent ?? 'null' ) as
		Script[] | null;
}
