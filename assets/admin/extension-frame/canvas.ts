/**
 * A canvas drawn on the way a page's script does (design 83): `getContext( '2d' )` answers at once in the worker, on a
 * canvas of the worker's own, and the frame's window shows a copy of it after each drawing. One that is drawn many
 * times a second is quicker with `orillacart.canvas()`, which hands over the canvas on the screen itself.
 */

// The library's elements are typed as the browser's; what is added to them here is not.
type Any = any;

/** What changes the picture. */
const DRAWS = [
	'clearRect',
	'drawImage',
	'fill',
	'fillRect',
	'fillText',
	'putImageData',
	'reset',
	'stroke',
	'strokeRect',
	'strokeText',
] as const;

const WIDTH = 300;
const HEIGHT = 150;

/**
 * Gives canvases a context.
 *
 * @param on   The prototype of the canvases.
 * @param show Shows a picture on the canvas in the window.
 */
export function canvases(
	on: Any,
	show: ( canvas: Any, picture: ImageBitmap ) => void
): void {
	const held = new WeakMap<
		object,
		{ own: OffscreenCanvas; context: Any; draw: () => void }
	>();

	const made = ( canvas: Any, options?: object ) => {
		const own = new OffscreenCanvas( canvas.width, canvas.height );
		const context = own.getContext( '2d', options ) as Any;
		let waits = false;
		// One copy at a time: what is drawn while it is made goes with the next.
		const draw = (): void => {
			if ( waits ) {
				return;
			}
			waits = true;
			queueMicrotask( () => {
				waits = false;
				if ( own.width > 0 && own.height > 0 ) {
					void createImageBitmap( own ).then( ( picture ) =>
						show( canvas, picture )
					);
				}
			} );
		};
		for ( const name of DRAWS ) {
			const native = context[ name ];
			context[ name ] = ( ...given: Any[] ) => {
				draw();
				// Another canvas of the document's stands for what was drawn on it.
				return native?.apply(
					context,
					given.map(
						( one ) => held.get( Object( one ) )?.own ?? one
					)
				);
			};
		}
		Object.defineProperty( context, 'canvas', { value: canvas } );
		return { own, context, draw };
	};

	for ( const [ name, usual ] of [
		[ 'width', WIDTH ],
		[ 'height', HEIGHT ],
	] as const ) {
		Object.defineProperty( on, name, {
			configurable: true,
			get() {
				const written = parseInt( this.getAttribute( name ), 10 );
				return written >= 0 ? written : usual;
			},
			set( value: unknown ) {
				const size = Math.max( 0, Math.trunc( Number( value ) ) || 0 );
				this.setAttribute( name, String( size ) );
				const mine = held.get( this );
				if ( mine ) {
					// As in a page, a new size empties it.
					mine.own[ name ] = size;
					mine.draw();
				}
			},
		} );
	}
	on.getContext = function ( kind: string, options?: object ) {
		if ( kind !== '2d' ) {
			throw new Error(
				`getContext( '${ kind }' ) needs the canvas on the screen: use ( await orillacart.canvas( element ) ).getContext( '${ kind }' ).`
			);
		}
		const mine = held.get( this ) ?? made( this, options );
		held.set( this, mine );
		return mine.context;
	};
	on.toBlob = function (
		callback: ( blob: Blob | null ) => void,
		type?: string,
		quality?: number
	) {
		( held.get( this ) ?? made( this ) ).own
			.convertToBlob( {
				...( type ? { type } : {} ),
				...( quality === undefined ? {} : { quality } ),
			} )
			.then( callback, () => callback( null ) );
	};
	on.toDataURL = () => {
		throw new Error(
			'toDataURL() cannot answer at once in a frame: use toBlob( callback ).'
		);
	};
}
