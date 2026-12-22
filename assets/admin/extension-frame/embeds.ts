/**
 * Other sites in an extension's frame (design 83, PLAN 1289). Who writes the extension writes an ordinary
 * `<iframe src="https://…">`. A frame inside the sandboxed one would be held to its sandbox, where a player does not
 * start, so the frame keeps the place empty and tells the page where it is, and the page puts the other site's frame
 * over it. Only the hosts the manager granted are shown, and nothing is placed outside the extension's own frame.
 */

/** An `<iframe>` as the frame tells of it: its place inside the frame; no width while it is not to be seen. */
export type Embed = {
	id: number;
	src: string;
	title: string;
	x: number;
	y: number;
	width: number;
	height: number;
};

/** Where the frame's window keeps the address, which it never loads itself. */
export const EMBED = 'data-orillacart-embed';

const MOST = 20;

/**
 * The address written anew, when it is one of the hosts granted; null for any other.
 *
 * @param src   The address.
 * @param hosts The hosts granted.
 */
export function embedUrl( src: string, hosts: string[] ): string | null {
	try {
		const url = new URL( src );
		return url.protocol === 'https:' &&
			url.username === '' &&
			url.password === '' &&
			// With its port, which a granted host has none of.
			hosts.includes( url.host ) &&
			// The shop's own page would have the visitor's sign-in.
			url.hostname !== window.location.hostname
			? url.href
			: null;
	} catch {
		return null;
	}
}

/**
 * Places the other sites' frames over an extension's.
 *
 * @param element The extension's frame.
 * @param hosts   The hosts the manager granted it.
 */
export function placing( element: HTMLIFrameElement, hosts: string[] ) {
	const shown = new Map< number, HTMLIFrameElement >();
	let area: HTMLElement | null = null;

	/** As large as the extension's frame, exactly over it, and cutting off what would reach past it. */
	const over = (): HTMLElement => {
		if ( ! area ) {
			const line = document.createElement( 'div' );
			line.style.cssText = 'position:relative;height:0;margin:0';
			area = document.createElement( 'div' );
			area.style.cssText =
				'position:absolute;left:0;bottom:0;width:100%;overflow:hidden;pointer-events:none';
			line.append( area );
			element.after( line );
		}
		return area;
	};

	const show = ( embed: Embed ): void => {
		const src = embedUrl( String( embed.src ), hosts );
		if ( src === null ) {
			// eslint-disable-next-line no-console
			console.warn(
				`OrillaCart: a frame does not show ${ String(
					embed.src
				) }: the extension names its host under needs: { embed: [ … ] }.`
			);
			return;
		}
		let frame = shown.get( embed.id );
		if ( ! frame ) {
			frame = document.createElement( 'iframe' );
			frame.setAttribute(
				'sandbox',
				// Its own site's origin, so it runs as it does anywhere; never the page's to move.
				'allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox allow-presentation'
			);
			frame.allow =
				'fullscreen; encrypted-media; picture-in-picture; autoplay';
			// Some players start only for a page that says which site it is.
			frame.referrerPolicy = 'strict-origin-when-cross-origin';
			frame.style.cssText =
				'position:absolute;border:0;margin:0;max-width:none;pointer-events:auto';
			shown.set( embed.id, frame );
		}
		if ( frame.getAttribute( 'src' ) !== src ) {
			frame.setAttribute( 'src', src );
		}
		frame.title = String( embed.title );
		for ( const [ side, value ] of [
			[ 'left', embed.x ],
			[ 'top', embed.y ],
			[ 'width', embed.width ],
			[ 'height', embed.height ],
		] as const ) {
			frame.style[ side ] = `${ Number( value ) || 0 }px`;
		}
		// Hidden and kept: a film goes on where it was.
		frame.style.visibility = embed.width > 0 ? 'visible' : 'hidden';
		if ( ! frame.isConnected ) {
			over().append( frame );
		}
	};

	const fit = (): void => {
		if ( area ) {
			area.style.height = `${ element.offsetHeight }px`;
		}
	};

	return {
		take: ( told: unknown ): void => {
			const embeds = ( Array.isArray( told ) ? told : [] ).slice(
				0,
				MOST
			) as Embed[];
			const kept = embeds.map( ( { id } ) => id );
			for ( const [ id, frame ] of shown ) {
				if ( ! kept.includes( id ) ) {
					frame.remove();
					shown.delete( id );
				}
			}
			embeds.forEach( show );
			fit();
		},
		/** Called when the extension's frame changed its height. */
		fit,
		clear: (): void => {
			area?.parentElement?.remove();
			area = null;
			shown.clear();
		},
	};
}

/**
 * The frame's window's side: tells where its `<iframe>`s are, each time one moves. Something in the frame may move
 * without a step being drawn (a scroll, an animation, a picture that came), so it looks before each paint, and only
 * while there is one.
 *
 * @param tell Called with all of them.
 */
export function watching( tell: ( embeds: Embed[] ) => void ): () => void {
	const ids = new WeakMap< Element, number >();
	let next = 1;
	let last = '[]';
	let looking = false;

	const read = ( frame: Element ): Embed => {
		const id = ids.get( frame ) ?? next++;
		ids.set( frame, id );
		const { x, y } = frame.getBoundingClientRect();
		const seen = frame.checkVisibility( { visibilityProperty: true } );
		return {
			id,
			src: frame.getAttribute( EMBED ) ?? '',
			title: frame.getAttribute( 'title' ) ?? '',
			x: x + frame.clientLeft,
			y: y + frame.clientTop,
			width: seen ? frame.clientWidth : 0,
			height: seen ? frame.clientHeight : 0,
		};
	};
	const look = (): void => {
		const embeds = Array.from(
			document.querySelectorAll( `iframe[${ EMBED }]` ),
			read
		);
		const now = JSON.stringify( embeds );
		if ( now !== last ) {
			last = now;
			tell( embeds );
		}
		looking = embeds.length > 0;
		if ( looking ) {
			window.requestAnimationFrame( look );
		}
	};
	return () => {
		if ( ! looking ) {
			look();
		}
	};
}
