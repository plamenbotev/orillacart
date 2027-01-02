/**
 * The first script in an extension's worker (design 83): it gives the extension's scripts a document to draw in, and
 * `orillacart`, their only way out. The worker has no page, no cookies and no network; each call here is a message
 * the frame's window passes on and the shop's page checks and answers.
 *
 *     const result = await orillacart.api( 'POST', '/addons/x/loyalty/points/use', { points: 100 } );
 *     orillacart.notice( result.ok ? 'Used.' : result.message, result.ok ? 'success' : 'error' );
 */
import { Window } from '@remote-dom/polyfill';

import { mirror } from './dom';
import { writing } from './words';
import {
	CHOICE_CHANGED,
	type ApiResult,
	type CartAnswer,
	type CartItem,
	type Choice,
	type MediaItem,
	type Request,
	type ShownCart,
} from './protocol';
import type { FromWorker, LocalRequest, Start, ToWorker } from './wire';

type Waiting = {
	resolve: ( value: unknown ) => void;
	reject: ( error: Error ) => void;
};

/** An element's place and measures, as the page answers them. */
type Measures = Record<
	| 'x'
	| 'y'
	| 'width'
	| 'height'
	| 'scrollWidth'
	| 'scrollHeight'
	| 'scrollLeft'
	| 'scrollTop'
	| 'clientWidth'
	| 'clientHeight',
	number
>;

type Heard = {
	message: MessageEvent;
	error: ErrorEvent;
	unhandledrejection: PromiseRejectionEvent;
};

// Taken before the document takes their names.
const scope = globalThis as unknown as {
	postMessage: ( message: FromWorker, transfer?: Transferable[] ) => void;
	addEventListener: < T extends keyof Heard >(
		type: T,
		listener: ( event: Heard[ T ] ) => void
	) => void;
	setTimeout: (
		work: ( ...given: unknown[] ) => void,
		after?: number,
		...given: unknown[]
	) => unknown;
	requestAnimationFrame?: unknown;
	orillacart?: unknown;
	orillacartStart?: ( begin: Start ) => void;
};
const send = scope.postMessage.bind( scope );
const hear = scope.addEventListener.bind( scope );

function start( begin: Start ): void {
	delete scope.orillacartStart;
	const waiting = new Map< number, Waiting >();
	const page = begin.page && {
		...begin.page,
		// Known when the window hears of it first, right after the scripts ran.
		choice: null as Choice | null,
	};
	let next = 1;
	const own = mirror(
		begin,
		( steps ) => send( { steps } ),
		( id, picture ) => send( { show: id, picture }, [ picture ] )
	);
	// The scripts can be read, whatever they do: said before they run.
	send( { steps: [] } );

	const ask = < T >( request: Request | LocalRequest ): Promise< T > =>
		new Promise< T >( ( resolve, reject ) => {
			const id = next++;
			waiting.set( id, {
				resolve: resolve as ( value: unknown ) => void,
				reject,
			} );
			// What was drawn before the call is on the screen before it is answered.
			own.flush();
			send( { ask: id, request } );
		} );

	hear( 'message', ( event ) => {
		const message = event.data as ToWorker;
		if ( 'happened' in message ) {
			if ( page && message.happened.type === CHOICE_CHANGED ) {
				page.choice = message.happened.fields.choice as Choice | null;
			}
			own.happen( message.happened );
			return;
		}
		if ( 'told' in message ) {
			own.told( message.told );
			return;
		}
		const call = waiting.get( message.answer );
		waiting.delete( message.answer );
		if ( message.ok ) {
			call?.resolve( message.value );
		} else {
			call?.reject( new Error( message.error ) );
		}
	} );

	// Told from here, where the error is known: its window hears only of the library that passed it on.
	const failed = ( reason: unknown ): void => {
		const error = reason instanceof Error ? reason : null;
		send( {
			failed: {
				text: error
					? `${ error.name }: ${ error.message }`
					: String( reason ),
				stack: error?.stack ?? '',
			},
		} );
	};
	hear( 'error', ( { error } ) => {
		// Empty for what the library of the document throws on: it is another site's to this worker.
		if ( error ) {
			failed( error );
		}
	} );
	// What the library caught of a listener it throws again from here, and only here is it known.
	const later = scope.setTimeout.bind( scope );
	scope.setTimeout = ( work, after, ...given ) =>
		later( () => {
			try {
				work( ...given );
			} catch ( error ) {
				failed( error );
				throw error;
			}
		}, after );
	hear( 'unhandledrejection', ( { reason } ) => failed( reason ) );

	const canvases = new WeakMap< object, Promise< OffscreenCanvas > >();

	Window.setGlobalThis( own.window );
	Object.assign( scope, own.listeners );
	// What a library asks to know whether it is in a page.
	Object.defineProperty( scope, Symbol.toStringTag, { value: 'Window' } );
	// An element's own window has all a worker has: the timers, too.
	Object.defineProperty( own.window.document, 'defaultView', {
		value: globalThis,
	} );
	scope.requestAnimationFrame ??= ( callback: ( at: number ) => void ) =>
		setTimeout( () => callback( performance.now() ), 16 );
	scope.orillacart = {
		// One of the extension's own routes: '/addons/x/<extension>/…'. Answers as the storefront's client does.
		api: (
			method: string,
			path: string,
			body?: unknown
		): Promise< ApiResult > =>
			ask( { kind: 'api', payload: { method, path, body } } ),
		// On the storefront: the product or the category the page shows and what is chosen of the product,
		// { product, category, choice }; null in the admin.
		page,
		// The shop's language and the visitor's currency: { language: 'de-DE', currency: 'EUR' }.
		shop: {
			language: begin.shop.language,
			currency: begin.shop.currency,
		},
		...writing( begin.shop ),
		cart: {
			// What the shopper has in it, with needs: { cart: read }.
			show: (): Promise< ShownCart > =>
				ask( { kind: 'cart.show', payload: null } ),
			// Puts a product in the shopper's cart, after something they did in the frame.
			add: ( item: CartItem ): Promise< CartAnswer > =>
				ask( { kind: 'cart.add', payload: item } ),
			// Asks the theme to open its cart drawer: false when it has none.
			open: (): Promise< boolean > =>
				ask( { kind: 'cart.open', payload: null } ),
		},
		// A notice above the screen: tone success, error, warning or info.
		notice: ( text: string, tone = 'success' ): Promise< void > =>
			ask( { kind: 'notice', payload: { text, tone } } ),
		// Opens a screen of the shop in the admin, or on the storefront a page of the site. For an address elsewhere, a mail or a
		// telephone number the visitor is shown it and asked.
		navigate: ( url: string ): Promise< void > =>
			ask( { kind: 'navigate', payload: { url } } ),
		// After a click: puts a text on the visitor's clipboard.
		copy: ( text: string ): Promise< void > =>
			ask( { kind: 'copy', payload: { text } } ),
		// After a click: saves a file on the visitor's device, a text or a Blob by a name like 'dates.ics'.
		save: async ( name: string, content: BlobPart ): Promise< void > => {
			const data = await new Blob( [ content ] ).arrayBuffer();
			await ask( { kind: 'save', payload: { name, data } } );
		},
		// On the storefront, with needs: { browser: keep }: a small value kept in the shopper's browser, whether it is; null
		// forgets it.
		keep: ( name: string, value: unknown ): Promise< boolean > =>
			ask( { kind: 'keep', payload: { name, value } } ),
		// The value kept, or null.
		kept: ( name: string ): Promise< unknown > =>
			ask( { kind: 'kept', payload: { name } } ),
		frames: {
			// Tells the extension's other frames on the page, as 'orillacart:told'; answers how many there are.
			tell: ( data: unknown ): Promise< number > =>
				ask( { kind: 'frames.tell', payload: { data } } ),
		},
		// The media library's picker: what was chosen, none when it was closed.
		media: (
			options: { type?: string; multiple?: boolean } = {}
		): Promise< MediaItem[] > => ask( { kind: 'media', payload: options } ),
		// In a block's editing screen: the block's settings, and setting them.
		block: {
			get: (): Promise< Record< string, unknown > > =>
				ask( { kind: 'block.get', payload: null } ),
			set: ( settings: Record< string, unknown > ): Promise< void > =>
				ask( { kind: 'block.set', payload: settings } ),
		},
		// Where an element is and how large, which only the page knows.
		measure: ( element: unknown ): Promise< Measures > => {
			own.flush();
			return ask( { kind: 'measure', payload: own.idOf( element ) } );
		},
		// A canvas to draw on from here; the same one each time.
		canvas: ( element: object ): Promise< OffscreenCanvas > => {
			own.flush();
			const known =
				canvases.get( element ) ??
				ask< OffscreenCanvas >( {
					kind: 'canvas',
					payload: own.idOf( element ),
				} );
			canvases.set( element, known );
			// Not on the screen yet: it may be asked for again.
			known.catch( () => canvases.delete( element ) );
			return known;
		},
	};

	// After the extension's scripts, which run right after this one: what waits for the page to be ready runs.
	setTimeout( () => {
		const drawnIn = own.window.document as unknown as {
			readyState: string;
			dispatchEvent: ( event: unknown ) => void;
		};
		drawnIn.readyState = 'interactive';
		drawnIn.dispatchEvent(
			new own.window.Event( 'DOMContentLoaded', { bubbles: true } )
		);
		drawnIn.readyState = 'complete';
		own.window.dispatchEvent( new own.window.Event( 'load' ) );
		own.flush();
		send( { ran: true } );
	} );
}

scope.orillacartStart = start;
