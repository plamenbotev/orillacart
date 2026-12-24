import { __, sprintf } from '@wordpress/i18n';

import type { EmailContent, EmailPiece, EmailWords } from './api';

/** An email's words in the site's other languages: by locale, then by the text they stand for. */
export type Translated = Record< string, Record< string, string > >;

/** What the shop writes: saved as one. */
export interface EmailDraft {
	subject: string;
	pieces: EmailPiece[];
	translations: Translated;
}

/**
 * The pieces with their words changed, each where it stands.
 *
 * @param pieces The pieces.
 * @param words  Says a text anew.
 */
export function withTexts(
	pieces: EmailPiece[],
	words: ( text: string ) => string
): EmailPiece[] {
	return pieces.map( ( piece ): EmailPiece => {
		switch ( piece.type ) {
			case 'heading':
			case 'text':
			case 'button':
				return { ...piece, text: words( piece.text ) };
			case 'list':
				return { ...piece, items: piece.items.map( words ) };
			case 'picture':
				return { ...piece, alt: words( piece.alt ) };
			case 'columns':
				return {
					...piece,
					columns: piece.columns.map( ( column ) =>
						withTexts( column, words )
					),
				};
			case 'line':
			case 'space':
			case 'part':
				break;
		}
		return piece;
	} );
}

/**
 * The words of the pieces, in the order they stand.
 *
 * @param pieces The pieces.
 */
export function textsOf( pieces: EmailPiece[] ): string[] {
	const texts: string[] = [];
	withTexts( pieces, ( text ) => {
		texts.push( text );
		return text;
	} );
	return texts;
}

/**
 * Every piece, those in columns too.
 *
 * @param pieces The pieces.
 */
export const everyPiece = ( pieces: EmailPiece[] ): EmailPiece[] =>
	pieces.flatMap( ( piece ) =>
		piece.type === 'columns'
			? [ piece, ...everyPiece( piece.columns.flat() ) ]
			: [ piece ]
	);

/**
 * An email's words in other languages by locale and text, as the screen keeps them.
 *
 * @param list As the server lists them.
 */
export function byLocale( list: EmailWords[] ): Translated {
	const all: Translated = {};
	for ( const { text, locale, words } of list ) {
		all[ locale ] = { ...all[ locale ], [ text ]: words };
	}
	return all;
}

/**
 * The words in other languages as the server takes them: only those of texts the email still has.
 *
 * @param draft The email.
 */
export function wordsOf( draft: EmailDraft ): EmailWords[] {
	const has = new Set( [ draft.subject, ...textsOf( draft.pieces ) ] );
	return Object.entries( draft.translations ).flatMap(
		( [ locale, texts ] ) =>
			Object.entries( texts )
				.filter(
					( [ text, words ] ) =>
						text !== '' && words.trim() !== '' && has.has( text )
				)
				.map( ( [ text, words ] ) => ( { text, locale, words } ) )
	);
}

/**
 * What keeps the email from being saved, said as what to do; none when it can be.
 *
 * @param draft The email as it is being written.
 */
export function unfinished( draft: EmailDraft ): string[] {
	const found = new Set< string >();
	if ( draft.subject.trim() === '' ) {
		found.add( __( 'Write a subject.', 'orillacart' ) );
	}
	for ( const piece of everyPiece( draft.pieces ) ) {
		if ( piece.type === 'picture' && piece.image === 0 ) {
			found.add(
				__(
					'Choose an image for the empty picture, or remove it.',
					'orillacart'
				)
			);
		}
		if ( piece.type === 'button' ) {
			if ( piece.text.trim() === '' ) {
				found.add(
					__(
						'Write what the empty button says, or remove it.',
						'orillacart'
					)
				);
			} else if ( ! piece.to && ! piece.url ) {
				found.add(
					sprintf(
						/* translators: %s: the words on a button */
						__(
							'Choose where the button “%s” goes.',
							'orillacart'
						),
						piece.text
					)
				);
			}
		}
	}
	return [ ...found ];
}

/**
 * What the email cannot be without and does not have: the shop puts it at the end when it sends it.
 *
 * @param draft   The email as it is being written.
 * @param content What the email offers and needs.
 */
export function putBack( draft: EmailDraft, content: EmailContent ): string[] {
	const pieces = everyPiece( draft.pieces );
	const parts = pieces.flatMap( ( piece ) =>
		piece.type === 'part' ? [ piece.part ] : []
	);
	const places = pieces.flatMap( ( piece ) =>
		( piece.type === 'button' || piece.type === 'picture' ) && piece.to
			? [ piece.to ]
			: []
	);
	const said = textsOf( draft.pieces ).join( ' ' );
	const label = ( list: { name: string; label: string }[], name: string ) =>
		list.find( ( one ) => one.name === name )?.label ?? name;
	return [
		...content.needs_parts
			.filter( ( name ) => ! parts.includes( name ) )
			.map( ( name ) => label( content.parts, name ) ),
		...content.needs_places
			.filter( ( name ) => ! places.includes( name ) )
			.map( ( name ) =>
				sprintf(
					/* translators: %s: where a button goes, such as "The order's page" */
					__( 'Button: %s', 'orillacart' ),
					label( content.places, name )
				)
			),
		...content.needs_values
			.filter( ( name ) => ! said.includes( `{${ name }}` ) )
			.map( ( name ) => label( content.values, name ) ),
	];
}
