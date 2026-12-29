/**
 * The only script in an extension's frame's window (design 83). It starts the extension's own scripts in a worker,
 * which has no window, no document and no address to move, draws what the worker asks and the list allows, tells it
 * what the visitor does, and passes its calls to the shop's page, which checks and answers them.
 */
import { drawing, TooMuch, type Drawing } from './draw';
import { watching } from './embeds';
import { acts, hearing } from './events';
import { fitting } from './fit';
import { layout } from './layout';
import { preventing } from './prevent';
import {
	CART_CHANGED,
	CHOICE_CHANGED,
	FROM_FRAME,
	FROM_HOST,
	KEY_META,
	THEME_NAMES,
	TOLD,
	type FrameMessage,
	type FromPage,
	type HostMessage,
	type Request,
	type Seen,
	type ShopPage,
} from './protocol';
import { broughtScripts, inOne, lineIn, placeOf, type Script } from './scripts';
import type { ShopSettings } from './words';
import {
	BODY,
	ROOT,
	type Drawn,
	type FromWorker,
	type Happened,
	type LocalRequest,
	type Sight,
	type Size,
	type Start,
	type Step,
	type ToWorker,
} from './wire';

/** What the shop's page puts in the frame's document. */
type Given = {
	screen: string;
	worker: string;
	/** The extension's scripts, where the shop's page does not bring them (scripts.ts). */
	scripts?: Script[];
	/** Said in the screen's place when the shop's page could not bring them. */
	missing?: string;
	/** The shop's page it is on; none in the admin. */
	page?: ShopPage;
	shop: ShopSettings;
	/** Something of the page's stands in its place until its scripts ran (PLAN 1424). */
	waits?: boolean;
	/** Said when the extension's script does not start. */
	broken: string;
	/** Said when it asked for more than a frame may hold, and was stopped. */
	stopped: string;
};

/** The calls the worker may pass to the shop's page. */
const PASSED = [
	'api',
	'notice',
	'navigate',
	'media',
	'cart.add',
	'cart.open',
	'cart.show',
	'keep',
	'kept',
	'copy',
	'save',
	'frames.tell',
	'block.get',
	'block.set',
];

/** Those of them that move the visitor, open something over the page or fill their cart: only after they did something here. */
const AFTER_ACT = [
	'navigate',
	'media',
	'cart.add',
	'cart.open',
	'copy',
	'save',
];

/** Calls on their way at once: past them a call is refused, not kept. */
const MOST_WAITING = 100;

// The frame's key, taken out of the page first, and a channel of this page's own: the shop's page answers only
// through it (PLAN 968, 974). The worker is given neither.
const keyHolder = document.querySelector( `meta[name="${ KEY_META }"]` );
// Beside it, the address of the page the frame is in: its messages go to no other.
const [ key = '', page = '' ] = (
	keyHolder?.getAttribute( 'content' ) ?? ''
).split( ' ' );
keyHolder?.remove();
const given = JSON.parse(
	document.getElementById( 'orillacart-frame' )?.textContent ?? '{}'
) as Given;
const brought = given.scripts ?? broughtScripts( document );
document.body.replaceChildren();

const { port1: port, port2 } = new MessageChannel();
const waiting = new Map< number, ( message: HostMessage ) => void >();
const queued: FrameMessage[] = [];
let ready = false;
let next = 1;

function post( message: FrameMessage ): void {
	if ( ready ) {
		port.postMessage( message );
	} else {
		queued.push( message );
	}
}

/**
 * Takes what the page says of its theme: values as variables of the frame's, set one by one and never as CSS text,
 * and fonts from their bytes.
 *
 * @param told
 * @param told.theme
 * @param told.fonts
 */
function wear( { theme, fonts }: FromPage ): void {
	for ( const name of theme ? THEME_NAMES : [] ) {
		document.documentElement.style.setProperty(
			`--oc-theme-${ name }`,
			String( theme?.[ name ] ?? '' )
		);
	}
	for ( const { family, weight, style, range, data } of fonts ?? [] ) {
		document.fonts.add(
			new FontFace( family, data, { weight, style, unicodeRange: range } )
		);
	}
}

port.onmessage = ( event: MessageEvent ) => {
	const message = event.data as HostMessage;
	if ( message?.source !== FROM_HOST ) {
		return;
	}
	if ( message.id === -1 ) {
		const told = ( message.value ?? {} ) as FromPage;
		wear( told );
		if ( told.cartChanged ) {
			tell( { happened: windowEvent( CART_CHANGED ) } );
		}
		if ( told.said ) {
			tell( { happened: windowEvent( TOLD, told.said ) } );
		}
		if ( told.choice !== undefined ) {
			tell( {
				happened: windowEvent( CHOICE_CHANGED, {
					choice: told.choice,
				} ),
			} );
		}
		ready = true;
		queued.splice( 0 ).forEach( post );
		fit.changed();
		fit.again();
		return;
	}
	waiting.get( message.id )?.( message );
	waiting.delete( message.id );
};
// Past the frame around this one, which has no script (enclosed(), channel.ts), to the shop's page.
window.parent.parent.postMessage(
	{ source: FROM_FRAME, id: 0, kind: 'hello', payload: null, key },
	page,
	[ port2 ]
);

/** Until its scripts ran, a frame with something in its place says no height: it would take the place over empty. */
let held = given.waits === true && brought !== null;
function show(): void {
	if ( held ) {
		held = false;
		fit.again();
	}
}

const fit = fitting( document, window, ( height ) => {
	// Said again once the page listens.
	if ( ready && ! held ) {
		post( { source: FROM_FRAME, id: 0, kind: 'height', payload: height } );
	}
} );
const watched = new ResizeObserver( fit.changed );
watched.observe( document.documentElement );
watched.observe( document.body );
for ( const type of [ 'toggle', 'transitionend', 'animationend', 'load' ] ) {
	document.addEventListener( type, fit.changed, true );
}

/** The dialog over the rest, which stands where the visitor looks and not in the middle of a frame taller than that. */
let dialog: Element | null = null;

function placeDialog(): void {
	const open = document.querySelector( 'dialog:modal' );
	if ( open && open !== dialog ) {
		const mine = next++;
		waiting.set( mine, ( { value } ) => {
			const { top, height } = value as Seen;
			const { style } = document.documentElement;
			style.setProperty( '--oc-screen-top', `${ Number( top ) }px` );
			style.setProperty(
				'--oc-screen-height',
				`${ Number( height ) }px`
			);
			fit.changed();
		} );
		post( { source: FROM_FRAME, id: mine, kind: 'seen', payload: null } );
	}
	dialog = open;
}

const size = (): Size => ( {
	width: window.innerWidth,
	height: window.innerHeight,
	ratio: window.devicePixelRatio,
} );

/**
 * An event of the window's, as the worker hears of it.
 *
 * @param type   The event.
 * @param fields What it says besides.
 */
function windowEvent(
	type: string,
	fields: Happened[ 'fields' ] = {}
): Happened {
	return { type, target: 0, bubbles: false, fields, states: [] };
}

let numbered = ROOT;

/**
 * The screen's HTML as the browser reads it, in a document that runs and loads nothing.
 *
 * @param node A part of it.
 */
function read( node: Node ): Drawn[] {
	if ( node instanceof Text ) {
		return [ { id: ++numbered, text: node.data } ];
	}
	if ( ! ( node instanceof Element ) ) {
		return [];
	}
	return [
		{
			id: ++numbered,
			name: node.localName,
			...( node instanceof SVGElement ? { svg: true } : {} ),
			attributes: Array.from( node.attributes, ( { name, value } ) => [
				name,
				value,
			] ),
			values: [],
			children: Array.from( node.childNodes ).flatMap( read ),
			...( node instanceof HTMLTemplateElement
				? {
						within: Array.from( node.content.childNodes ).flatMap(
							read
						),
					}
				: {} ),
		},
	];
}

/** What is shown for a screen whose scripts did not come: nothing of the extension's starts. */
function absent(): string {
	const line = document.createElement( 'p' );
	line.textContent = given.missing ?? '';
	return line.outerHTML;
}

const written = ( { attributes }: Element ): Array< [ string, string ] > =>
	Array.from( attributes, ( { name, value } ) => [ name, value ] );

/**
 * Draws a batch, and what follows from it.
 *
 * @param steps The batch.
 */
function take( steps: Step[] ): void {
	drawn.take( steps );
	embeds();
	prevented();
	placeDialog();
	fit.changed();
	lies.changed();
}

/**
 * Draws the screen's HTML, before the extension's scripts are there.
 */
function first(): Drawn[] {
	const screen = new DOMParser().parseFromString(
		brought ? given.screen : absent(),
		'text/html'
	);
	const parts = [
		...Array.from( screen.head.childNodes ),
		...Array.from( screen.body.childNodes ),
	].flatMap( read );
	take(
		parts.map( ( node, at ) => ( { do: 'insert', into: BODY, at, node } ) )
	);
	return parts;
}

/**
 * Starts the extension's scripts.
 *
 * @param screen What is drawn.
 */
function start( screen: Drawn[] ): Worker {
	const begin: Start = {
		page: given.page ?? null,
		shop: given.shop,
		screen,
		measured: lies.told( true ),
		root: written( document.documentElement ),
		body: written( document.body ),
		size: { ...size(), features: lies.features() },
	};
	// One worker of the shop's document and then the extension's scripts. The frame's policy lets a page's script
	// come only from the shop's two files, so nothing of an extension's can run in this window.
	const url = URL.createObjectURL(
		new Blob( inOne( given.worker, begin, brought ?? [] ), {
			type: 'text/javascript',
		} )
	);
	return new Worker( url );
}

const embeds = watching( ( payload ) =>
	post( { source: FROM_FRAME, id: 0, kind: 'embeds', payload } )
);
const prevented = preventing( document );
const acted = acts( window );
let begun = false;
/** Whether the worker tells of its mistakes itself: not when the script could not be read at all. */
let tells = false;

let worker: Worker | null = null;
/** What happened before the worker was there to hear it. */
const early: ToWorker[] = [];

function tell( message: ToWorker, transfer: Transferable[] = [] ): void {
	if ( worker ) {
		worker.postMessage( message, transfer );
	} else {
		early.push( message );
	}
}
/** How the parts lie now, before what the worker is told next. */
const tellLayout = (): void => {
	// What it starts with has the first of it.
	const measured = worker && lies.told();
	if ( measured ) {
		tell( { told: { measured } } );
	}
};

const drawn: Drawing = drawing(
	document,
	( type ) => heard.listen( type ),
	( form, by ) => heard.submit( form, by ),
	Boolean( given.page ),
	( asked ) => {
		if ( asked.do === 'look' ) {
			lies.look( asked.id, asked.what, asked.name );
		} else if ( asked.do === 'watch' ) {
			lies.watch( asked );
		} else {
			lies.unwatch( asked.by, asked.id );
		}
	},
	acted
);
const lies = layout(
	document,
	( id ) => drawn.node( id ),
	( node ) => drawn.idOf( node as Node ),
	( brought ?? [] ).map( ( { code } ) => code ).join( '\n' ),
	( measured ) => {
		// Not kept for a worker to come: older than what it starts with, it would undo that.
		if ( worker ) {
			tell( { told: { measured } } );
		}
	},
	( by: number, entries: Sight[] ) => {
		tellLayout();
		tell( { told: { observed: { by, entries } } } );
	},
	( features ) => tell( { told: { features } } )
);
const heard = hearing(
	document,
	() => drawn,
	( happened ) => {
		tellLayout();
		tell( { happened } );
	}
);

// The page around hears no key pressed here: a dialog of its own around the frame would stay open.
window.addEventListener( 'keydown', ( event ) => {
	if (
		event.isTrusted &&
		event.key === 'Escape' &&
		! event.isComposing &&
		! document.querySelector( 'dialog:modal, :popover-open' )
	) {
		post( {
			source: FROM_FRAME,
			id: 0,
			kind: 'escape',
			payload: null,
		} );
	}
} );

window.addEventListener( 'resize', () => {
	fit.resized();
	tellLayout();
	tell( { happened: windowEvent( 'resize', size() ) } );
} );

function local( id: number, request: LocalRequest ): boolean {
	const node = drawn.node( Number( request.payload ) );
	if ( request.kind === 'measure' ) {
		if ( ! ( node instanceof Element ) ) {
			throw new Error( 'The element is not on the screen.' );
		}
		const { x, y, width, height: tall } = node.getBoundingClientRect();
		const { scrollWidth, scrollHeight, scrollLeft, scrollTop } = node;
		const { clientWidth, clientHeight } = node;
		tell( {
			answer: id,
			ok: true,
			value: {
				x,
				y,
				width,
				height: tall,
				scrollWidth,
				scrollHeight,
				scrollLeft,
				scrollTop,
				clientWidth,
				clientHeight,
			},
		} );
		return true;
	}
	if ( request.kind === 'canvas' ) {
		if ( ! ( node instanceof HTMLCanvasElement ) ) {
			throw new Error( 'The canvas is not on the screen.' );
		}
		const canvas = node.transferControlToOffscreen();
		tell( { answer: id, ok: true, value: canvas }, [ canvas ] );
		return true;
	}
	return false;
}

function pass( id: number, request: Request ): void {
	const mine = next++;
	waiting.set( mine, ( message ) =>
		tell(
			message.ok
				? { answer: id, ok: true, value: message.value }
				: {
						answer: id,
						ok: false,
						error: message.error ?? 'Refused.',
					}
		)
	);
	post( { ...request, source: FROM_FRAME, id: mine } );
}

/**
 * A line of the shop's in the frame, in place of what the extension drew.
 *
 * @param text What it says.
 */
function say( text: string ): void {
	const line = document.createElement( 'p' );
	line.textContent = text;
	document.body.replaceChildren( line );
	fit.changed();
	show();
}

/**
 * Tells the page of a mistake in the extension's script, for who writes it.
 *
 * @param text What the browser says of it.
 * @param line The line of the worker's file.
 */
function failed( text: string, line: number ): void {
	post( {
		source: FROM_FRAME,
		id: 0,
		kind: 'failed',
		payload: {
			message: text.slice( 0, 500 ),
			place: placeOf( brought ?? [], line ),
		},
	} );
}

function hearWorker( event: MessageEvent ): void {
	const message = event.data as Partial<
		Extract< FromWorker, { ask: number } > &
			Extract< FromWorker, { steps: unknown } > &
			Extract< FromWorker, { show: number } > &
			Extract< FromWorker, { ran: true } > &
			Extract< FromWorker, { failed: unknown } >
	> | null;
	if ( Array.isArray( message?.steps ) ) {
		begun = true;
		try {
			take( message.steps );
		} catch ( error ) {
			if ( ! ( error instanceof TooMuch ) ) {
				throw error;
			}
			worker?.terminate();
			say( given.stopped );
		}
		return;
	}
	if ( message?.picture instanceof ImageBitmap ) {
		const canvas = drawn.node( Number( message.show ) );
		if ( canvas instanceof HTMLCanvasElement ) {
			canvas
				.getContext( 'bitmaprenderer' )
				?.transferFromImageBitmap( message.picture );
		}
		return;
	}
	if ( message?.failed ) {
		tells = true;
		const { text, stack } = message.failed;
		failed( String( text ), lineIn( brought ?? [], String( stack ) ) );
		return;
	}
	begun = true;
	if ( message?.ran ) {
		show();
		return;
	}
	const { ask, request } = message ?? {};
	if ( typeof ask !== 'number' || ! request ) {
		return;
	}
	try {
		if ( ! local( ask, request as LocalRequest ) ) {
			if ( ! PASSED.includes( request.kind ) ) {
				throw new Error( 'Unknown call.' );
			}
			if ( waiting.size >= MOST_WAITING ) {
				throw new Error(
					'Too many calls are waiting for their answers.'
				);
			}
			if ( AFTER_ACT.includes( request.kind ) && ! acted() ) {
				throw new Error(
					'A frame does this only right after a click or a key in it.'
				);
			}
			pass( ask, {
				kind: request.kind,
				payload: request.payload,
			} as Request );
		}
	} catch ( error ) {
		tell( {
			answer: ask,
			ok: false,
			error: error instanceof Error ? error.message : 'Refused.',
		} );
	}
}

// A script with a mistake in its writing runs nothing at all, the screen's HTML included: say so in its place.
function hearMistake( event: ErrorEvent ): void {
	if ( ! begun ) {
		say( `${ given.broken } ${ event.message ?? '' }` );
		if ( ! tells ) {
			failed( event.message ?? '', event.lineno );
		}
	}
}

const screen = first();
/** The browser may start a frame before the page around it has given it its size: by the next time it paints, it has. */
const IN_A_MOMENT = 100;
const begin = (): void => {
	if ( worker ) {
		return;
	}
	worker = start( screen );
	worker.onmessage = hearWorker;
	worker.onerror = hearMistake;
	early.splice( 0 ).forEach( ( message ) => tell( message ) );
};
requestAnimationFrame( () => setTimeout( begin ) );
// One out of sight is not painted.
setTimeout( begin, IN_A_MOMENT );
