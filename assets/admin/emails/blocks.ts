import { type Block, createBlock } from '@wordpress/blocks';

import type { ColumnWidths, EmailPiece } from './api';

/** The names of the email's blocks start with it; a block is a piece, its attributes the piece's fields. */
export const EMAIL_BLOCK = 'orillacart-email/';

/** What Enter begins. */
export const DEFAULT_BLOCK = EMAIL_BLOCK + 'text';

type Fields = Record< string, unknown >;

const block = ( type: string, fields: Fields = {}, inside: Block[] = [] ) =>
	createBlock( EMAIL_BLOCK + type, fields, inside );

/**
 * Words as the editor's HTML has them.
 *
 * @param words Plain words.
 */
const escaped = ( words: string ): string =>
	words
		.replaceAll( '&', '&amp;' )
		.replaceAll( '<', '&lt;' )
		.replaceAll( '>', '&gt;' );

/**
 * The words alone of the editor's HTML.
 *
 * @param html What was written in place.
 */
export const plain = ( html: string ): string =>
	(
		new DOMParser().parseFromString( html, 'text/html' ).body.textContent ??
		''
	).trim();

/**
 * An email's pieces as the editor's blocks.
 *
 * @param pieces The pieces.
 */
export function toBlocks( pieces: EmailPiece[] ): Block[] {
	return pieces.map( ( piece ) => {
		const { type, ...fields } = piece;
		switch ( piece.type ) {
			case 'list':
				return block(
					type,
					{ numbered: piece.numbered ?? false },
					piece.items.map( ( text ) =>
						block( 'list-item', { text } )
					)
				);
			case 'columns':
				return block(
					type,
					{ widths: piece.widths ?? 'equal' },
					piece.columns.map( ( column ) =>
						block( 'column', {}, toBlocks( column ) )
					)
				);
			case 'button':
				return block( type, {
					...fields,
					text: escaped( piece.text ),
				} );
			default:
				return block( type, fields );
		}
	} );
}

/**
 * The fields that say something: one left as usual is left out.
 *
 * @param fields The block's attributes.
 * @param names  Which of them.
 */
function said( fields: Fields, names: string[] ): Fields {
	return Object.fromEntries(
		names
			.filter(
				( name ) =>
					fields[ name ] !== undefined &&
					fields[ name ] !== '' &&
					fields[ name ] !== false
			)
			.map( ( name ) => [ name, fields[ name ] ] )
	);
}

const text = ( value: unknown ): string => String( value ?? '' );
const STYLE = [ 'align', 'color', 'background' ];

function toPiece( { name, attributes, innerBlocks }: Block, empty: boolean ) {
	const fields = attributes as Fields;
	const type = name.replace( EMAIL_BLOCK, '' ) as EmailPiece[ 'type' ];
	switch ( type ) {
		case 'heading':
			return {
				type,
				text: text( fields.text ),
				level: fields.level === 2 ? 2 : 1,
				...said( fields, STYLE ),
			};
		case 'text':
			return {
				type,
				text: text( fields.text ),
				...( fields.size === 'normal'
					? {}
					: said( fields, [ 'size' ] ) ),
				...said( fields, STYLE ),
			};
		case 'list':
			return {
				type,
				items: innerBlocks
					.map( ( item ) => text( item.attributes.text ) )
					.filter( ( item ) => empty || item.trim() !== '' ),
				...said( fields, [ 'numbered' ] ),
			};
		case 'picture':
			return {
				type,
				image: Number( fields.image ?? 0 ),
				alt: text( fields.alt ),
				width: Number( fields.width ?? 600 ),
				...said( fields, [ 'align', 'to' ] ),
				...( fields.to ? {} : said( fields, [ 'url' ] ) ),
			};
		case 'button':
			return {
				type,
				text: plain( text( fields.text ) ),
				...said( fields, [ 'to' ] ),
				...( fields.to ? {} : said( fields, [ 'url' ] ) ),
				...said( fields, [ 'link', 'align' ] ),
			};
		case 'columns': {
			const widths = fields.widths as ColumnWidths;
			return {
				type,
				columns: innerBlocks.map( ( column ) =>
					toPieces( column.innerBlocks, empty )
				),
				...( widths === 'equal' || innerBlocks.length !== 2
					? {}
					: { widths } ),
			};
		}
		case 'line':
			return { type };
		case 'space':
			return { type, height: Number( fields.height ) };
		case 'part':
			return { type, part: text( fields.part ) };
	}
}

const isEmpty = ( piece: EmailPiece ): boolean =>
	( ( piece.type === 'heading' || piece.type === 'text' ) &&
		piece.text.trim() === '' ) ||
	( piece.type === 'list' && piece.items.length === 0 );

/**
 * What the editor holds as the email's pieces. The empty paragraph one is about to write in is none, unless asked for.
 *
 * @param blocks The editor's blocks.
 * @param empty  Whether texts that say nothing count: for matching each to where it stands.
 */
export function toPieces( blocks: Block[], empty = false ): EmailPiece[] {
	return blocks
		.map( ( one ) => toPiece( one, empty ) as EmailPiece )
		.filter( ( piece ) => empty || ! isEmpty( piece ) );
}
