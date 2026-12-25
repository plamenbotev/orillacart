/**
 * The page's side of a preview's frame (design 93): files nobody has enabled yet are drawn, and do nothing else. A frame
 * here may draw, be measured and show a notice. What it asks of the shop is not done, and whoever looks is told.
 */
import { __ } from '@wordpress/i18n';

import { attach } from './channel';
import type { ApiResult, FrameMessage } from './protocol';

const NOT_IN_A_PREVIEW = 'Nothing is done in a preview.';

/**
 * What the frame asked for that a preview does not do, in the words shown.
 *
 * @param message What it asked.
 */
function notDone( message: FrameMessage ): string {
	switch ( message.kind ) {
		case 'api':
			return __( 'call one of its own routes', 'orillacart' );
		case 'cart.add':
			return __( 'put a product in the cart', 'orillacart' );
		case 'cart.show':
			return __( 'read the cart', 'orillacart' );
		case 'cart.open':
			return __( 'open the cart', 'orillacart' );
		case 'copy':
			return __( 'copy a text', 'orillacart' );
		case 'save':
			return __( 'save a file', 'orillacart' );
		case 'frames.tell':
			return __( 'tell its other frames', 'orillacart' );
		case 'keep':
		case 'kept':
			return __( 'keep a value in the browser', 'orillacart' );
		case 'navigate':
			return __( 'open another page', 'orillacart' );
		case 'media':
			return __( 'open the media library', 'orillacart' );
		default:
			return __( 'do something a preview does not know', 'orillacart' );
	}
}

async function answer(
	message: FrameMessage,
	said: ( line: Said ) => void
): Promise< unknown > {
	if ( message.kind === 'notice' ) {
		said( {
			kind: 'notice',
			text: String( message.payload?.text ?? '' ).slice( 0, 500 ),
		} );
		return null;
	}
	said( { kind: 'not-done', text: notDone( message ) } );
	if ( message.kind === 'api' ) {
		const refused: ApiResult = {
			ok: false,
			status: 0,
			code: 'orillacart_preview',
			message: NOT_IN_A_PREVIEW,
			violations: [],
			retryAfter: null,
		};
		return refused;
	}
	if ( message.kind === 'cart.add' ) {
		return { ok: false, message: NOT_IN_A_PREVIEW, violations: [] };
	}
	if ( message.kind === 'cart.open' ) {
		return false;
	}
	throw new Error( NOT_IN_A_PREVIEW );
}

/** A line under the frame: a notice of the view's own, or what it asked for and did not get. */
export type Said = { kind: 'notice' | 'not-done' | 'failed'; text: string };

/**
 * Answers a preview's frame, until it is let go.
 *
 * @param element The frame, empty.
 * @param page    Its document.
 * @param said    Hears what the frame says and asks for.
 * @param escaped Called when Escape is pressed in the frame.
 */
export function preview(
	element: HTMLIFrameElement,
	page: string,
	said: ( line: Said ) => void,
	escaped?: () => void
): () => void {
	return attach( {
		element,
		page,
		answer: ( message ) => answer( message, said ),
		failed: ( { message, place } ) =>
			said( { kind: 'failed', text: `${ message } (${ place })` } ),
		...( escaped ? { escaped } : {} ),
	} );
}
