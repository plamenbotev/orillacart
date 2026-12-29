/**
 * Design 93: a preview's frame draws and shows a notice; what it asks of the shop is not done, and is said.
 */
import type { Mock } from 'vitest';
import apiFetch from '@wordpress/api-fetch';

import { attach } from '../channel';
import { preview, type Said } from '../preview';

vi.mock( '@wordpress/api-fetch' );
vi.mock( '../channel', () => ( {
	attach: vi.fn( () => () => undefined ),
} ) );

describe( "a preview's frame", () => {
	let said: Said[];
	const ask = ( kind: string, payload: unknown = null ) =>
		( attach as Mock ).mock.lastCall?.[ 0 ].answer( {
			kind,
			payload,
		} satisfies { kind: string; payload: unknown } ) as Promise< unknown >;

	beforeEach( () => {
		said = [];
		preview( document.createElement( 'iframe' ), '<p>x</p>', ( line ) =>
			said.push( line )
		);
	} );

	it( 'passes Escape on to the dialog around it', () => {
		const closed = vi.fn();
		preview(
			document.createElement( 'iframe' ),
			'',
			() => undefined,
			closed
		);
		( attach as Mock ).mock.lastCall?.[ 0 ].escaped();
		expect( closed ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'shows a notice', async () => {
		await ask( 'notice', { text: 'Saved.' } );
		expect( said ).toEqual( [ { kind: 'notice', text: 'Saved.' } ] );
	} );

	it( 'calls no route and fills no cart', async () => {
		expect(
			await ask( 'api', { method: 'POST', path: '/addons/x/a/b' } )
		).toMatchObject( { ok: false, code: 'orillacart_preview' } );
		expect( await ask( 'cart.add', { product_id: 1 } ) ).toMatchObject( {
			ok: false,
		} );
		expect( apiFetch ).not.toHaveBeenCalled();
		expect( said.map( ( line ) => line.kind ) ).toEqual( [
			'not-done',
			'not-done',
		] );
	} );

	it.each( [
		'navigate',
		'copy',
		'save',
		'frames.tell',
		'keep',
		'kept',
		'media',
		'block.set',
		'unheard.of',
	] )( 'refuses %s and says so', async ( kind ) => {
		await expect( ask( kind, { url: '/' } ) ).rejects.toThrow(
			'Nothing is done in a preview.'
		);
		expect( said ).toHaveLength( 1 );
	} );
} );
