/**
 * Where the parts of a frame are and how they look, as its window tells the worker (design 83): a worker has no
 * layout, and scripts written for a page ask for it and use the answer in the same breath. So the window tells what it
 * drew after each drawing and before each event, and the worker answers from that.
 */
import {
	BODY,
	ROOT,
	type Box,
	type Features,
	type Measured,
	type Sight,
	type Watch,
} from './wire';

/** x, y, width and height on the screen, offsets, the part they are from, borders, insides, and what scrolls. */
export const BOX = [
	'x',
	'y',
	'width',
	'height',
	'offsetLeft',
	'offsetTop',
	'offsetWidth',
	'offsetHeight',
	'offsetParent',
	'clientLeft',
	'clientTop',
	'clientWidth',
	'clientHeight',
	'scrollWidth',
	'scrollHeight',
	'naturalWidth',
	'naturalHeight',
	'complete',
] as const;

/** What the browser says of the visitor's screen, by the names media queries have for it. */
export const FEATURES: Record< string, string[] > = {
	'prefers-color-scheme': [ 'dark', 'light' ],
	'prefers-reduced-motion': [ 'reduce', 'no-preference' ],
	'prefers-contrast': [ 'more', 'less', 'custom', 'no-preference' ],
	'forced-colors': [ 'active', 'none' ],
	hover: [ 'hover', 'none' ],
	'any-hover': [ 'hover', 'none' ],
	pointer: [ 'fine', 'coarse', 'none' ],
	'any-pointer': [ 'fine', 'coarse', 'none' ],
};

/** The styles told of every part measured, and what each is where nothing sets it. */
export const STYLES: Record< string, string > = {
	display: 'block',
	position: 'static',
	visibility: 'visible',
	opacity: '1',
	float: 'none',
	'box-sizing': 'content-box',
	direction: 'ltr',
	'writing-mode': 'horizontal-tb',
	'z-index': 'auto',
	transform: 'none',
	translate: 'none',
	scale: 'none',
	rotate: 'none',
	perspective: 'none',
	filter: 'none',
	'backdrop-filter': 'none',
	contain: 'none',
	'container-type': 'normal',
	'will-change': 'auto',
	overflow: 'visible',
	'overflow-x': 'visible',
	'overflow-y': 'visible',
	top: 'auto',
	right: 'auto',
	bottom: 'auto',
	left: 'auto',
	width: 'auto',
	height: 'auto',
	'min-width': '0px',
	'min-height': '0px',
	'max-width': 'none',
	'max-height': 'none',
	'margin-top': '0px',
	'margin-right': '0px',
	'margin-bottom': '0px',
	'margin-left': '0px',
	'padding-top': '0px',
	'padding-right': '0px',
	'padding-bottom': '0px',
	'padding-left': '0px',
	'border-top-width': '0px',
	'border-right-width': '0px',
	'border-bottom-width': '0px',
	'border-left-width': '0px',
	'font-size': '16px',
	'font-family': '',
	'font-weight': '400',
	'font-style': 'normal',
	'line-height': 'normal',
	color: 'rgb(0, 0, 0)',
	'background-color': 'rgba(0, 0, 0, 0)',
	'text-align': 'start',
	'flex-direction': 'row',
	'column-gap': 'normal',
	'row-gap': 'normal',
	'grid-template-columns': 'none',
	'transition-duration': '0s',
	'transition-delay': '0s',
	'animation-name': 'none',
	'animation-duration': '0s',
	'animation-delay': '0s',
	'pointer-events': 'auto',
	'touch-action': 'auto',
	'user-select': 'auto',
	cursor: 'auto',
};

/** Parts told of without being asked for; one past them is told of once a script asked. */
const FIRST_BOXES = 1000;
const FIRST_STYLES = 200;
/** Names asked for beside STYLES, observers and parts asked for: what one frame may keep the page at. */
const MOST_NAMES = 200;
const MOST_ASKED = 2000;
const MOST_OBSERVERS = 500;

const ASKS_BOX =
	/getBoundingClientRect|getClientRects|(?:offset|client|scroll|natural)(?:Width|Height)|offset(?:Left|Top|Parent)|elements?FromPoint|\.complete\b/;
const ASKS_STYLE = /getComputedStyle/;

export type Layout = {
	/** What the visitor's screen is, for the worker to begin with. */
	features: () => Features;
	/** What changed since it was last told, or the whole of it; null when nothing did or nothing asks. */
	told: ( whole?: boolean ) => Measured | null;
	/** Something may have moved: it is told shortly. */
	changed: () => void;
	look: ( id: number, what: 'box' | 'style', name?: string ) => void;
	watch: ( asked: Watch ) => void;
	unwatch: ( by: number, id: number | null ) => void;
};

/**
 * @param page      The frame's page.
 * @param node      The part of a number.
 * @param idOf      The number of a part.
 * @param code      The extension's scripts: what they name is told from the start.
 * @param tell      Tells the worker what changed.
 * @param tellSeen  Tells it what an observer saw.
 * @param tellMedia Tells it what the visitor changed of the screen.
 */
export function layout(
	page: Document,
	node: ( id: number ) => Node | undefined,
	idOf: ( node: unknown ) => number,
	code: string,
	tell: ( measured: Measured ) => void,
	tellSeen: ( by: number, entries: Sight[] ) => void,
	tellMedia: ( features: Features ) => void
): Layout {
	const view = page.defaultView as Window & typeof globalThis;
	const needs = {
		box: ASKS_BOX.test( code ),
		style: ASKS_STYLE.test( code ),
	};
	const asked = { box: new Set< number >(), style: new Set< number >() };
	const names = new Set(
		Array.from(
			code.matchAll( /['"`](--[\w-]+)['"`]/g ),
			( [ , name = '' ] ) => name
		).slice( 0, MOST_NAMES )
	);
	const last = {
		box: new Map< number, string >(),
		style: new Map< number, string >(),
	};
	const observers = new Map<
		number,
		{
			on: ResizeObserver | IntersectionObserver;
			parts: Map< Element, number >;
		}
	>();

	const features = (): Features =>
		Object.fromEntries(
			Object.entries( FEATURES ).map( ( [ name, values ] ) => [
				name,
				values.find(
					( value ) =>
						view.matchMedia?.( `(${ name }: ${ value })` ).matches
				) ??
					values.at( -1 ) ??
					'',
			] )
		);
	for ( const [ name, values ] of Object.entries( FEATURES ) ) {
		for ( const value of values ) {
			view.matchMedia?.( `(${ name }: ${ value })` ).addEventListener(
				'change',
				( { matches } ) => matches && tellMedia( features() )
			);
		}
	}

	const boxOf = ( part: Element ): Box => {
		const { x, y, width, height } = part.getBoundingClientRect();
		const real = part instanceof view.HTMLElement ? part : null;
		const picture = part instanceof view.HTMLImageElement ? part : null;
		return [
			x,
			y,
			width,
			height,
			real?.offsetLeft ?? 0,
			real?.offsetTop ?? 0,
			real?.offsetWidth ?? 0,
			real?.offsetHeight ?? 0,
			real?.offsetParent ? idOf( real.offsetParent ) : 0,
			part.clientLeft,
			part.clientTop,
			part.clientWidth,
			part.clientHeight,
			part.scrollWidth,
			part.scrollHeight,
			picture?.naturalWidth ?? 0,
			picture?.naturalHeight ?? 0,
			picture?.complete ? 1 : 0,
		];
	};
	const styleOf = ( part: Element, id: number ): Record< string, string > => {
		const style = view.getComputedStyle( part );
		const differs: Record< string, string > = {};
		for ( const [ name, usual ] of Object.entries( STYLES ) ) {
			const value = style.getPropertyValue( name );
			if ( value !== usual ) {
				differs[ name ] = value;
			}
		}
		if ( id <= ROOT || asked.style.has( id ) ) {
			for ( const name of names ) {
				differs[ name ] = style.getPropertyValue( name ).trim();
			}
		}
		return differs;
	};

	/**
	 * The parts told of: the frame's own, the first drawn and those asked for.
	 *
	 * @param first How many of the first.
	 * @param more  Those asked for.
	 */
	const parts = (
		first: number,
		more: Set< number >
	): Map< number, Element > => {
		const found = new Map< number, Element >( [
			[ ROOT, page.documentElement ],
			[ BODY, page.body ],
		] );
		// Live, so what is past the first ones costs nothing.
		const all = page.body.getElementsByTagName( '*' );
		for ( let at = 0; at < Math.min( all.length, first ); at++ ) {
			const part = all[ at ];
			const id = idOf( part );
			if ( part && node( id ) === part ) {
				found.set( id, part );
			}
		}
		for ( const id of more ) {
			const part = node( id );
			if ( part instanceof view.Element && part.isConnected ) {
				found.set( id, part );
			} else {
				more.delete( id );
			}
		}
		return found;
	};
	const since = < T >(
		of: Map< number, Element >,
		before: Map< number, string >,
		read: ( part: Element, id: number ) => T
	): Array< [ number, T ] > => {
		const differs: Array< [ number, T ] > = [];
		for ( const [ id, part ] of of ) {
			const now = read( part, id );
			const text = JSON.stringify( now );
			if ( before.get( id ) !== text ) {
				before.set( id, text );
				differs.push( [ id, now ] );
			}
		}
		for ( const id of before.keys() ) {
			if ( ! of.has( id ) ) {
				before.delete( id );
			}
		}
		return differs;
	};

	const told = ( whole = false ): Measured | null => {
		if ( whole ) {
			last.box.clear();
			last.style.clear();
		}
		if ( ! needs.box && ! needs.style ) {
			return null;
		}
		const boxes = needs.box
			? since( parts( FIRST_BOXES, asked.box ), last.box, boxOf )
			: [];
		const styles = needs.style
			? since( parts( FIRST_STYLES, asked.style ), last.style, styleOf )
			: [];
		return boxes.length + styles.length > 0 ? { boxes, styles } : null;
	};

	let waits = false;
	const changed = (): void => {
		if ( ! waits && ( needs.box || needs.style ) ) {
			waits = true;
			// Not with the next picture: a frame out of sight has none.
			setTimeout( () => {
				waits = false;
				const measured = told();
				if ( measured ) {
					tell( measured );
				}
			} );
		}
	};

	const observer = (
		by: number,
		{ as, options = {} }: Watch
	): ResizeObserver | IntersectionObserver => {
		const numbered = ( part: Element ): number =>
			observers.get( by )?.parts.get( part ) ?? 0;
		if ( as === 'size' ) {
			const pair = ( all: readonly ResizeObserverSize[] ) =>
				[ all[ 0 ]?.inlineSize ?? 0, all[ 0 ]?.blockSize ?? 0 ] as [
					number,
					number,
				];
			return new view.ResizeObserver( ( entries ) =>
				tellSeen(
					by,
					entries.map( ( entry ) => ( {
						id: numbered( entry.target ),
						sizes: [
							pair( entry.contentBoxSize ),
							pair( entry.borderBoxSize ),
							pair(
								entry.devicePixelContentBoxSize ??
									entry.contentBoxSize
							),
						],
					} ) )
				)
			);
		}
		const root = options.root ? node( options.root ) : null;
		const four = ( box: DOMRectReadOnly | null ) =>
			box &&
			( [ box.x, box.y, box.width, box.height ] as [
				number,
				number,
				number,
				number,
			] );
		return new view.IntersectionObserver(
			( entries ) =>
				tellSeen(
					by,
					entries.map( ( entry ) => ( {
						id: numbered( entry.target ),
						boxes: [
							four( entry.boundingClientRect ),
							four( entry.intersectionRect ),
							four( entry.rootBounds ),
						],
						ratio: entry.intersectionRatio,
						seen: entry.isIntersecting,
						time: entry.time,
					} ) )
				),
			{
				root: root instanceof view.Element ? root : null,
				rootMargin: String( options.rootMargin ?? '0px' ),
				threshold: ( options.threshold ?? [ 0 ] )
					.map( Number )
					.slice( 0, 101 ),
			}
		);
	};

	return {
		features,
		told,
		changed,
		look: ( id, what, name ) => {
			needs[ what ] = true;
			if ( asked[ what ].size < MOST_ASKED ) {
				asked[ what ].add( id );
			}
			if ( name !== undefined && names.size < MOST_NAMES ) {
				names.add( String( name ) );
			}
			changed();
		},
		watch: ( watch ) => {
			const part = node( watch.id );
			if ( ! ( part instanceof view.Element ) ) {
				return;
			}
			let held = observers.get( watch.by );
			if ( ! held ) {
				if ( observers.size >= MOST_OBSERVERS ) {
					return;
				}
				held = { on: observer( watch.by, watch ), parts: new Map() };
				observers.set( watch.by, held );
			}
			held.parts.set( part, watch.id );
			held.on.observe( part );
		},
		unwatch: ( by, id ) => {
			const held = observers.get( by );
			for ( const [ part, number ] of held?.parts ?? [] ) {
				if ( id === null || number === id ) {
					held?.on.unobserve( part );
					held?.parts.delete( part );
				}
			}
			if ( held?.parts.size === 0 ) {
				held.on.disconnect();
				observers.delete( by );
			}
		},
	};
}
