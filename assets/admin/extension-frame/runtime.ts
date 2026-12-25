/**
 * The only script in an extension's frame's window (design 83). It starts the extension's own scripts in a worker,
 * which has no window, no document and no address to move, draws what the worker asks and the list allows, tells it
 * what the visitor does, and passes its calls to the shop's page, which checks and answers them.
 */
import { drawing, TooMuch, type Drawing } from './draw';
import { watching } from './embeds';
import { acts, hearing } from './events';
import { fitting } from './fit';
import { preventing } from './prevent';
import {
	CART_CHANGED,
	CHOICE_CHANGED,
	FROM_FRAME,
	FROM_HOST,
	KEY_META,
	THEME_NAMES,
	type FrameMessage,
	type FromPage,
	type HostMessage,
	type Request,
	type Seen,
	type ShopPage,
} from './protocol';
import { broughtScripts, inOne, lineIn, placeOf, type Script } from './scripts';
import type { ShopSettings } from './words';
import type {
	FromWorker,
	Happened,
	LocalRequest,
	Read,
	Size,
	Start,
	ToWorker,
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
	'block.get',
	'block.set',
];

/** Those of them that move the visitor, open something over the page or fill their cart: only after they did something here. */
const AFTER_ACT = [ 'navigate', 'media', 'cart.add', 'cart.open' ];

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

const fit = fitting( document, window, ( height ) => {
	// Said again once the page listens.
	if ( ready ) {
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

/**
 * The screen's HTML as the browser reads it, in a document that runs and loads nothing.
 *
 * @param node A part of it.
 */
function read( node: Node ): Read[] {
	if ( node instanceof Text ) {
		return [ node.data ];
	}
	if ( ! ( node instanceof Element ) ) {
		return [];
	}
	const inside = node instanceof HTMLTemplateElement ? node.content : node;
	return [
		{
			name: node.localName,
			...( node instanceof SVGElement ? { svg: true } : {} ),
			attributes: Array.from( node.attributes, ( { name, value } ) => [
				name,
				value,
			] ),
			children: Array.from( inside.childNodes ).flatMap( read ),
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

function start(): Worker {
	const screen = new DOMParser().parseFromString(
		brought ? given.screen : absent(),
		'text/html'
	);
	const begin: Start = {
		page: given.page ?? null,
		shop: given.shop,
		screen: [
			...Array.from( screen.head.childNodes ),
			...Array.from( screen.body.childNodes ),
		].flatMap( read ),
		root: written( document.documentElement ),
		body: written( document.body ),
		size: size(),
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
const worker = start();
let begun = false;
/** Whether the worker tells of its mistakes itself: not when the script could not be read at all. */
let tells = false;

const tell = ( message: ToWorker, transfer: Transferable[] = [] ): void =>
	worker.postMessage( message, transfer );

const drawn: Drawing = drawing(
	document,
	( type ) => heard.listen( type ),
	( form, by ) => heard.submit( form, by ),
	Boolean( given.page )
);
const heard = hearing(
	document,
	() => drawn,
	( happened ) => tell( { happened } )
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
 * A line of the shop's in the frame.
 *
 * @param text  What it says.
 * @param alone Whether what the extension drew goes.
 */
function say( text: string, alone = true ): void {
	const line = document.createElement( 'p' );
	line.textContent = text;
	if ( alone ) {
		document.body.replaceChildren();
	}
	document.body.appendChild( line );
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

worker.onmessage = ( event: MessageEvent ) => {
	const message = event.data as Partial<
		Extract< FromWorker, { ask: number } > &
			Extract< FromWorker, { steps: unknown } > &
			Extract< FromWorker, { failed: unknown } >
	> | null;
	if ( Array.isArray( message?.steps ) ) {
		begun = true;
		try {
			drawn.take( message.steps );
		} catch ( error ) {
			if ( ! ( error instanceof TooMuch ) ) {
				throw error;
			}
			worker.terminate();
			say( given.stopped );
		}
		embeds();
		prevented();
		placeDialog();
		fit.changed();
		return;
	}
	if ( message?.failed ) {
		tells = true;
		const { text, stack } = message.failed;
		failed( String( text ), lineIn( brought ?? [], String( stack ) ) );
		return;
	}
	begun = true;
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
};

// A script with a mistake in its writing runs nothing at all, the screen's HTML included: say so in its place.
worker.onerror = ( event ) => {
	if ( ! begun ) {
		say( `${ given.broken } ${ event.message ?? '' }`, false );
		if ( ! tells ) {
			failed( event.message ?? '', event.lineno );
		}
	}
};
