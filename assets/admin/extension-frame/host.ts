/**
 * The admin's side of the extensions' frames (design 83): each message a frame posts is checked here and answered.
 * A frame calls only its own extension's routes, with the nonce added here, which it never sees; it opens only
 * the admin's screens; its notices are text.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';

import {
	attach as answered,
	failuresOf,
	notOwn,
	ownCall,
	pageAddress,
} from './channel';
import type { ApiResult, FrameMessage, MediaItem, Violation } from './protocol';
import { copy, leave, outside, save } from './reach';

const TONES = [ 'success', 'error', 'warning', 'info' ];

/** What a block's editing frame reads and sets (design 83); absent for a screen. */
export type BlockSettings = {
	get: () => Record< string, unknown >;
	set: ( settings: Record< string, unknown > ) => void;
};

export type Frame = {
	element: HTMLIFrameElement;
	extension: string;
	/** The extension's name, put before the screen's notices; its id when it has none. */
	name?: string;
	/** The frame's page, which it is given here with its key: the frame is printed empty (PLAN 972). */
	page: string;
	block?: BlockSettings;
};

/**
 * A screen of this site's admin as the shop opens it, written anew; null for any other address.
 *
 * @param url   The address the frame asked to open.
 * @param admin The admin's address.
 */
export function adminUrl( url: string, admin: string ): string | null {
	try {
		const target = new URL( url, admin );
		const root = new URL( admin );
		return target.origin === root.origin &&
			target.pathname.startsWith( root.pathname )
			? pageAddress( target )
			: null;
	} catch {
		return null;
	}
}

async function call(
	extension: string,
	payload: { method: string; path: string; body?: unknown }
): Promise< ApiResult > {
	const own = ownCall( extension, payload );
	if ( ! own ) {
		return notOwn( extension );
	}
	const response = ( await apiFetch( {
		path: `/orillacart/v1${ own.path }`,
		method: own.method,
		data: own.method === 'GET' ? undefined : payload.body,
		parse: false,
		// The answer is the route's own: a redirect would be followed with the nonce, to any route of the
		// site's REST API, answered as the person viewing the page (PLAN 958).
		redirect: 'error',
	} ).catch( ( error: unknown ) => error ) ) as Response;
	const status = typeof response?.status === 'number' ? response.status : 0;
	const data: unknown =
		typeof response?.json === 'function'
			? await response.json().catch( () => null )
			: null;
	if ( status >= 200 && status < 300 ) {
		return { ok: true, status, data };
	}
	const error = ( data ?? {} ) as {
		code?: unknown;
		message?: unknown;
		data?: { violations?: unknown; retry_after?: unknown };
	};
	return {
		ok: false,
		status,
		code: typeof error.code === 'string' ? error.code : 'orillacart_error',
		message: typeof error.message === 'string' ? error.message : '',
		violations: Array.isArray( error.data?.violations )
			? ( error.data?.violations as Violation[] )
			: [],
		retryAfter:
			typeof error.data?.retry_after === 'number'
				? error.data.retry_after
				: null,
	};
}

function notice( frame: Frame, text: string, tone: string ): void {
	const box = document.createElement( 'div' );
	box.className = `notice notice-${
		TONES.includes( tone ) ? tone : 'info'
	} is-dismissible`;
	const line = document.createElement( 'p' );
	// Whose it is first, in the shop's words: a notice of its own would read as the shop's otherwise, and the name
	// is one the extension chose (PLAN 969, 975).
	line.textContent = sprintf(
		/* translators: 1: an extension's name, 2: its id, 3: what its screen says */
		__( 'Extension “%1$s” (%2$s): %3$s', 'orillacart' ),
		frame.name || frame.extension,
		frame.extension,
		text.slice( 0, 500 )
	);
	box.appendChild( line );
	const close = document.createElement( 'button' );
	close.type = 'button';
	close.className = 'notice-dismiss';
	close.addEventListener( 'click', () => box.remove() );
	box.appendChild( close );
	// One for a frame, the last it said: they would push the screen out of sight.
	const last = frame.element.previousElementSibling;
	if ( last instanceof HTMLElement && last.dataset.orillacartFrameNotice ) {
		last.remove();
	}
	box.dataset.orillacartFrameNotice = '1';
	frame.element.before( box );
}

type MediaFrame = {
	on: ( event: string, handler: () => void ) => void;
	open: () => void;
	state: () => {
		get: ( key: string ) => {
			toJSON: () => Array< Record< string, unknown > >;
		};
	};
};

function media( options: {
	type?: string;
	multiple?: boolean;
} ): Promise< MediaItem[] > {
	const wp = (
		window as unknown as {
			wp?: {
				media?: ( options: Record< string, unknown > ) => MediaFrame;
			};
		}
	 ).wp;
	if ( ! wp?.media ) {
		return Promise.resolve( [] );
	}
	const picker = wp.media( {
		multiple: options.multiple === true,
		library: typeof options.type === 'string' ? { type: options.type } : {},
	} );
	return new Promise( ( resolve ) => {
		let chosen = false;
		picker.on( 'select', () => {
			chosen = true;
			resolve(
				picker
					.state()
					.get( 'selection' )
					.toJSON()
					.map( ( item ) => ( {
						id: Number( item.id ),
						url: String( item.url ?? '' ),
						alt: String( item.alt ?? '' ),
						title: String( item.title ?? '' ),
						mime: String( item.mime ?? '' ),
						width:
							typeof item.width === 'number' ? item.width : null,
						height:
							typeof item.height === 'number'
								? item.height
								: null,
					} ) )
			);
		} );
		picker.on( 'close', () => {
			if ( ! chosen ) {
				resolve( [] );
			}
		} );
		picker.open();
	} );
}

async function answer(
	frame: Frame,
	message: FrameMessage
): Promise< unknown > {
	switch ( message.kind ) {
		case 'api': {
			const result = await call( frame.extension, message.payload );
			// Turned away for asking too much: the manager is told here, whatever the screen does with it.
			if ( ! result.ok && result.status === 429 ) {
				notice( frame, result.message, 'warning' );
			}
			return result;
		}
		case 'notice':
			notice(
				frame,
				String( message.payload?.text ?? '' ),
				String( message.payload?.tone ?? 'success' )
			);
			return null;
		case 'navigate': {
			const admin =
				(
					window as unknown as {
						orillacartFrames?: { admin: string };
					}
				 ).orillacartFrames?.admin ??
				`${ window.location.origin }/wp-admin/`;
			const url = String( message.payload?.url ?? '' );
			const screen = adminUrl( url, admin );
			if ( screen === null ) {
				const elsewhere = outside( url );
				if ( elsewhere === null ) {
					throw new Error(
						"A screen opens only the admin's screens."
					);
				}
				leave( elsewhere, frame.name || frame.extension );
				return null;
			}
			window.location.assign( screen );
			return null;
		}
		case 'media':
			return media( message.payload ?? {} );
		case 'copy':
			return copy( message.payload?.text );
		case 'save':
			return save( message.payload );
		// A screen has one frame.
		case 'frames.tell':
			return 0;
		case 'hello':
		case 'height':
		case 'embeds':
		case 'escape':
		case 'seen':
		case 'failed':
			return null;
		case 'block.get':
			if ( ! frame.block ) {
				throw new Error( "This frame is not a block's." );
			}
			return frame.block.get();
		case 'block.set':
			if ( ! frame.block ) {
				throw new Error( "This frame is not a block's." );
			}
			frame.block.set(
				message.payload && typeof message.payload === 'object'
					? message.payload
					: {}
			);
			return null;
		default:
			throw new Error( 'Unknown call.' );
	}
}

/**
 * Answers a frame's messages as the admin does, until it is let go.
 *
 * @param frame The frame, its extension, and its block's settings when it is a block's.
 */
export function attach( frame: Frame ): () => void {
	return answered( {
		element: frame.element,
		page: frame.page,
		answer: ( message ) => answer( frame, message ),
		failed: ( data ) =>
			void apiFetch( {
				path: `/orillacart/v1${ failuresOf( frame.extension ) }`,
				method: 'POST',
				data,
			} ).catch( () => undefined ),
	} );
}
