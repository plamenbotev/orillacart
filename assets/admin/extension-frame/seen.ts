/**
 * What an extension's scripts ask of the page's layout, answered in its worker (design 83) from what the frame's window
 * told last (layout.ts): sizes, styles, media queries and the observers. A part drawn a moment ago is not known yet:
 * what its own style says of its size stands in, and the observers call once it is.
 */
import type { Window } from '@remote-dom/polyfill';

import { BOX, STYLES } from './layout';
import { matching } from './media';
import {
	BODY,
	ROOT,
	type Box,
	type Measured,
	type Screen,
	type Sight,
	type Step,
} from './wire';

// The library's elements are typed as the browser's; what is added to them here is not.
type Any = any;

export type Seen = {
	measured: ( told: Measured ) => void;
	/** What an observer saw. */
	observed: ( by: number, entries: Sight[] ) => void;
	/** The frame or the visitor's screen is another. */
	turned: ( screen: Partial< Screen > ) => void;
	/** What is observed and on the screen now, for the window to watch: before each batch is sent. */
	watches: () => Step[];
	/** A part is no longer the window's. */
	forget: ( id: number ) => void;
};

const camel = ( name: string ): string =>
	name.replace( /-+([a-z])/g, ( _, letter: string ) => letter.toUpperCase() );
const kebab = ( name: string ): string =>
	name === 'cssFloat'
		? 'float'
		: name.replace( /[A-Z]/g, ( letter ) => `-${ letter.toLowerCase() }` );

const rectangle = (
	x: number,
	y: number,
	width: number,
	height: number
): object => {
	const at = {
		x,
		y,
		width,
		height,
		top: Math.min( y, y + height ),
		right: Math.max( x, x + width ),
		bottom: Math.max( y, y + height ),
		left: Math.min( x, x + width ),
	};
	return Object.defineProperty( at, 'toJSON', {
		value: () => ( { ...at } ),
	} );
};

/** The four sides a short name stands for, as a page writes them back: "4px 8px". */
const SIDES = [ 'top', 'right', 'bottom', 'left' ];
const sidesOf = ( name: string ): string[] | null => {
	if ( name === 'margin' || name === 'padding' ) {
		return SIDES.map( ( side ) => `${ name }-${ side }` );
	}
	return name === 'border-width'
		? SIDES.map( ( side ) => `border-${ side }-width` )
		: null;
};

/**
 * Gives a worker's document what it knows of its layout.
 *
 * @param window         The document's window.
 * @param begin          What the window knew when it started the worker.
 * @param begin.screen
 * @param begin.measured
 * @param idOf           The number of a part the window has.
 * @param nodeOf         The part of a number.
 * @param step           Asks something of the window, with what is drawn.
 * @param wake           Has a batch sent, whatever is in it.
 */
export function seen(
	window: Window,
	begin: { screen: Screen; measured: Measured | null },
	idOf: ( node: unknown ) => number | undefined,
	nodeOf: ( id: number ) => Any,
	step: ( step: Step ) => void,
	wake: () => void
): Seen {
	const page = window.document as Any;
	const element = ( window.Element as Any ).prototype;
	const boxes = new Map< number, Box >();
	const styles = new Map< number, Record< string, string > >();
	const asked = new Set< string >();
	const screen: Screen = { ...begin.screen };

	const look = ( id: number, what: 'box' | 'style', name?: string ): void => {
		const once = `${ id } ${ what } ${ name ?? '' }`;
		if ( ! asked.has( once ) ) {
			asked.add( once );
			step( { do: 'look', id, what, ...( name ? { name } : {} ) } );
		}
	};
	const forget = ( id: number ): void => {
		boxes.delete( id );
		styles.delete( id );
	};
	const measured = ( told: Measured ): void => {
		told.boxes.forEach( ( [ id, box ] ) => boxes.set( id, box ) );
		told.styles.forEach( ( [ id, style ] ) => styles.set( id, style ) );
	};
	if ( begin.measured ) {
		measured( begin.measured );
	}

	/**
	 * What a part says of its own size, until the window says it.
	 *
	 * @param node The part.
	 * @param side Which size.
	 */
	const guessed = ( node: Any, side: 'width' | 'height' ): number =>
		parseFloat(
			/^\d.*px$/.exec( node.style?.[ side ] ?? '' )?.[ 0 ] ?? ''
		) ||
		Number( node.getAttribute?.( side ) ) ||
		0;
	const box = ( node: Any, name: ( typeof BOX )[ number ] ): number => {
		const id = idOf( node );
		const known = id === undefined ? undefined : boxes.get( id );
		if ( known ) {
			return known[ BOX.indexOf( name ) ] ?? 0;
		}
		if ( id !== undefined ) {
			look( id, 'box' );
		} else if ( ! node.isConnected ) {
			return 0;
		}
		if ( /width$/i.test( name ) ) {
			return guessed( node, 'width' );
		}
		return /height$/i.test( name ) ? guessed( node, 'height' ) : 0;
	};
	const rectOf = ( node: Any ): object =>
		rectangle(
			box( node, 'x' ),
			box( node, 'y' ),
			box( node, 'width' ),
			box( node, 'height' )
		);

	element.getBoundingClientRect = function () {
		return rectOf( this );
	};
	element.getClientRects = function () {
		return box( this, 'width' ) || box( this, 'height' )
			? [ rectOf( this ) ]
			: [];
	};
	const read = ( on: object, name: string, get: ( node: Any ) => unknown ) =>
		Object.defineProperty( on, name, {
			configurable: true,
			enumerable: true,
			get() {
				return get( this );
			},
			set: () => undefined,
		} );
	for ( const name of BOX.slice( 4 ) ) {
		if ( ! [ 'offsetParent', 'complete' ].includes( name ) ) {
			read( element, name, ( node ) => Math.round( box( node, name ) ) );
		}
	}
	read( element, 'offsetParent', ( node ) =>
		box( node, 'offsetParent' )
			? nodeOf( box( node, 'offsetParent' ) )
			: null
	);
	read( element, 'complete', ( node ) =>
		node.localName === 'img'
			? ! node.getAttribute( 'src' ) || box( node, 'complete' ) === 1
			: undefined
	);
	element.checkVisibility = function () {
		return (
			this.isConnected &&
			styled( this, 'display' ) !== 'none' &&
			box( this, 'width' ) + box( this, 'height' ) > 0
		);
	};
	const under = ( x: number, y: number ): Any[] =>
		Array.from( page.querySelectorAll( '*' ) as Iterable< Any > )
			.filter( ( node ) => {
				const id = idOf( node );
				const [ left = 0, top = 0, width = 0, height = 0 ] =
					boxes.get( id ?? 0 ) ?? [];
				if ( id !== undefined && ! boxes.has( id ) ) {
					look( id, 'box' );
				}
				return (
					x >= left &&
					y >= top &&
					x < left + width &&
					y < top + height &&
					styled( node, 'pointer-events' ) !== 'none'
				);
			} )
			.reverse();
	page.elementsFromPoint = under;
	page.elementFromPoint = ( x: number, y: number ) =>
		under( x, y )[ 0 ] ?? null;
	page.scrollingElement = page.documentElement;

	/**
	 * One style of a part, by its name in CSS.
	 *
	 * @param node The part.
	 * @param name The style.
	 */
	const styled = ( node: Any, name: string ): string => {
		const sides = sidesOf( name );
		if ( sides ) {
			const four = sides.map( ( side ) => styled( node, side ) );
			while (
				four.length > 1 &&
				four.at( -1 ) ===
					( four.length === 2 ? four[ 0 ] : four.at( -3 ) )
			) {
				four.pop();
			}
			return four.join( ' ' );
		}
		const id = idOf( node );
		const known = id === undefined ? undefined : styles.get( id );
		if ( known && Object.hasOwn( known, name ) ) {
			return known[ name ] ?? '';
		}
		const usual = Object.hasOwn( STYLES, name )
			? STYLES[ name ]
			: undefined;
		if ( known && usual !== undefined ) {
			return usual;
		}
		if ( id === undefined && ! node.isConnected ) {
			return '';
		}
		if ( id !== undefined ) {
			look( id, 'style', usual === undefined ? name : undefined );
		}
		const own: string = node.style?.getPropertyValue( name ) ?? '';
		if ( own ) {
			return own;
		}
		if ( name.startsWith( '--' ) ) {
			// Most stand on the page's root, and what is in it has them from there.
			return styles.get( ROOT )?.[ name ] ?? '';
		}
		if ( name === 'direction' ) {
			return page.documentElement.getAttribute( 'dir' ) || 'ltr';
		}
		return usual ?? '';
	};
	const names = Object.keys( STYLES );
	const computed = ( node: Any, pseudo?: string | null ): object => {
		// What stands before and after a part is not told.
		const of = ( name: string ): string =>
			pseudo ? '' : styled( node, name );
		return new Proxy(
			{},
			{
				has: () => true,
				ownKeys: () => names.map( camel ),
				getOwnPropertyDescriptor: ( _, name ) => ( {
					configurable: true,
					enumerable: true,
					value: of( kebab( String( name ) ) ),
				} ),
				get: ( _, name ) => {
					if ( name === 'getPropertyValue' ) {
						return ( wanted: string ) => of( String( wanted ) );
					}
					if ( name === 'getPropertyPriority' ) {
						return () => '';
					}
					if ( name === 'length' ) {
						return names.length;
					}
					if ( name === Symbol.iterator ) {
						return () => names[ Symbol.iterator ]();
					}
					if ( typeof name !== 'string' ) {
						return undefined;
					}
					return /^\d+$/.test( name )
						? names[ Number( name ) ]
						: of( kebab( name ) );
				},
				set: () => {
					throw new TypeError(
						'What getComputedStyle() answers is read only.'
					);
				},
			}
		);
	};

	/** Each query a script holds, to say when it turns. */
	const queries: Array< { now: () => boolean; was: boolean; target: Any } > =
		[];
	const matchMedia = ( query: string ): Any => {
		const now = (): boolean => matching( String( query ), screen );
		const target = new ( window.EventTarget as Any )();
		let handler: Any = null;
		Object.defineProperties( target, {
			media: { value: String( query ), enumerable: true },
			matches: { get: now, enumerable: true },
			onchange: {
				get: () => handler,
				set: ( value: unknown ) => {
					target.removeEventListener( 'change', handler );
					handler = typeof value === 'function' ? value : null;
					target.addEventListener( 'change', handler );
				},
			},
		} );
		target.addListener = ( listener: Any ) =>
			target.addEventListener( 'change', listener );
		target.removeListener = ( listener: Any ) =>
			target.removeEventListener( 'change', listener );
		const listening = target.addEventListener;
		// Held only once something listens: a script may ask anew each time it draws.
		target.addEventListener = ( ...given: Any[] ) => {
			if ( ! queries.some( ( held ) => held.target === target ) ) {
				queries.push( { now, was: now(), target } );
			}
			listening.apply( target, given );
		};
		return target;
	};

	type Observer = {
		as: 'size' | 'sight';
		options: Record< string, unknown > | undefined;
		/** What it watches, and the number the window was told to watch it by. */
		on: Map< Any, number | null >;
		call: ( entries: Sight[] ) => void;
	};
	const observers = new Map< number, Observer >();
	let next = 1;

	class Observing {
		readonly #by = next++;
		readonly #observer: Observer;
		constructor(
			as: Observer[ 'as' ],
			listener: ( entries: object[], by: object ) => void,
			entry: ( target: Any, sight: Sight ) => object,
			options?: Record< string, unknown >
		) {
			if ( typeof listener !== 'function' ) {
				throw new TypeError( 'An observer needs a function to call.' );
			}
			const on: Observer[ 'on' ] = new Map();
			this.#observer = {
				as,
				options,
				on,
				call: ( entries ) => {
					const targets = new Map(
						Array.from( on, ( [ target, id ] ) => [ id, target ] )
					);
					const made = entries
						.filter( ( { id } ) => targets.has( id ) )
						.map( ( sight ) =>
							entry( targets.get( sight.id ), sight )
						);
					if ( made.length > 0 ) {
						listener.call( this, made, this );
					}
				},
			};
		}
		observe( target: Any ): void {
			if ( ! ( target instanceof ( window.Element as Any ) ) ) {
				throw new TypeError( 'An observer watches an element.' );
			}
			observers.set( this.#by, this.#observer );
			this.#observer.on.set( target, null );
			wake();
		}
		unobserve( target: Any ): void {
			const id = this.#observer.on.get( target );
			this.#observer.on.delete( target );
			if ( typeof id === 'number' ) {
				step( { do: 'unwatch', by: this.#by, id } );
			}
		}
		disconnect(): void {
			this.#observer.on.clear();
			if ( observers.delete( this.#by ) ) {
				step( { do: 'unwatch', by: this.#by, id: null } );
			}
		}
		takeRecords(): object[] {
			return [];
		}
	}
	class ResizeObserver extends Observing {
		constructor( listener: ( entries: object[], by: object ) => void ) {
			super( 'size', listener, ( target, { sizes = [] } ) => {
				const [ inside, outside, points ] = sizes.map(
					( [ inlineSize, blockSize ] ) => [
						{ inlineSize, blockSize },
					]
				);
				const [ width = 0, height = 0 ] = sizes[ 0 ] ?? [];
				return {
					target,
					contentRect: rectangle( 0, 0, width, height ),
					contentBoxSize: inside,
					borderBoxSize: outside,
					devicePixelContentBoxSize: points,
				};
			} );
		}
	}
	class IntersectionObserver extends Observing {
		readonly root: unknown;
		readonly rootMargin: string;
		readonly thresholds: number[];
		constructor(
			listener: ( entries: object[], by: object ) => void,
			options: Any = {}
		) {
			const {
				root = null,
				rootMargin = '0px',
				threshold = 0,
			} = options ?? {};
			const thresholds = [ threshold ].flat().map( Number );
			super(
				'sight',
				listener,
				( target, { boxes: all = [], ratio, seen: is, time } ) => {
					const [ whole, part, around ] = all.map(
						( one ) => one && rectangle( ...one )
					);
					return {
						target,
						boundingClientRect: whole,
						intersectionRect: part,
						rootBounds: around,
						intersectionRatio: ratio,
						isIntersecting: is,
						time,
					};
				},
				{ root, rootMargin, threshold: thresholds }
			);
			this.root = root;
			this.rootMargin = rootMargin;
			this.thresholds = thresholds;
		}
	}

	// A browser reads CSS into one only in a page.
	const Matrix = globalThis.DOMMatrix;
	const DOMMatrix =
		Matrix &&
		class extends Matrix {
			constructor( from?: string | number[] ) {
				const [ , numbers ] =
					/^matrix(?:3d)?\(([^)]*)\)$/.exec(
						String( from ).trim()
					) ?? [];
				super(
					typeof from === 'string'
						? numbers?.split( ',' ).map( Number )
						: from
				);
			}
		};

	const nowhere = (): void => undefined;
	Object.assign( window, {
		getComputedStyle: computed,
		matchMedia,
		ResizeObserver,
		IntersectionObserver,
		...( Matrix ? { DOMMatrix, WebKitCSSMatrix: DOMMatrix } : {} ),
		// A frame is as tall as what it shows: it is the page around it that scrolls.
		scrollX: 0,
		scrollY: 0,
		pageXOffset: 0,
		pageYOffset: 0,
		scroll: nowhere,
		scrollTo: nowhere,
		scrollBy: nowhere,
		screen: {
			width: screen.width,
			height: screen.height,
			availWidth: screen.width,
			availHeight: screen.height,
			colorDepth: 24,
			pixelDepth: 24,
		},
	} );

	return {
		measured,
		forget,
		observed: ( by, entries ) => observers.get( by )?.call( entries ),
		turned: ( now ) => {
			Object.assign( screen, now );
			for ( const held of queries ) {
				const is = held.now();
				if ( is !== held.was ) {
					held.was = is;
					const event = new window.Event( 'change' ) as Any;
					Object.assign( event, {
						matches: is,
						media: held.target.media,
					} );
					held.target.dispatchEvent( event );
				}
			}
		},
		watches: () => {
			const steps: Step[] = [];
			for ( const [ by, { as, options, on } ] of observers ) {
				for ( const [ target, before ] of on ) {
					const id = idOf( target );
					if ( id !== undefined && id !== before ) {
						on.set( target, id );
						steps.push( {
							do: 'watch',
							by,
							id,
							as,
							...( options
								? {
										options: {
											...options,
											root: options.root
												? ( idOf( options.root ) ??
													BODY )
												: null,
										},
									}
								: {} ),
						} );
					}
				}
			}
			return steps;
		},
	};
}
