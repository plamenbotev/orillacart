/**
 * The storefront's side of the extensions' frames (design 83): each message a frame posts is checked here and
 * answered. A frame calls only its own extension's routes, as the shopper, with the nonce the shop's client adds; it
 * adds to the cart as the shop's own buttons do, opens only pages of the site, and its notices are text. What moves
 * the shopper or fills their cart waits for something they did in the frame, which its window tells (runtime.ts).
 */
import { within } from './bounds';
import {
	attach,
	failuresOf,
	notOwn,
	ownCall,
	pageAddress,
	tell,
	type Framed,
} from './channel';
import {
	CART_CHANGED,
	CHOICE_CHANGED,
	DRAWN,
	type CartAnswer,
	type FrameMessage,
	type ShownCart,
} from './protocol';
import { keep, kept, type Keeps } from './kept';
import { copy, leave, outside, save } from './reach';
import { onSchemeChange, themeFonts, themeValues, wearing } from './theme';

/** Sent on the document for a theme with a cart drawer, which opens it and stops the event. */
export const OPEN_MINI_CART = 'orillacart:open-mini-cart';

/** The shop's client, as its storefront script leaves it (assets/storefront/index.ts). */
export type Shop = NonNullable< Window[ 'orillacart' ] >;

/**
 * The site's address, the parts of it a frame does not open (the admin and the login page, and the REST API, by the
 * folder it answers at), and the theme's stylesheets for content outside its own pages.
 */
export type Site = {
	home: string;
	closed: string[];
	/** "wp-json". */
	rest: string;
	sheets: string[];
	keeps: Keeps;
};

export type ShopFrame = {
	element: HTMLIFrameElement;
	extension: string;
	/** The extension's name, put before its notices. */
	name: string;
	page: string;
	/** Whether it looks as the page around it does. */
	themed: boolean;
	/** Whether it may fill the cart: on the checkout, only an extension granted `cart: change`. */
	fillsCart: boolean;
	/** Whether it may read the cart: an extension granted `cart: read` or `cart: change`. */
	readsCart: boolean;
	/** What it keeps values in the browser as, an extension granted `browser: keep`: this installation of it; else null. */
	keeps: string | null;
	/** The product whose page it is on. */
	product: number | null;
	/** On the checkout it leads to no other site. */
	onCheckout: boolean;
};

/**
 * A page of the site as the shop's page opens it, written anew; null for any other address.
 *
 * @param url  The address the frame asked to open, as written or from the page it is on.
 * @param site The site.
 */
export function siteUrl( url: string, site: Site ): string | null {
	let target: URL;
	const home = new URL( site.home );
	try {
		target = new URL( url, window.location.href );
	} catch {
		return null;
	}
	const under = ( path: string, folder: string ): boolean =>
		`${ path }/`.startsWith(
			folder.endsWith( '/' ) ? folder : `${ folder }/`
		);
	// As the server reads it: "/wp%2Dadmin" and "/WP-admin" are the admin too.
	let path: string;
	try {
		path = decodeURIComponent( target.pathname )
			.replace( /\/+/g, '/' )
			.toLowerCase();
	} catch {
		return null;
	}
	if (
		target.origin !== home.origin ||
		! under( path, home.pathname.toLowerCase() ) ||
		site.closed.some( ( closed ) =>
			under( path, new URL( closed ).pathname.toLowerCase() )
		) ||
		// Wherever it stands: "/wp-json/", "/index.php/wp-json/", "/de/wp-json/".
		`${ path }/`.includes( `/${ site.rest.toLowerCase() }/` )
	) {
		return null;
	}
	return pageAddress( target );
}

const ids = ( list: unknown ): number[] =>
	Array.isArray( list ) ? list.map( Number ) : [];

async function add( shop: Shop, item: unknown ): Promise< CartAnswer > {
	const wanted = ( item ?? {} ) as Record< string, unknown >;
	const result = await shop.addToCart( {
		product_id: Number( wanted.product_id ),
		quantity: Number( wanted.quantity ?? 1 ),
		option_ids: ids( wanted.option_ids ),
		bundle_choices: ids( wanted.bundle_choices ),
	} );
	// How many items it holds, not what they are: the rest of the cart is the shopper's.
	return result.ok
		? { ok: true, items: result.data.items }
		: {
				ok: false,
				message: result.message,
				violations: result.violations,
			};
}

async function show( shop: Shop ): Promise< ShownCart > {
	const result = await shop.api< ShownCart >( 'GET', '/cart' );
	if ( ! result.ok ) {
		throw new Error( result.message );
	}
	const { items, subtotal, currency, orderable, lines } = result.data;
	return {
		items,
		subtotal,
		currency,
		orderable,
		// By name: the shop's own answer also has what the shopper wrote on an item, which is not the extension's to see.
		lines: lines.map( ( line ) => ( {
			id: line.id,
			type: line.type,
			product_id: line.product_id,
			variation_id: line.variation_id,
			sku: line.sku,
			name: line.name,
			quantity: line.quantity,
			unit_price: line.unit_price,
			total: line.total,
			changeable:
				( line as { quantity_changeable?: boolean } )
					.quantity_changeable ?? false,
			removable: line.removable,
			problem: line.problem,
		} ) ),
	};
}

function noticeOf( frame: ShopFrame ): HTMLElement | null {
	const last = frame.element.previousElementSibling;
	return last instanceof HTMLElement &&
		last.dataset.orillacartFrameNotice !== undefined
		? last
		: null;
}

function notice( frame: ShopFrame, text: string, tone: string ): void {
	const last = noticeOf( frame );
	const box = last ?? document.createElement( 'p' );
	box.dataset.orillacartFrameNotice = '';
	box.setAttribute( 'role', 'status' );
	box.className = `orillacart-message orillacart-message--${
		tone === 'error' || tone === 'warning' ? 'error' : 'success'
	}`;
	// Whose words they are first: they would read as the shop's otherwise.
	const line = `${ frame.name || frame.extension }: ${ text.slice( 0, 500 ) }`;
	if ( ! last ) {
		// In the page before its words, so a screen reader reads them out.
		frame.element.before( box );
	}
	box.textContent = line;
}

/** The frames answered on this page, each with whose it is and how much it told lately. */
const attached = new Map<
	Framed,
	{ extension: string; since: number; told: number }
>();
const LONGEST_TOLD = 20000;
const MOST_TOLD = 50;
const TOLD_WITHIN = 1000;

/**
 * Tells the extension's other frames on the page what one of them says.
 *
 * @param from      The frame.
 * @param extension Whose it is.
 * @param data      What it says, as JSON has it.
 */
function passOn( from: Framed, extension: string, data: unknown ): number {
	const own = attached.get( from );
	if ( ! own ) {
		return 0;
	}
	if ( Date.now() - own.since > TOLD_WITHIN ) {
		own.since = Date.now();
		own.told = 0;
	}
	if ( ++own.told > MOST_TOLD ) {
		throw new Error(
			`A frame tells the others at most ${ MOST_TOLD } things a second.`
		);
	}
	const text = within( data, LONGEST_TOLD )
		? JSON.stringify( data ?? null )
		: '';
	if ( text === '' || text.length > LONGEST_TOLD ) {
		throw new Error(
			`A frame tells the others at most ${ LONGEST_TOLD } characters at once.`
		);
	}
	const others = Array.from( attached ).filter(
		( [ framed, other ] ) =>
			framed !== from && other.extension === extension
	);
	others.forEach( ( [ framed ] ) =>
		tell( framed, { said: { data: JSON.parse( text ) as unknown } } )
	);
	return others.length;
}

async function answer(
	framed: Framed,
	frame: ShopFrame,
	message: FrameMessage,
	shop: Shop,
	site: Site
): Promise< unknown > {
	switch ( message.kind ) {
		case 'api': {
			const own = ownCall( frame.extension, message.payload );
			if ( ! own ) {
				return notOwn( frame.extension );
			}
			return {
				retryAfter: null,
				...( await shop.api< unknown >(
					own.method,
					own.path,
					own.method === 'GET' ? undefined : message.payload.body,
					true
				) ),
			};
		}
		case 'cart.add':
			if ( ! frame.fillsCart ) {
				throw new Error(
					'On the checkout a frame fills the cart only with needs: { cart: change }.'
				);
			}
			return add( shop, message.payload );
		case 'cart.show':
			if ( ! frame.readsCart ) {
				throw new Error(
					'A frame reads the cart only with needs: { cart: read }.'
				);
			}
			return show( shop );
		case 'cart.open':
			return ! document.dispatchEvent(
				new CustomEvent( OPEN_MINI_CART, { cancelable: true } )
			);
		case 'notice':
			notice(
				frame,
				String( message.payload?.text ?? '' ),
				String( message.payload?.tone ?? 'success' )
			);
			return null;
		case 'navigate': {
			const asked = String( message.payload?.url ?? '' );
			const url = siteUrl( asked, site );
			if ( url === null ) {
				const elsewhere = outside( asked );
				if (
					elsewhere === null ||
					( frame.onCheckout && elsewhere.startsWith( 'https:' ) )
				) {
					throw new Error( 'A frame opens only pages of this site.' );
				}
				leave( elsewhere, frame.name || frame.extension );
				return null;
			}
			window.location.assign( url );
			return null;
		}
		case 'keep':
		case 'kept': {
			// Never on the checkout, where a script written for every page is told so.
			if ( frame.onCheckout ) {
				return message.kind === 'kept' ? null : false;
			}
			if ( frame.keeps === null ) {
				throw new Error(
					'A frame keeps values only with needs: { browser: keep }.'
				);
			}
			const by = { extension: frame.extension, installed: frame.keeps };
			if ( message.kind === 'kept' ) {
				return kept( by, site.keeps, message.payload?.name );
			}
			const { name, value } = message.payload ?? {};
			return keep( by, site.keeps, name, value );
		}
		case 'copy':
			return copy( message.payload?.text );
		case 'save':
			return save( message.payload );
		case 'frames.tell':
			return passOn( framed, frame.extension, message.payload?.data );
		default:
			throw new Error( 'Unknown call.' );
	}
}

/**
 * Answers a frame's messages as the shop's page does, until it is let go.
 *
 * @param frame The frame and its extension.
 * @param shop  The shop's client.
 * @param site  The site.
 */
export function attachToShop(
	frame: ShopFrame,
	shop: Shop,
	site: Site
): () => void {
	const framed: Framed = {
		element: frame.element,
		page: frame.themed ? wearing( frame.page, site.sheets ) : frame.page,
		// It shows now: what stood in its place goes (PLAN 1424).
		fitted: () => {
			// A startup notice can already stand between the placeholder and the frame.
			const before = ( noticeOf( frame ) ?? frame.element )
				.previousElementSibling;
			if ( before?.matches( '[data-orillacart-meanwhile]' ) ) {
				before.remove();
			}
		},
		answer: ( message ) => answer( framed, frame, message, shop, site ),
		failed: ( failed ) =>
			void shop.api( 'POST', failuresOf( frame.extension ), failed ),
	};
	const { product } = frame;
	let lastChoice: string | undefined;
	const readChoice = () => {
		if ( product === null ) {
			return {};
		}
		const choice = shop.choiceOf( product );
		// choiceOf builds the same fields in order, with fresh option and bundle lists.
		lastChoice = JSON.stringify( choice );
		return { choice };
	};
	framed.greet = () => ( {
		...( frame.themed ? { theme: themeValues( frame.element ) } : {} ),
		...readChoice(),
	} );
	let stopWatchingTheme: ( () => void ) | undefined;
	const choosing = (): void => {
		// Every product form signals both input and change. Only this frame's choice matters.
		const before = lastChoice;
		if ( before === undefined ) {
			return;
		}
		const update = readChoice();
		if ( lastChoice !== before ) {
			tell( framed, update );
		}
	};
	if ( frame.themed ) {
		// After the frame shows: a font comes when it comes, as in any page.
		framed.greeted = () =>
			void document.fonts.ready
				.then( () => themeFonts( themeValues( frame.element ) ) )
				.then( ( fonts ) => tell( framed, { fonts } ) );
		stopWatchingTheme = onSchemeChange( () =>
			tell( framed, { theme: themeValues( frame.element ) } )
		);
	}
	const heard = (): void => tell( framed, { cartChanged: true } );
	document.addEventListener( CART_CHANGED, heard );
	if ( product !== null ) {
		document.addEventListener( CHOICE_CHANGED, choosing );
		// A redraw can replace the product's form with a card, or leave neither.
		document.addEventListener( DRAWN, choosing );
	}
	attached.set( framed, { extension: frame.extension, since: 0, told: 0 } );
	const release = attach( framed );
	return () => {
		attached.delete( framed );
		stopWatchingTheme?.();
		document.removeEventListener( CART_CHANGED, heard );
		document.removeEventListener( CHOICE_CHANGED, choosing );
		document.removeEventListener( DRAWN, choosing );
		release();
	};
}
