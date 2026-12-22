import { readFileSync } from 'node:fs';
import { join } from 'node:path';

import { CompletionContext } from '@codemirror/autocomplete';
import { EditorState } from '@codemirror/state';

import { browserCompletion } from '../browser';

const ROUTES = [
	{ method: 'POST', path: '/points/use', who: 'account' },
	{ method: 'GET', path: '/overdue', who: 'manager' },
];

function complete( text: string, explicit = false ) {
	const state = EditorState.create( { doc: text } );
	return browserCompletion( ROUTES )(
		new CompletionContext( state, text.length, explicit )
	);
}

describe( 'browserCompletion', () => {
	it( "offers the extension's routes and what its frame may call for a word being typed", () => {
		const result = complete( 'const r = await orill' );
		expect( result ).not.toBeNull();
		expect( result?.from ).toBe( 'const r = await '.length );
		const labels = result?.options.map( ( option ) => option.label ) ?? [];
		expect( labels.slice( 0, 3 ) ).toEqual( [
			'POST /points/use',
			'GET /overdue',
			'orillacart.api',
		] );
		expect( labels ).toContain( 'orillacart.cart.add' );
	} );

	it( 'names every call the worker gives', () => {
		const worker = readFileSync(
			join( __dirname, '../../../extension-frame/worker.ts' ),
			'utf8'
		);
		const given = /scope\.orillacart = \{([\s\S]*?)\n\t\};/.exec( worker );
		const names = [
			...( given?.[ 1 ] ?? '' ).matchAll( /^\t\t([a-z]+):/gm ),
		].map( ( match ) => match[ 1 ] );
		expect( names ).toContain( 'api' );
		const labels =
			complete( 'o' )?.options.map(
				( option ) => option.label.split( '.' )[ 1 ]
			) ?? [];
		expect( names.filter( ( name ) => ! labels.includes( name ) ) ).toEqual(
			[]
		);
	} );

	it( 'offers nothing between words unless asked', () => {
		expect( complete( 'const r = ' ) ).toBeNull();
		expect( complete( 'const r = ', true ) ).not.toBeNull();
	} );
} );
