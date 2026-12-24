import type { EmailContent, EmailPiece } from '../api';
import { toBlocks, toPieces } from '../blocks';
import {
	byLocale,
	type EmailDraft,
	putBack,
	textsOf,
	unfinished,
	withTexts,
	wordsOf,
} from '../pieces';
import { getBlockVariations } from '@wordpress/blocks';
import { offerParts, registerEmailBlocks } from '../registered';

const PIECES: EmailPiece[] = [
	{
		type: 'heading',
		text: 'Hello <em>{first_name}</em>',
		level: 2,
		align: 'center',
		color: '#aa0000',
	},
	{ type: 'text', text: 'Some words', size: 'large', background: '#eeeeee' },
	{ type: 'list', items: [ 'One', 'Two' ], numbered: true },
	{
		type: 'picture',
		image: 5,
		alt: 'Our lamps',
		width: 300,
		align: 'right',
		url: 'https://shop.test/',
	},
	{
		type: 'columns',
		columns: [
			[
				{
					type: 'button',
					text: 'Fish & <chips>',
					to: 'pay',
					link: true,
				},
			],
			[ { type: 'part', part: 'order-items' } ],
		],
		widths: 'wide_last',
	},
	{ type: 'line' },
	{ type: 'space', height: 40 },
];

const draft = ( pieces: EmailPiece[] ): EmailDraft => ( {
	subject: 'Order {order_number}',
	pieces,
	translations: {},
} );

beforeAll( registerEmailBlocks );

it( 'gives back every piece as it came through the editor', () => {
	expect( toPieces( toBlocks( PIECES ) ) ).toEqual( PIECES );
} );

it( 'leaves out what says nothing, unless each is to be matched to its place', () => {
	const blocks = toBlocks( [
		{ type: 'text', text: '' },
		{ type: 'list', items: [ 'One', '' ] },
		{ type: 'text', text: 'Hi' },
	] );
	expect( toPieces( blocks ) ).toEqual( [
		{ type: 'list', items: [ 'One' ] },
		{ type: 'text', text: 'Hi' },
	] );
	expect( textsOf( toPieces( blocks, true ) ) ).toEqual( [
		'',
		'One',
		'',
		'Hi',
	] );
} );

it( 'finds and changes the words, those in columns too', () => {
	expect( textsOf( PIECES ) ).toEqual( [
		'Hello <em>{first_name}</em>',
		'Some words',
		'One',
		'Two',
		'Our lamps',
		'Fish & <chips>',
	] );
	expect(
		textsOf( withTexts( PIECES, ( text ) => text.toUpperCase() ) )
	).toContain( 'FISH & <CHIPS>' );
} );

it( 'sends the words in other languages of the texts the email still has', () => {
	const translations = byLocale( [
		{ text: 'Some words', locale: 'de_DE', words: 'Worte' },
		{ text: 'Gone', locale: 'de_DE', words: 'Weg' },
		{ text: 'One', locale: 'de_DE', words: ' ' },
	] );
	expect( wordsOf( { ...draft( PIECES ), translations } ) ).toEqual( [
		{ text: 'Some words', locale: 'de_DE', words: 'Worte' },
	] );
} );

it( 'says what is not finished', () => {
	expect( unfinished( draft( PIECES ) ) ).toEqual( [] );
	expect(
		unfinished( {
			...draft( [
				{
					type: 'columns',
					columns: [
						[ { type: 'picture', image: 0, alt: '', width: 600 } ],
						[
							{ type: 'button', text: 'Pay' },
							{ type: 'button', text: '', to: 'pay' },
						],
					],
				},
			] ),
			subject: ' ',
		} )
	).toEqual( [
		'Write a subject.',
		'Choose an image for the empty picture, or remove it.',
		'Choose where the button “Pay” goes.',
		'Write what the empty button says, or remove it.',
	] );
} );

it( 'names the extension beside a part it brings', () => {
	const part = { help: '', extension: null };
	offerParts( [
		{ ...part, name: 'order-items', label: 'Items' },
		{
			...part,
			name: 'add-on-loyalty_points',
			label: 'Points',
			extension: 'Loyalty',
		},
	] );
	expect(
		( getBlockVariations( 'orillacart-email/part' ) ?? [] ).map(
			( { title } ) => title
		)
	).toEqual( [ 'Items', 'Points – Loyalty' ] );
	const piece: EmailPiece[] = [
		{ type: 'part', part: 'add-on-loyalty_points' },
	];
	expect( toPieces( toBlocks( piece ) ) ).toEqual( piece );
} );

it( 'names what comes at the end of the email because it lacks it', () => {
	const content = {
		parts: [
			{ name: 'legal-texts', label: 'Terms', help: '', extension: null },
		],
		places: [ { name: 'link', label: 'The link', extension: null } ],
		values: [ { name: 'note', label: 'The note', extension: null } ],
		needs_parts: [ 'legal-texts' ],
		needs_places: [ 'link' ],
		needs_values: [ 'note' ],
	} as unknown as EmailContent;
	expect( putBack( draft( [] ), content ) ).toEqual( [
		'Terms',
		'Button: The link',
		'The note',
	] );
	expect(
		putBack(
			draft( [
				{ type: 'text', text: 'Note: {note}' },
				{ type: 'part', part: 'legal-texts' },
				{ type: 'button', text: 'Go', to: 'link' },
			] ),
			content
		)
	).toEqual( [] );
} );
