import apiFetch from '@wordpress/api-fetch';

import type { Word, Words, WordTranslations } from '../shared/words';

const PATH = '/orillacart/v1/words';

/** A kind of thing of a plugin's whose words the owner translates here, such as its services. */
export interface WordHolder {
	name: string;
	label: string;
}

/** One of those things. */
export interface HeldThing {
	id: number;
	title: string;
}

/** A page of them, and what to ask for the next one after; null on the last. */
export interface HeldThings {
	things: HeldThing[];
	next: number | null;
}

export interface HeldWord extends Word {
	/** What the word is: "Name". */
	label: string;
	multiline: boolean;
}

/** The keys of plugins' words in the page's cache (shared/query). */
export const heldWordKeys = {
	holders: [ 'held-words' ] as const,
	things: ( holder: string, after: number ) =>
		[ 'held-words', holder, 'after', after ] as const,
	words: ( holder: string, id: number ) =>
		[ 'held-words', holder, id ] as const,
};

export const fetchWordHolders = () =>
	apiFetch< WordHolder[] >( { path: PATH } );

export const fetchHeldThings = ( holder: string, after: number ) =>
	apiFetch< HeldThings >( {
		path: `${ PATH }/${ holder }?after=${ after }`,
	} );

export const fetchHeldWords = ( holder: string, id: number ) =>
	apiFetch< Words< HeldWord > >( { path: `${ PATH }/${ holder }/${ id }` } );

/**
 * Saves translations of a thing's words; the words and languages not sent keep theirs.
 *
 * @param holder       The kind of thing.
 * @param id           The thing.
 * @param translations The forms by word key, then locale.
 */
export const saveHeldWords = (
	holder: string,
	id: number,
	translations: WordTranslations
) =>
	apiFetch< Words< HeldWord > >( {
		path: `${ PATH }/${ holder }/${ id }`,
		method: 'PUT',
		data: { translations },
	} );
