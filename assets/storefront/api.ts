/**
 * Calls to the shop's REST API from storefront pages.
 *
 * Visitors' pages carry no nonce, since a page cache would serve one that has expired: the first change asks
 * GET /session for one, keeps it, and asks again once when the server refuses it. Logged-in users' pages,
 * which caches do not keep, carry theirs, which every call sends: without it WordPress answers as to a visitor.
 *
 * The two travel in different headers. WordPress checks X-WP-Nonce itself, for its own action, before the shop's
 * route runs, and a visitor's nonce is the shop's (made for this site), so it goes in the shop's header.
 */

import { __ } from '@wordpress/i18n';

declare global {
	interface Window {
		orillacartStorefront?: {
			api: string;
			nonce?: string | null;
			wishlist?: 'guests' | 'accounts' | 'off';
			recentlyViewed?: boolean;
			account?: string | null;
			dataLayer?: boolean;
			currency?: string;
			locale?: string;
		};
	}
}

export type Violation = { field: string; message: string };

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export type ApiResult< T > =
	| { ok: true; status: number; data: T }
	| {
			ok: false;
			status: number;
			code: string;
			message: string;
			violations: Violation[];
	  };

const EXPIRED = [ 'orillacart_invalid_nonce', 'rest_cookie_invalid_nonce' ];

/** Sent on the document after a call changed the cart. */
export const CART_CHANGED = 'orillacart:cart-changed';

/**
 * Who changed the cart, where the page that shows it is not the one that did: an item added (from a product's card, or
 * an extension's frame), or the server while it answered an add-on's route. The cart page and the checkout draw
 * themselves anew for these; after a change of their own (a quantity, a code) they do already, and it says nothing.
 */
export type ChangedBy = 'adding' | 'add-on';

/** The header by which the server says that an add-on's route changed the cart (AddOnShopperCart). */
const CART_HEADER = 'X-OrillaCart-Cart';

function sayCartChanged( by: ChangedBy | null ): void {
	document.dispatchEvent(
		new CustomEvent( CART_CHANGED, { detail: { by } } )
	);
}

/**
 * Calls back when something the listener did not do itself changed the cart.
 *
 * @param listener Draws the cart, or what follows it, anew.
 */
export function onCartChanged( listener: ( by: ChangedBy ) => void ): void {
	document.addEventListener( CART_CHANGED, ( event ) => {
		const by = ( event as CustomEvent< { by: ChangedBy | null } | null > )
			.detail?.by;
		if ( by ) {
			listener( by );
		}
	} );
}

// Undefined until the first change reads the page's (logged-in users) or asks GET /session (visitors).
let nonce: string | null | undefined;

function root(): string {
	return (
		window.orillacartStorefront?.api ?? '/wp-json/orillacart/v1'
	).replace( /\/$/, '' );
}

async function freshNonce(): Promise< string > {
	const response = await fetch( `${ root() }/session`, {
		credentials: 'same-origin',
		cache: 'no-store',
	} );
	const data = ( await response.json() ) as { nonce?: unknown };
	nonce = typeof data.nonce === 'string' ? data.nonce : '';
	return nonce;
}

async function currentNonce(): Promise< string > {
	if ( nonce === undefined ) {
		nonce = window.orillacartStorefront?.nonce ?? null;
	}
	return nonce ?? freshNonce();
}

/**
 * A page that carries a nonce is a logged-in user's: theirs goes to WordPress. When it has expired the fresh one
 * is a visitor's, which WordPress refuses there, and the shopper is told to reload rather than go on as a visitor.
 */
function nonceHeader(): string {
	return window.orillacartStorefront?.nonce
		? 'X-WP-Nonce'
		: 'X-OrillaCart-Nonce';
}

/** Forgets the nonce: the next change reads the page's again, or asks for one. */
export function forgetNonce(): void {
	nonce = undefined;
}

/**
 * Calls the API. It never throws: a network that fails, or an answer that is not the shop's, comes back as a
 * result that is not ok, with a message for the customer, so every caller can show it and re-enable its button.
 * @param method
 * @param path
 * @param body    JSON, or FormData for a file.
 * @param ownOnly An extension's own route: its answer is not followed elsewhere, where the shopper's nonce would go
 *                with the call (PLAN 958).
 */
export async function api< T >(
	method: Method,
	path: string,
	body?: unknown,
	ownOnly = false
): Promise< ApiResult< T > > {
	try {
		const result = await call< T >( method, path, body, ownOnly );
		if ( result.ok && method !== 'GET' && /^\/cart(\/|$)/.test( path ) ) {
			// Whatever changed the cart (an item, a quantity, a code), the parts of the page that show it hear so.
			sayCartChanged(
				method === 'POST' && path === '/cart/items' ? 'adding' : null
			);
		}
		return result;
	} catch {
		return {
			ok: false,
			status: 0,
			code: 'orillacart_network',
			message: __(
				'The shop could not be reached. Check your connection and try again.',
				'orillacart'
			),
			violations: [],
		};
	}
}

async function call< T >(
	method: Method,
	path: string,
	body: unknown,
	ownOnly: boolean
): Promise< ApiResult< T > > {
	const send = async ( token: string | null ): Promise< Response > => {
		const headers: Record< string, string > = {
			Accept: 'application/json',
		};
		// A file goes as multipart, whose boundary the browser sets.
		const multipart = body instanceof FormData;
		if ( body !== undefined && ! multipart ) {
			headers[ 'Content-Type' ] = 'application/json';
		}
		if ( token !== null ) {
			headers[ nonceHeader() ] = token;
		}
		// The page's language: the call is answered in it (the names, the order's emails).
		const locale = window.orillacartStorefront?.locale;
		if ( locale ) {
			headers[ 'X-OrillaCart-Locale' ] = locale;
		}
		return fetch( `${ root() }${ path }`, {
			method,
			headers,
			credentials: 'same-origin',
			cache: 'no-store',
			...( ownOnly ? { redirect: 'error' as const } : {} ),
			...( body === undefined
				? {}
				: {
						body:
							body instanceof FormData
								? body
								: JSON.stringify( body ),
					} ),
		} );
	};

	const changes = method !== 'GET';
	// WordPress takes a request without its nonce for a visitor's: a logged-in user's reads carry the page's
	// too (a visitor's page has none, and a read asks for none).
	let response = await send(
		changes
			? await currentNonce()
			: ( nonce ?? window.orillacartStorefront?.nonce ?? null )
	);
	let data = await readJson( response );
	if (
		changes &&
		response.status === 403 &&
		EXPIRED.includes( errorCode( data ) )
	) {
		response = await send( await freshNonce() );
		data = await readJson( response );
	}

	// Whatever else it answered: the cart may have changed before the add-on failed.
	if ( response.headers.get( CART_HEADER ) === 'changed' ) {
		sayCartChanged( 'add-on' );
	}

	if ( response.ok && data === NOT_JSON ) {
		// A 200 that is not the shop's JSON (a proxy's page, a plugin's notice before it): what happened is not
		// known, and the caller must not read an answer that is not there.
		return {
			ok: false,
			status: response.status,
			code: 'orillacart_unreadable',
			message: __(
				'The shop answered in a way this page cannot read. Check your account before trying again.',
				'orillacart'
			),
			violations: [],
		};
	}
	if ( response.ok ) {
		return { ok: true, status: response.status, data: data as T };
	}
	if ( response.status === 403 && EXPIRED.includes( errorCode( data ) ) ) {
		return {
			ok: false,
			status: 403,
			code: errorCode( data ),
			message: __(
				'This page has expired. Reload it and try again.',
				'orillacart'
			),
			violations: [],
		};
	}
	const error = ( data === NOT_JSON || data === null ? {} : data ) as {
		code?: unknown;
		message?: unknown;
		data?: { violations?: unknown };
	};
	return {
		ok: false,
		status: response.status,
		code: errorCode( data ),
		message: typeof error.message === 'string' ? error.message : '',
		violations: Array.isArray( error.data?.violations )
			? ( error.data.violations as Violation[] )
			: [],
	};
}

/** What readJson gives for an answer that is not JSON. */
const NOT_JSON = Symbol( 'not JSON' );

async function readJson( response: Response ): Promise< unknown > {
	if ( response.status === 204 ) {
		return null;
	}
	try {
		return await response.json();
	} catch {
		return NOT_JSON;
	}
}

function errorCode( data: unknown ): string {
	return data !== null &&
		typeof data === 'object' &&
		typeof ( data as { code?: unknown } ).code === 'string'
		? ( data as { code: string } ).code
		: '';
}
