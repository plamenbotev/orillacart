/**
 * The frame's window's side of the drawing (design 83): it takes the steps the extension's worker sends, and makes
 * only what the list allows. The worker is not trusted: each step is checked here, whatever sent it, and one that
 * does not hold is left out, said in the console for who writes the extension.
 */
import {
	attributeOf,
	HTML,
	mayCall,
	mayDraw,
	maySet,
	SVG,
	writtenAs,
} from './allowed';
import { BODY, HEAD, ROOT, type Asked, type Drawn, type Step } from './wire';

/** Data a screen's template carries for its script, and parts to copy: the worker's, and nothing to draw. */
const NOT_DRAWN = [ 'script', 'template', 'noscript' ];

/** More than any screen needs, and few enough for a phone: a script that goes past them is stopped. */
const MOST_PARTS = 50000;
const MOST_STEPS = 100000;
const DEEPEST = 500;
/** Parts looked at in one batch for how deep they are, as they move: all of a full page, twenty times. */
const MOST_LOOKED = 20 * MOST_PARTS;

/** Said of a frame whose script asked for more than a page may hold. */
export class TooMuch extends Error {}

export type Drawing = {
	/** Takes a batch of steps; throws TooMuch when the frame would hold more than it may. */
	take: ( steps: Step[] ) => void;
	/** The part of the page a number stands for. */
	node: ( id: number ) => Node | undefined;
	/** The number of the nearest part around a node that has one; 0 when none has. */
	idOf: ( node: EventTarget | null ) => number;
};

/**
 * Does something an extension's worker asked for, leaving the keyboard where the visitor has it: a part that takes the
 * focus would take what is typed next in the page around the frame, too. While they are not in the frame, nothing in
 * it can be focused for as long as the call takes, whichever way the browser would do it.
 *
 * @param page The frame's page.
 * @param work What is asked.
 */
export function withoutKeyboard< T >( page: Document, work: () => T ): T {
	const root = page.documentElement;
	if ( page.hasFocus() || root.inert ) {
		return work();
	}
	// A modal dialog the visitor left open stands outside what its page being inert reaches: each is made so itself.
	const closed = [
		root,
		...page.querySelectorAll< HTMLElement >( 'dialog[open]' ),
	].filter( ( element ) => ! element.inert );
	closed.forEach( ( element ) => ( element.inert = true ) );
	try {
		return work();
	} finally {
		closed.forEach( ( element ) => ( element.inert = false ) );
	}
}

const called = ( on: Element, name: string, given: unknown[] ): unknown =>
	( on as unknown as Record< string, ( ...args: unknown[] ) => unknown > )[
		name
	]?.( ...given );

/** How far a box has to turn to show a part of it: `before` and `after` are how far the part's ends are from its own. */
const TURNS: Record<
	'start' | 'center' | 'end' | 'nearest',
	( before: number, after: number ) => number
> = {
	start: ( before ) => before,
	center: ( before, after ) => ( before + after ) / 2,
	end: ( _, after ) => after,
	// The least that shows it; none where it is seen, or fills the box.
	nearest: ( before, after ) => {
		if ( before < 0 && after < 0 ) {
			return Math.max( before, after );
		}
		return before > 0 && after > 0 ? Math.min( before, after ) : 0;
	},
};

const turnTo = ( where: unknown, otherwise: keyof typeof TURNS ) =>
	TURNS[
		Object.hasOwn( TURNS, String( where ) )
			? ( where as keyof typeof TURNS )
			: otherwise
	];

/**
 * scrollIntoView() that turns the boxes of the frame and never the page around it.
 *
 * @param on    The element to show.
 * @param given What was passed to scrollIntoView().
 */
function showInFrame( on: Element, given: unknown ): void {
	const asked = ( given && typeof given === 'object' ? given : {} ) as {
		block?: unknown;
		inline?: unknown;
		behavior?: unknown;
	};
	const block = given === false ? 'end' : asked.block;
	const behavior = asked.behavior === 'smooth' ? 'smooth' : 'auto';
	for ( let box = on.parentElement; box; box = box.parentElement ) {
		const part = on.getBoundingClientRect();
		const { left, top } =
			box === box.ownerDocument.documentElement
				? { left: 0, top: 0 }
				: box.getBoundingClientRect();
		const above = part.top - top - box.clientTop;
		const aside = part.left - left - box.clientLeft;
		box.scrollBy( {
			top: turnTo( block, 'start' )(
				above,
				above + part.height - box.clientHeight
			),
			left: turnTo( asked.inline, 'nearest' )(
				aside,
				aside + part.width - box.clientWidth
			),
			behavior,
		} );
	}
}

/**
 * A call the visitor did not just ask for: it does what it does in the frame, and the page around the frame, on the
 * checkout too, stays where they are reading.
 *
 * @param on    The element.
 * @param name  The method, one of the list.
 * @param given What it is passed.
 */
function inPlace( on: Element, name: string, given: unknown[] ): unknown {
	switch ( name ) {
		case 'scrollIntoView':
			return showInFrame( on, given[ 0 ] );
		case 'focus':
			return called( on, name, [ { preventScroll: true } ] );
		// The browser takes the visitor to the field with a mistake: without them it is only checked.
		case 'reportValidity':
			return called( on, 'checkValidity', [] );
		default:
			return called( on, name, given );
	}
}

export function drawing(
	page: Document,
	onListen: ( type: string ) => void,
	onSubmit: ( form: HTMLFormElement, by: number | null ) => void,
	onShop = false,
	onAsk: ( asked: Asked ) => void = () => undefined,
	acted: () => boolean = () => true
): Drawing {
	const nodes = new Map< number, Node >();
	const ids = new WeakMap< Node, number >();
	const refused = new Set< string >();
	/** The parts it made that are still held, each once, and how many. */
	const held = new WeakSet< Node >();
	let parts = 0;
	/** How many parts were looked at to know how deep what moves is, in the steps taken now. */
	let looked = 0;
	// The head holds the shop's own first: the extension's come after.
	const before = page.head.childNodes.length;

	const know = ( id: number, node: Node ): void => {
		nodes.set( id, node );
		ids.set( node, id );
	};
	know( BODY, page.body );
	know( HEAD, page.head );
	know( ROOT, page.documentElement );

	const refuse = ( what: string ): void => {
		if ( ! refused.has( what ) ) {
			refused.add( what );
			// eslint-disable-next-line no-console
			console.warn( `OrillaCart: a frame does not draw ${ what }.` );
		}
	};

	const element = ( id: number ): Element | null => {
		const node = nodes.get( id );
		return node instanceof Element ? node : null;
	};

	const attribute = (
		on: Element,
		name: string,
		value: string | null
	): void => {
		if ( value === null ) {
			on.removeAttribute( writtenAs( on, name ) );
			return;
		}
		const allowed = attributeOf(
			on,
			String( name ),
			String( value ),
			onShop
		);
		if ( allowed ) {
			on.setAttribute( ...allowed );
		} else {
			// What was allowed before does not stay in place of what was asked for.
			on.removeAttribute( writtenAs( on, String( name ) ) );
			refuse(
				`${ on.localName }'s ${ name }="${ value.slice( 0, 100 ) }"`
			);
		}
	};

	const set = ( on: Element, name: string, value: unknown ): void => {
		if ( maySet( on, name, value ) ) {
			( on as unknown as Record< string, unknown > )[ name ] = value;
		} else {
			refuse( `${ on.localName }.${ name }` );
		}
	};

	/**
	 * How many levels a part that moves has of its own.
	 *
	 * @param node The part.
	 */
	const levels = ( node: Node ): number => {
		if ( ++looked > MOST_LOOKED ) {
			throw new TooMuch();
		}
		let most = 0;
		node.childNodes.forEach( ( child ) => {
			most = Math.max( most, 1 + levels( child ) );
		} );
		return most;
	};

	/**
	 * How deep a part stands in what holds it, in the page or not yet.
	 *
	 * @param node The part.
	 */
	const depthOf = ( node: Node ): number => {
		let depth = 0;
		for ( let over = node.parentNode; over; over = over.parentNode ) {
			depth++;
		}
		return depth;
	};

	/**
	 * A node of the page for what was drawn. One that is refused leaves a comment, so the parts after it keep their
	 * places.
	 *
	 * @param drawn What the worker drew.
	 * @param depth How deep it will stand.
	 */
	const make = ( drawn: Drawn, depth: number ): Node => {
		if ( typeof drawn === 'number' ) {
			const known = nodes.get( drawn );
			if ( known && depth + levels( known ) > DEEPEST ) {
				throw new TooMuch();
			}
			return known ?? page.createComment( '' );
		}
		if ( ++parts > MOST_PARTS || depth > DEEPEST ) {
			throw new TooMuch();
		}
		let node: Node;
		if ( 'text' in drawn ) {
			node = page.createTextNode( String( drawn.text ) );
		} else if ( 'comment' in drawn ) {
			node = page.createComment( '' );
		} else {
			const name = String( drawn.name );
			const namespace = drawn.svg === true ? SVG : HTML;
			if ( mayDraw( namespace, name ) ) {
				const made = page.createElementNS( namespace, name );
				for ( const [ key, value ] of drawn.attributes ) {
					attribute( made, key, value );
				}
				for ( const child of drawn.children ) {
					made.appendChild( make( child, depth + 1 ) );
				}
				// Last: a list's value needs its options.
				for ( const [ key, value ] of drawn.values ) {
					set( made, key, value );
				}
				node = made;
			} else {
				if ( ! NOT_DRAWN.includes( name ) ) {
					refuse( `<${ name }>` );
				}
				node = page.createComment( '' );
			}
		}
		// A number the page's own parts have is not given to another.
		if ( drawn.id > ROOT ) {
			know( drawn.id, node );
		}
		held.add( node );
		return node;
	};

	const forget = ( node: Node ): void => {
		if ( held.delete( node ) ) {
			parts--;
		}
		const id = ids.get( node );
		if ( id !== undefined ) {
			nodes.delete( id );
			ids.delete( node );
		}
		node.childNodes.forEach( forget );
	};

	const step = ( asked: Step, removed: Set< Node > ): void => {
		switch ( asked.do ) {
			case 'insert': {
				const into = element( asked.into );
				if ( into && into !== page.documentElement ) {
					const at =
						Number( asked.at ) +
						( into === page.head ? before : 0 );
					into.insertBefore(
						make( asked.node, depthOf( into ) + 1 ),
						into.childNodes[ at ] ?? null
					);
				}
				return;
			}
			case 'remove': {
				const node = nodes.get( asked.id );
				if ( node && asked.id > ROOT ) {
					node.parentNode?.removeChild( node );
					removed.add( node );
				}
				return;
			}
			case 'text': {
				const node = nodes.get( asked.id );
				if ( node instanceof Text ) {
					node.data = String( asked.text );
				}
				return;
			}
			case 'listen':
				onListen( String( asked.to ) );
				return;
			case 'look':
			case 'watch':
			case 'unwatch':
				onAsk( asked );
				return;
			case 'attribute':
			case 'set':
			case 'call':
			case 'submit':
				change( asked );
		}
	};

	// What is asked of an element that is there.
	const change = (
		asked: Extract< Step, { do: 'attribute' | 'set' | 'call' | 'submit' } >
	): void => {
		const on = element( asked.id );
		if ( ! on ) {
			return;
		}
		switch ( asked.do ) {
			case 'attribute':
				attribute( on, asked.name, asked.value );
				return;
			case 'set':
				set( on, asked.name, asked.value );
				return;
			case 'call':
				// Not in the page, a link clicked would be followed: the click passes nothing that stops it (events.ts).
				if ( ! on.isConnected ) {
					return;
				}
				if ( mayCall( on, asked.name ) ) {
					// A modal dialog takes the keyboard whatever is around it: it shows as any other.
					if (
						asked.name === 'showModal' &&
						on instanceof HTMLDialogElement &&
						! page.hasFocus()
					) {
						on.open = true;
						return;
					}
					const answer = withoutKeyboard( page, () =>
						acted()
							? called( on, asked.name, asked.with )
							: inPlace( on, asked.name, asked.with )
					);
					// play() answers later, and is refused before the visitor's first click.
					if ( answer instanceof Promise ) {
						answer.catch( () => undefined );
					}
				} else {
					refuse( `${ on.localName }.${ asked.name }()` );
				}
				return;
			case 'submit':
				if ( on instanceof HTMLFormElement ) {
					onSubmit( on, asked.by );
				}
		}
	};

	return {
		take: ( steps ) => {
			if ( steps.length > MOST_STEPS ) {
				throw new TooMuch();
			}
			const removed = new Set< Node >();
			looked = 0;
			for ( const asked of steps ) {
				try {
					step( asked, removed );
				} catch ( error ) {
					if ( error instanceof TooMuch ) {
						throw error;
					}
					// One step that cannot be taken does not stop the ones after it.
					// eslint-disable-next-line no-console
					console.warn( 'OrillaCart: a step was not drawn.', error );
				}
			}
			for ( const node of removed ) {
				if ( ! node.parentNode ) {
					forget( node );
				}
			}
		},
		node: ( id ) => nodes.get( id ),
		idOf: ( from ) => {
			for (
				let node = from instanceof Node ? from : null;
				node;
				node = node.parentNode
			) {
				const id = ids.get( node );
				if ( id !== undefined ) {
					return id;
				}
			}
			return 0;
		},
	};
}
