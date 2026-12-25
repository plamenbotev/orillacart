/**
 * Design 83: what an extension's editing screen reads and sets of its block.
 */
import { settingsOf, toSet, type SiteBlockSetting } from '../settings';

const setting = (
	key: string,
	type: SiteBlockSetting[ 'type' ],
	more: Partial< SiteBlockSetting > = {}
): SiteBlockSetting => ( {
	key,
	label: key,
	type,
	help: '',
	choices: {},
	...more,
} );

const SETTINGS = [
	setting( 'title', 'text' ),
	setting( 'tone', 'choice', { choices: { info: 'Info' } } ),
	setting( 'size', 'number' ),
	setting( 'picture', 'image' ),
	setting( 'open', 'boolean' ),
	setting( 'accent', 'color' ),
	setting( 'tabs', 'list', { fields: [ setting( 'name', 'text' ) ] } ),
];

it( "reads the block's settings, and nothing WordPress keeps beside them", () => {
	expect(
		settingsOf( SETTINGS, {
			title: 'Hello',
			align: 'wide',
			style: { spacing: {} },
			tabs: [ { name: 'One', other: 1 } ],
		} )
	).toEqual( { title: 'Hello', tabs: [ { name: 'One' } ] } );
} );

it( 'sets what is of its kind, and leaves alone what is not', () => {
	expect(
		toSet( SETTINGS, {
			title: { html: '<b>' },
			tone: 'constructor',
			size: Infinity,
			picture: -1,
			open: 'yes',
			accent: 'url(x)',
			tabs: 'all',
			className: 'x',
		} )
	).toEqual( {} );
	expect(
		toSet( SETTINGS, {
			title: 'x'.repeat( 3000 ),
			tone: 'info',
			size: 2.5,
			picture: 7,
			open: false,
			accent: '#1e40af',
			tabs: Array.from( { length: 60 }, () => ( { name: 'a' } ) ),
		} )
	).toEqual( {
		title: 'x'.repeat( 2000 ),
		tone: 'info',
		size: 2.5,
		picture: 7,
		open: false,
		accent: '#1e40af',
		tabs: Array.from( { length: 50 }, () => ( { name: 'a' } ) ),
	} );
} );

it( 'takes a setting away', () => {
	const next = toSet( SETTINGS, { title: null, size: undefined } );
	expect( Object.keys( next ) ).toEqual( [ 'title', 'size' ] );
	expect( next.title ).toBeUndefined();
} );
