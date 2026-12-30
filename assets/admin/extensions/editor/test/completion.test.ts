import { CompletionContext } from '@codemirror/autocomplete';
import { EditorState } from '@codemirror/state';

import type { Reference } from '../../api';
import { localNames, ocsCompletion } from '../completion';
import { toDiagnostics } from '../diagnostics';
import { explain, suggestTag } from '../suggest';

const reference: Reference = {
	language: '',
	declarations: {
		'slot "name" { template, assets } fn(context)': 'a place in a page',
		'order_column "id" { label }, product_column "id" { label }':
			'columns of the exports',
	},
	functions: [
		{
			name: 'money',
			summary: 'a money value',
			arguments: [ 1, 2 ],
			needs: null,
		},
		{
			name: 'shop.orders.find',
			summary: 'the order',
			arguments: [ 1, 1 ],
			needs: 'orders:read',
		},
		{
			name: 'shop.orders.mark',
			summary: 'marks',
			arguments: [ 2, 2 ],
			needs: 'orders:write',
		},
		{
			name: 'http.get',
			summary: 'a GET',
			arguments: [ 1, 2 ],
			needs: 'http',
		},
		{
			name: 'objects.*.query',
			summary: 'records',
			arguments: [ 1, 1 ],
			needs: null,
		},
	],
	filters: [ 'upper', 'lower' ],
	tests: [ 'defined', 'empty' ],
	keywords: [ 'let', 'fn', 'return' ],
	events: {
		order_paid: 'the money came',
		person_erased: 'a person is erased',
	},
	addon_events: { addon_points_earned: "an add-on's" },
	slots: { cart_after: '[]', product_after_details: '[product id]' },
	templates: {
		'{{ name }}, {{ order.total }}': 'a value',
		'{{#items}}…{{/items}}': 'a section',
	},
};

function complete( text: string, explicit = false ) {
	const state = EditorState.create( { doc: text } );
	const context = new CompletionContext( state, text.length, explicit );
	const result = ocsCompletion( reference )( context );
	return result ? result.options.map( ( option ) => option.label ) : null;
}

describe( 'ocsCompletion', () => {
	it( 'offers filters after a pipe and tests after is', () => {
		expect( complete( 'let x = name|' ) ).toEqual( [ 'upper', 'lower' ] );
		expect( complete( 'let x = name|up' ) ).toEqual( [ 'upper', 'lower' ] );
		expect( complete( 'if x is not ' ) ).toEqual( [ 'defined', 'empty' ] );
	} );

	it( 'walks the namespaces of the host functions', () => {
		expect( complete( 'let o = shop.' ) ).toEqual( [ 'shop.orders' ] );
		expect( complete( 'let o = shop.orders.f' ) ).toEqual( [
			'shop.orders.find',
			'shop.orders.mark',
		] );
	} );

	it( 'completes the object kinds the buffer declares', () => {
		expect(
			complete(
				'object "ticket" { fields: { a: text } }\nfn f() { return objects.'
			)
		).toEqual( [ 'objects.ticket' ] );
		expect(
			complete(
				'object "ticket" { fields: { a: text } }\nfn f() { return objects.ticket.'
			)
		).toEqual( [ 'objects.ticket.query' ] );
	} );

	it( 'offers keywords, namespaces, builtins and the local names for a bare word', () => {
		const options =
			complete(
				'fn total(items, rate) {\n  let sum = 0\n  for item in items { sum = s'
			) ?? [];
		expect( options ).toEqual(
			expect.arrayContaining( [
				'let',
				'money',
				'shop',
				'http',
				'objects',
				'items',
				'rate',
				'sum',
				'item',
				'total',
			] )
		);
		expect( options ).not.toContain( 'extension' );
		expect( complete( '' ) ).toBeNull();
		expect( complete( '', true ) ).toEqual(
			expect.arrayContaining( [ 'extension', 'settings', 'fn' ] )
		);
	} );
} );

describe( 'declarations', () => {
	it( 'offers what a declaration may say, inside its own block only', () => {
		const slot = [ 'template', 'assets', 'theme', 'height', 'meanwhile' ];
		expect( complete( 'slot "cart_after" { t' ) ).toEqual( slot );
		expect(
			complete(
				'slot "cart_after" {\n  template: "a.html", # {\n  assets: ["a.js"]\n  th'
			)
		).toEqual( slot );
		for ( const elsewhere of [
			'slot "cart_after" { template: t',
			'slot "cart_after" { template: "a.html" } fn(context) {\n  t',
			'slot "cart_after" { assets: ["a.js",\n  t',
		] ) {
			expect( complete( elsewhere ) ).toContain( 'let' );
		}
	} );

	it( 'offers the functions and blocks of one, and the functions alone after fn', () => {
		expect( complete( 'site_block "film" {\n  r' ) ).toEqual(
			expect.arrayContaining( [ 'template', 'editor', 'render' ] )
		);
		expect( complete( 'site_block "film" {\n  fn r' ) ).toEqual( [
			'render',
		] );
		expect( complete( 'shipping_method "post" {\n  s' ) ).toEqual(
			expect.arrayContaining( [ 'settings', 'quote' ] )
		);
	} );

	it( 'knows the kinds the shop has', () => {
		expect( complete( 'a' ) ).toEqual(
			expect.arrayContaining( [ 'admin_page', 'site_block', 'pattern' ] )
		);
		expect( complete( 't' ) ).not.toContain( 'template_data' );
	} );

	it( 'offers the events after on, and what may follow one', () => {
		const events = [ 'order_paid', 'person_erased', 'addon_points_earned' ];
		expect( complete( 'on ' ) ).toEqual( events );
		expect( complete( 'let a = 1\non pers' ) ).toEqual( events );
		expect( complete( 'on addon_po' ) ).toEqual( events );
		expect( complete( 'on order_paid ' ) ).toEqual( [ 'fn(event)' ] );
		// Alone it may say that nothing is kept.
		for ( const text of [ 'on person_erased ', 'on person_erased no' ] ) {
			expect( complete( text ) ).toEqual( [ 'nothing', 'fn(event)' ] );
		}
		expect( complete( 'on person_erased fn(event) { r' ) ).toContain(
			'return'
		);
		expect( complete( 'let on = pers' ) ).not.toContain( 'person_erased' );
	} );

	it( 'offers what fields stand on', () => {
		expect( complete( 'fields ' ) ).toEqual( [ 'on' ] );
		expect( complete( 'fields o' ) ).toEqual( [ 'on' ] );
		for ( const text of [ 'fields on ', 'fields on o' ] ) {
			expect( complete( text ) ).toEqual( [
				'product',
				'order',
				'customer',
			] );
		}
	} );

	it( 'offers the types where settings and fields are declared, and nothing for their names', () => {
		const setting = [ 'text', 'secret', 'boolean', 'number', 'choice' ];
		for ( const [ block, types ] of [
			[ 'settings {\n  ', setting ],
			[ 'settings {\nkey: text\n', setting ],
			[ 'payment_gateway "a" {\n  name: "A"\n  settings {\n  ', setting ],
			[ 'object "a" {\n  fields: { ', [ 'text', 'money', 'datetime' ] ],
			[ 'fields on order {\n  ', [ 'text', 'money', 'customer' ] ],
			[ 'site_block "a" {\n  settings: { ', [ 'text', 'image', 'list' ] ],
			[
				'site_block "a" {\n  settings: { slides: list { label: "S", fields: { ',
				[ 'text', 'image' ],
			],
		] as Array< [ string, string[] ] > ) {
			expect( complete( `${ block }g` ) ).toEqual( [] );
			expect( complete( `${ block }gift: ` ) ).toEqual(
				expect.arrayContaining( types )
			);
			expect(
				complete( `${ block }a: text { label: "A, {" }, b: t` )
			).toEqual( expect.arrayContaining( types ) );
			expect( complete( `${ block }gift: t` ) ).not.toContain( 'let' );
		}
		expect( complete( 'site_block "a" { settings: { a: t' ) ).not.toContain(
			'secret'
		);
		expect(
			complete( 'site_block "a" { settings: { a: list { fields: { b: t' )
		).not.toContain( 'list' );
	} );

	it( 'offers what a type may say of itself, in its own braces', () => {
		expect( complete( 'fields on order {\n  gift: text { l' ) ).toEqual( [
			'label',
			'help',
			'required',
			'default',
			'longest',
			'readonly',
			'column',
			'shared',
		] );
		expect(
			complete( 'fields on product { a: choice { label: "A", o' )
		).toEqual( expect.arrayContaining( [ 'of', 'filter' ] ) );
		expect( complete( 'fields on product { a: map { f' ) ).not.toContain(
			'filter'
		);
		expect( complete( 'object "a" { fields: { b: text { r' ) ).toEqual( [
			'required',
			'default',
			'longest',
		] );
		expect( complete( 'settings {\n  key: secret { g' ) ).toContain(
			'goes_with'
		);
		expect( complete( 'settings {\n  key: text { ' ) ).toBeNull();
		expect( complete( 'settings {\n  key: text { ', true ) ).toContain(
			'label'
		);
	} );

	it( 'leaves the values, the texts and the code around them alone', () => {
		for ( const elsewhere of [
			'fields on order { a: boolean { default: t',
			'fields on order { a: text { label: "Gift, w',
			'fields on order { a: choice { of: ["b", c',
			'fields on order { a: text }\nfn f() {\n  l',
			'test "a" { settings: { a: t',
			'payment_gateway "a" {\n  settings { a: text }\n  fn start(session, settings) {\n  l',
		] ) {
			expect( complete( elsewhere ) ).toContain( 'let' );
		}
	} );

	it( 'offers the slots by name', () => {
		expect( complete( 'slot "cart' ) ).toEqual( [
			'cart_after',
			'product_after_details',
		] );
	} );
} );

describe( 'explain', () => {
	it( 'says what a function and a declaration are', () => {
		const line = '  shop.orders.find(1)';
		expect( explain( reference, line, line, 8 ) ).toEqual( {
			title: 'shop.orders.find · 1 arg · needs orders:read',
			body: 'the order',
			start: 2,
			end: 18,
		} );
		expect(
			explain( reference, '', 'product_column "x" {', 3 )?.body
		).toBe( 'columns of the exports' );
		expect( explain( reference, '', 'let slot = 1', 5 ) ).toBeNull();
	} );
} );

describe( 'suggestTag', () => {
	it( "offers a template's tags after two braces", () => {
		expect(
			suggestTag( reference, '<li>{{#' )?.items.map(
				( item ) => item.insert
			)
		).toEqual( [ '{{ name }}', '{{#items}}{{/items}}' ] );
		expect( suggestTag( reference, '<li>{{#' )?.replace ).toBe( 3 );
		expect( suggestTag( reference, '<li>{' ) ).toBeNull();
	} );
} );

describe( 'localNames', () => {
	it( 'finds variables, parameters, functions and object kinds', () => {
		expect(
			localNames(
				'object "a" {}\nfn f(x, y) {\n  let z = 1\n  for k, v in x {}\n  try {} catch e {}\n}\nlet w = fn(q) { return q }'
			)
		).toEqual( {
			variables: [ 'z', 'w', 'k', 'v', 'x', 'y', 'q', 'e' ],
			functions: [ 'f' ],
			objects: [ 'a' ],
		} );
	} );
} );

describe( 'toDiagnostics', () => {
	it( 'places a finding on its line from its column to the end of the name there', () => {
		const state = EditorState.create( {
			doc: 'fn f() {\n  return nothing()\n}\n',
		} );
		expect(
			toDiagnostics( state, [
				{
					file: 'main.ocs',
					line: 2,
					column: 10,
					message: 'Unknown name "nothing"',
				},
			] )
		).toEqual( [
			{
				from: 18,
				to: 25,
				severity: 'error',
				message: 'Unknown name "nothing"',
			},
		] );
		expect(
			toDiagnostics( state, [
				{
					file: 'main.ocs',
					line: 9,
					column: 1,
					message: 'past the end',
				},
			] )
		).toEqual( [] );
	} );
} );
