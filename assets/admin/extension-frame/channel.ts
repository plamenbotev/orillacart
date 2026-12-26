/**
 * The shop's end of the wire to an extension's frame (design 83), the same in the admin and on the storefront. Only
 * the page the frame was given is answered: it says hello with a key put in that page and a channel of its own,
 * through which alone it is answered. A page the frame moves itself to has no key, and the channel closes with the
 * page that opened it. What a call may do is each side's to say (host.ts, shop.ts).
 */
import { LARGEST_CALL, within } from './bounds';
import { placing } from './embeds';
import {
	FROM_FRAME,
	FROM_HOST,
	KEY_META,
	type ApiResult,
	type FrameMessage,
	type FromPage,
	type HostMessage,
	type Failed,
	type Seen,
} from './protocol';

const METHODS = [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ] as const;
type Method = ( typeof METHODS )[ number ];
/** Taller than this and the frame scrolls the page instead. */
const TALLEST = 20000;

/** A frame, and what answers its page's calls: a call it throws on is refused with the error's words. */
export type Framed = {
	element: HTMLIFrameElement;
	/** The frame's page, which it is given here with its key: the frame is printed empty (PLAN 972). */
	page: string;
	answer: ( message: FrameMessage ) => Promise< unknown >;
	/** What the frame is told of the page it is in as it says hello. */
	greet?: () => FromPage;
	/** Called once the frame said hello. */
	greeted?: () => void;
	/** Called when the frame says how tall it is. */
	fitted?: () => void;
	/** Hears of a mistake in the extension's script. */
	failed?: ( failed: Failed ) => void;
	/** Called when Escape is pressed in the frame, where the page hears no key. */
	escaped?: () => void;
};

/** The frames answered, each with the key its page was given. */
const frames = new Map< Framed, string >();

/** A key no page can guess: 128 random bits. */
function newKey(): string {
	return Array.from(
		crypto.getRandomValues( new Uint8Array( 16 ) ),
		( byte ) => byte.toString( 16 ).padStart( 2, '0' )
	).join( '' );
}

/** White space and comments, which may stand between the tags a page opens with. */
const GAP = String.raw`(?:\s|<!--[\s\S]*?-->)*`;
/** A tag's attributes as HTML reads them: a value in quotes may hold ">". */
const ATTRIBUTES = String.raw`(?:\s+[^\s"'>/=]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s"'>]+))?)*\s*/?`;
/**
 * What a page opens with before its first content: a doctype, its <html> and its <head>, each when written, with
 * their attributes. The key goes after all of it: after the doctype, or the page is read in quirks mode; after the
 * page's own <head>, or the parser opens one of its own and drops the page's, attributes and all.
 */
const OPENING = new RegExp(
	String.raw`^\uFEFF?${ GAP }(?:<!doctype[^>]*>${ GAP })?(?:<html${ ATTRIBUTES }>${ GAP })?(?:<head${ ATTRIBUTES }>)?`,
	'i'
);

/**
 * The frame's page with its key first in its head, before anything of the page's, whatever the page writes of its
 * own <html> and <head>, or leaves out (PLAN 976).
 *
 * @param html The page.
 * @param key  Its key, which the address its messages go to stands beside: this page's.
 */
export function withKey( html: string, key: string ): string {
	const opening = OPENING.exec( html )?.[ 0 ] ?? '';
	return `${ opening }<meta name="${ KEY_META }" content="${ key } ${ window.location.origin }">${ html.slice(
		opening.length
	) }`;
}

// A query's name as a route reads it: page, filter[status]. Not rest_route, which WordPress reads before the
// path and would send the call, with the manager's sign-in, to any route of the site; not WordPress's own
// (_method, _envelope, _jsonp); and nothing PHP would rename to one of them (a dot or a space becomes _).
const QUERY_NAME = /^[A-Za-z][A-Za-z0-9_-]*(\[[A-Za-z0-9_-]*\])*$/;

/** A part of a route's path as written: letters, digits, the four marks a URL leaves as they are, and escapes. */
const SEGMENT = /^(?:[A-Za-z0-9._~-]|%[0-9A-Fa-f]{2})*$/;

/**
 * Whether a path is one of the extension's routes: /addons/x/<extension>, or under it, with a query of plain names.
 * What is not known to be the extension's is refused: the call is made as the manager who has the screen open.
 *
 * @param extension The extension the frame is.
 * @param path      The path the frame asked for.
 */
export function isOwnRoute( extension: string, path: string ): boolean {
	if ( path.includes( '#' ) ) {
		return false;
	}
	const at = path.indexOf( '?' );
	const route = at === -1 ? path : path.slice( 0, at );
	const own = `/addons/x/${ extension }`;
	if ( route !== own && ! route.startsWith( `${ own }/` ) ) {
		return false;
	}
	for ( const segment of route.slice( own.length ).split( '/' ).slice( 1 ) ) {
		let decoded: string;
		try {
			decoded = decodeURIComponent( segment );
		} catch {
			return false;
		}
		// What a part of a path may be, and nothing else: "&" and "=" would be read as the request's own
		// parameters where the site's REST address is one (index.php?rest_route=…), and name another route.
		if (
			decoded === '.' ||
			decoded.includes( '..' ) ||
			! SEGMENT.test( segment ) ||
			/[\/\\?#%&=;]/.test( decoded ) ||
			[ ...decoded ].some( ( letter ) => letter < ' ' )
		) {
			return false;
		}
	}
	if ( at === -1 ) {
		return true;
	}
	return hasPlainNames( new URLSearchParams( path.slice( at + 1 ) ) );
}

const hasPlainNames = ( query: URLSearchParams ): boolean =>
	[ ...query.keys() ].every(
		( name ) =>
			QUERY_NAME.test( name ) &&
			! name.toLowerCase().startsWith( 'rest_route' )
	);

/**
 * An address of this site as a page the browser may be moved to, written anew; null for what the server could read as
 * something other than the page its path names. A route of the site answers at any page's address with rest_route in
 * its query, and an extension's own route may send whoever opens it to another site, unasked.
 *
 * @param target The address, whose place on the site the caller checks.
 */
export function pageAddress( target: URL ): string | null {
	const query = new URLSearchParams( target.search );
	if (
		! [ 'https:', 'http:' ].includes( target.protocol ) ||
		// A slash written as an escape is one to some servers: "/x/..%2fwp-admin/".
		/%(?:2f|5c)/i.test( target.pathname ) ||
		! hasPlainNames( query )
	) {
		return null;
	}
	const asked = query.toString();
	return (
		target.origin +
		target.pathname +
		( asked === '' ? '' : `?${ asked }` ) +
		target.hash
	);
}

/**
 * A call to one of the extension's own routes as the shop sends it: the path as checked, the query made anew. Null
 * for any other.
 *
 * @param extension      The extension the frame is.
 * @param payload        What the frame asked for.
 * @param payload.method
 * @param payload.path
 */
export function ownCall(
	extension: string,
	payload: { method: string; path: string }
): { method: Method; path: string } | null {
	const asked = String( payload.method ).toUpperCase();
	const method = METHODS.find( ( known ) => known === asked );
	const path = String( payload.path );
	if ( ! method || ! isOwnRoute( extension, path ) ) {
		return null;
	}
	const at = path.indexOf( '?' );
	if ( at === -1 ) {
		return { method, path };
	}
	const query = new URLSearchParams( path.slice( at + 1 ) ).toString();
	return {
		method,
		path: path.slice( 0, at ) + ( query === '' ? '' : `?${ query }` ),
	};
}

/**
 * The answer to a call that is not to one of the extension's own routes.
 *
 * @param extension The extension the frame is.
 */
export function notOwn( extension: string ): ApiResult {
	return {
		ok: false,
		status: 403,
		code: 'orillacart_frame_refused',
		message: `A frame calls only its extension's routes (/addons/x/${ extension }/…).`,
		violations: [],
		retryAfter: null,
	};
}

/**
 * The page in a frame inside the frame. A page's policy cannot keep the page itself from moving to another address;
 * that of the page around it can. This one, which holds nothing else and no script, lets no frame in it load
 * another site, whatever moved it there. The page around has it for its own frames too, which adds nothing: it may
 * load none.
 *
 * @param page  The page, with its key.
 * @param title What the frame is called, for who hears the page read.
 */
export function enclosed( page: string, title: string ): string {
	const inner = document.createElement( 'iframe' );
	inner.setAttribute( 'sandbox', 'allow-scripts' );
	inner.setAttribute( 'referrerpolicy', 'no-referrer' );
	inner.setAttribute( 'title', title );
	inner.setAttribute(
		'style',
		'display:block;width:100%;height:100vh;border:0'
	);
	inner.setAttribute( 'srcdoc', page );
	return `<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="frame-src 'none'"><style>html,body{margin:0;padding:0;background:transparent;overflow:hidden}</style></head><body>${ inner.outerHTML }</body></html>`;
}

/** The other sites' frames shown over each. */
const placed = new Map< Framed, ReturnType< typeof placing > >();

/** The channel each frame's page opened with its key: its calls come and its answers go only through it. */
const channels = new Map< Framed, MessagePort >();

/**
 * A page's hello: the key it was given and the channel it opened. The window's messages are only that; a page the
 * frame moves to has no key, and the channel of the page that had it closes with that page, answers still on their
 * way included (PLAN 968, 974).
 *
 * @param event The message.
 */
function receive( event: MessageEvent ): void {
	// The page is in the frame inside the frame (enclosed()), and speaks past the one around it.
	const around = ( event.source as Window | null )?.parent;
	const frame = Array.from( frames.keys() ).find(
		( candidate ) => around && candidate.element.contentWindow === around
	);
	const message = event.data as FrameMessage | null;
	const port = event.ports?.[ 0 ];
	if (
		! frame ||
		! message ||
		message.source !== FROM_FRAME ||
		message.kind !== 'hello' ||
		typeof message.key !== 'string' ||
		message.key !== frames.get( frame ) ||
		! port
	) {
		return;
	}
	// The same page loaded again (it may reload itself) opens a channel anew; the old one is let go.
	channels.get( frame )?.close();
	placed.get( frame )?.clear();
	channels.set( frame, port );
	port.onmessage = ( request: MessageEvent ) =>
		handle( frame, port, request.data as FrameMessage | null );
	tell( frame, frame.greet?.() );
	frame.greeted?.();
}

/**
 * Tells a frame of the page it is in, if it is there to hear.
 *
 * @param frame The frame.
 * @param value What it is told; nothing for a hello alone.
 */
export function tell( frame: Framed, value?: FromPage ): void {
	channels.get( frame )?.postMessage( {
		source: FROM_HOST,
		id: -1,
		ok: true,
		...( value ? { value } : {} ),
	} );
}

/** A script that fails on each move of the pointer says the same each time. */
const MOST_FAILURES = 5;
const failures = new WeakMap< Framed, Set< string > >();

function fail( frame: Framed, payload: Failed ): void {
	const message = String( payload?.message ?? '' ).slice( 0, 500 );
	const place = String( payload?.place ?? '' );
	const said = failures.get( frame ) ?? new Set();
	const failed = `${ place } ${ message }`;
	if ( message && ! said.has( failed ) && said.size < MOST_FAILURES ) {
		failures.set( frame, said.add( failed ) );
		frame.failed?.( { message, place } );
	}
}

/**
 * Where a mistake in an extension's script is told: among the extension's runs.
 *
 * @param extension The extension.
 */
export const failuresOf = ( extension: string ): string =>
	`/addons/extensions/${ encodeURIComponent( extension ) }/frame-errors`;

function handle(
	frame: Framed,
	port: MessagePort,
	message: FrameMessage | null
): void {
	if (
		! message ||
		message.source !== FROM_FRAME ||
		typeof message.id !== 'number' ||
		channels.get( frame ) !== port
	) {
		return;
	}
	if ( message.kind === 'hello' ) {
		return;
	}
	const reply = ( body: Omit< HostMessage, 'source' | 'id' > ): void => {
		port.postMessage( { ...body, source: FROM_HOST, id: message.id } );
	};
	// Before anything reads it: every call after this may write what it was sent as text.
	if ( ! within( message.payload, LARGEST_CALL ) ) {
		reply( {
			ok: false,
			error: `A frame sends lists, plain objects, texts and numbers, at most ${ LARGEST_CALL } characters and parts at once.`,
		} );
		return;
	}
	if ( message.kind === 'height' ) {
		const height = Number( message.payload );
		if ( Number.isFinite( height ) && height > 0 ) {
			frame.element.style.height = `${ Math.min( TALLEST, height ) }px`;
			placed.get( frame )?.fit();
			frame.fitted?.();
		}
		return;
	}
	if ( message.kind === 'escape' ) {
		frame.escaped?.();
		return;
	}
	if ( message.kind === 'embeds' ) {
		placed.get( frame )?.take( message.payload );
		return;
	}
	if ( message.kind === 'failed' ) {
		fail( frame, message.payload );
		return;
	}
	if ( message.kind === 'seen' ) {
		const seen: Seen = {
			top: -frame.element.getBoundingClientRect().top,
			height: window.innerHeight,
		};
		reply( { ok: true, value: seen } );
		return;
	}
	frame.answer( message ).then(
		( value ) => reply( { ok: true, value } ),
		( error: unknown ) =>
			reply( {
				ok: false,
				error: error instanceof Error ? error.message : 'Refused.',
			} )
	);
}

const hosts = ( written = '' ): string[] =>
	written.split( ' ' ).filter( Boolean );

let listening = false;

/**
 * Answers a frame's messages, until it is let go. It is given its page here, with a key of its own which only that
 * page's bridge holds: a page the frame moves to later is not answered. The frame is empty until then, so the
 * page's code runs once (PLAN 972).
 *
 * @param frame The frame, its page, and what answers its calls.
 */
export function attach( frame: Framed ): () => void {
	if ( ! listening ) {
		window.addEventListener( 'message', receive );
		listening = true;
	}
	const key = newKey();
	const page = withKey( frame.page, key );
	placed.get( frame )?.clear();
	placed.set(
		frame,
		placing(
			frame.element,
			hosts( frame.element.dataset.embeds ),
			hosts( frame.element.dataset.embedForms )
		)
	);
	frames.set( frame, key );
	channels.get( frame )?.close();
	channels.delete( frame );
	frame.element.srcdoc = enclosed( page, frame.element.title );
	return () => {
		frames.delete( frame );
		placed.get( frame )?.clear();
		placed.delete( frame );
		channels.get( frame )?.close();
		channels.delete( frame );
	};
}
