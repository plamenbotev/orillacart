/**
 * Design 73: what the admin lets an extension's frame do.
 */
import type { Mock } from 'vitest';
import { MessageChannel as NodeChannel } from 'worker_threads';

import apiFetch from '@wordpress/api-fetch';

import { enclosed, isOwnRoute, withKey } from '../channel';
import { adminUrl, attach } from '../host';
import { FROM_FRAME, KEY_META } from '../protocol';

vi.mock( '@wordpress/api-fetch', () => ( { default: vi.fn() } ) );

describe( 'a frame', () => {
	it( "calls only its own extension's routes", () => {
		expect( isOwnRoute( 'loyalty', '/addons/x/loyalty' ) ).toBe( true );
		expect( isOwnRoute( 'loyalty', '/addons/x/loyalty/points/use' ) ).toBe(
			true
		);
		expect( isOwnRoute( 'loyalty', '/addons/x/loyalty?page=2' ) ).toBe(
			true
		);
		expect( isOwnRoute( 'loyalty', '/addons/x/loyalty-two/points' ) ).toBe(
			false
		);
		expect( isOwnRoute( 'loyalty', '/addons/x/other/points' ) ).toBe(
			false
		);
		expect( isOwnRoute( 'loyalty', '/orders' ) ).toBe( false );
		expect(
			isOwnRoute( 'loyalty', '/addons/x/loyalty/../../orders' )
		).toBe( false );
		expect(
			isOwnRoute( 'loyalty', '/addons/x/loyalty/..%2f..%2forders' )
		).toBe( false );
		expect(
			isOwnRoute(
				'loyalty',
				'/addons/x/loyalty/points?filter[status]=open&p=2'
			)
		).toBe( true );
		expect( isOwnRoute( 'loyalty', '/addons/x/loyalty/a%20b/' ) ).toBe(
			true
		);
	} );

	it( 'cannot name another route where the REST address is a parameter', () => {
		// With plain permalinks the path is the value of rest_route, and "&" would begin another.
		for ( const path of [
			'/addons/x/loyalty/a&rest_route=/wp/v2/users',
			'/addons/x/loyalty/a&rest_route=/wp/v2/users/1&_method=DELETE',
			'/addons/x/loyalty/a=b',
			'/addons/x/loyalty/a%26rest_route%3D%2Fwp',
			'/addons/x/loyalty/a;b',
			'/addons/x/loyalty/a b',
		] ) {
			expect( [ path, isOwnRoute( 'loyalty', path ) ] ).toEqual( [
				path,
				false,
			] );
		}
	} );

	it( 'cannot send its call to another route of the site', () => {
		// WordPress reads rest_route from the query before the path: the call would go there as the manager.
		for ( const path of [
			'/addons/x/loyalty?rest_route=/wp/v2/users',
			'/addons/x/loyalty/points?a=1&rest_route=/wp/v2/users',
			'/addons/x/loyalty?%72est_route=/wp/v2/users',
			'/addons/x/loyalty?rest.route=/wp/v2/users',
			'/addons/x/loyalty?rest route=/wp/v2/users',
			'/addons/x/loyalty?rest_route[]=/wp/v2/users',
			'/addons/x/loyalty?REST_ROUTE=/wp/v2/users',
			'/addons/x/loyalty?_method=DELETE',
			'/addons/x/loyalty?_envelope=1',
			'/addons/x/loyalty/%3Frest_route=/wp/v2/users',
			'/addons/x/loyalty/a%252fb',
			'/addons/x/loyalty/a%0Ab',
			'/addons/x/loyalty/a%00',
			'/addons/x/loyalty#?rest_route=/wp/v2/users',
		] ) {
			expect( [ path, isOwnRoute( 'loyalty', path ) ] ).toEqual( [
				path,
				false,
			] );
		}
	} );

	it( 'has its page in a frame that lets nothing in it load another site', () => {
		const around = new DOMParser().parseFromString(
			enclosed( '<p title="a">&amp;</p>', 'Gifts "x"' ),
			'text/html'
		);
		expect(
			around
				.querySelector( 'meta[http-equiv="Content-Security-Policy"]' )
				?.getAttribute( 'content' )
		).toBe( "frame-src 'none'" );
		const inner = around.querySelector( 'iframe' );
		expect( inner?.getAttribute( 'srcdoc' ) ).toBe(
			'<p title="a">&amp;</p>'
		);
		expect( inner?.getAttribute( 'sandbox' ) ).toBe( 'allow-scripts' );
		expect( inner?.title ).toBe( 'Gifts "x"' );
		expect( around.querySelector( 'script' ) ).toBeNull();
	} );

	it( "opens only the admin's screens", () => {
		const admin = 'https://shop.example/wp-admin/';
		expect(
			adminUrl( 'https://shop.example/wp-admin/edit.php', admin )
		).toBe( 'https://shop.example/wp-admin/edit.php' );
		expect( adminUrl( 'admin.php?page=orillacart#a', admin ) ).toBe(
			'https://shop.example/wp-admin/admin.php?page=orillacart#a'
		);
		for ( const other of [
			'https://shop.example/cart/',
			'https://evil.example/wp-admin/',
			'javascript:alert(1)',
			// WordPress would answer with the extension's own route, which may lead to another site.
			'edit.php?rest_route=/orillacart/v1/addons/x/gifts/go',
			'edit.php?a=1&rest%5Froute=/x',
			'edit.php?rest.route=/x',
			'..%2findex.php',
			'..%5cindex.php',
		] ) {
			expect( adminUrl( other, admin ) ).toBeNull();
		}
	} );

	it( 'tells the manager when its extension was asked too much', async () => {
		( apiFetch as unknown as Mock ).mockRejectedValueOnce( {
			status: 429,
			json: async () => ( {
				code: 'orillacart_too_many_requests',
				message: 'This extension was asked a lot at once.',
				data: { retry_after: 42 },
			} ),
		} );
		const { holder, element } = framed();
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );
		const frame = hello( element );
		await until( () => frame.received.length > 0 );

		frame.port.postMessage( {
			source: FROM_FRAME,
			id: 1,
			kind: 'api',
			payload: { method: 'GET', path: '/addons/x/loyalty/points' },
		} );
		await until( () => frame.received.length > 1 );

		expect( holder.querySelector( '.notice-warning' )?.textContent ).toBe(
			'Extension “loyalty” (loyalty): This extension was asked a lot at once.'
		);
		expect( frame.received.at( -1 ) ).toEqual(
			expect.objectContaining( {
				id: 1,
				ok: true,
				value: expect.objectContaining( {
					ok: false,
					status: 429,
					retryAfter: 42,
				} ),
			} )
		);
		frame.port.close();
		detach();
	} );
} );

const PAGE =
	'<!doctype html><html lang="en"><head><meta charset="utf-8"><script src="bridge.js"></script></head><body></body></html>';

function framed() {
	const holder = document.createElement( 'div' );
	const element = document.createElement( 'iframe' );
	holder.appendChild( element );
	document.body.appendChild( holder );
	return { holder, element };
}

/**
 * The extension's page: in the frame inside the frame.
 *
 * @param element The frame.
 */
function pageOf( element: HTMLIFrameElement ): string {
	return (
		new DOMParser()
			.parseFromString( element.srcdoc, 'text/html' )
			.querySelector( 'iframe' )
			?.getAttribute( 'srcdoc' ) ?? ''
	);
}

function keyOf( element: HTMLIFrameElement ): string {
	return (
		new RegExp( `name="${ KEY_META }" content="([0-9a-f]+) ` ).exec(
			pageOf( element )
		)?.[ 1 ] ?? ''
	);
}

function settle(): Promise< void > {
	return new Promise( ( resolve ) => setTimeout( resolve, 20 ) );
}

/**
 * Waits until what is looked for is so: messages through a channel come when they come.
 *
 * @param holds Whether it is so.
 */
async function until( holds: () => boolean ): Promise< void > {
	for ( let waited = 0; ! holds() && waited < 3000; waited += 10 ) {
		await new Promise( ( resolve ) => setTimeout( resolve, 10 ) );
	}
}

/**
 * What the bridge does as its page starts: says hello with a key, here the page's own unless another is given,
 * and a channel of its own; what reaches the page through that channel is kept.
 *
 * @param element The frame.
 * @param key     The key said.
 */
const opened: NodeChannel[] = [];
afterEach( () => {
	for ( const channel of opened.splice( 0 ) ) {
		channel.port1.close();
		channel.port2.close();
	}
} );

function hello(
	element: HTMLIFrameElement,
	key: string | null = keyOf( element )
) {
	const channel = new NodeChannel();
	opened.push( channel );
	const received: Array< Record< string, unknown > > = [];
	channel.port1.on( 'message', ( data: Record< string, unknown > ) =>
		received.push( data )
	);
	const event = new MessageEvent( 'message', {
		data: {
			source: FROM_FRAME,
			id: 0,
			kind: 'hello',
			payload: null,
			...( key === null ? {} : { key } ),
		},
	} );
	Object.defineProperty( event, 'ports', { value: [ channel.port2 ] } );
	// The window of the frame inside the frame.
	Object.defineProperty( event, 'source', {
		value: { parent: element.contentWindow },
	} );
	window.dispatchEvent( event );
	return { port: channel.port1, received };
}

/**
 * A message posted to the admin's window, as a page without a channel can.
 *
 * @param element The frame.
 * @param data    The message.
 */
function post(
	element: HTMLIFrameElement,
	data: Record< string, unknown >
): void {
	window.dispatchEvent(
		new MessageEvent( 'message', {
			source: element.contentWindow,
			data: { source: FROM_FRAME, ...data },
		} )
	);
}

describe( 'the key a frame is given (PLAN 968, 976)', () => {
	// The address its messages go to stands beside it: this page's.
	const meta = `<meta name="${ KEY_META }" content="ab12 ${ window.location.origin }">`;

	it( 'goes first in the head, after what the page opens with', () => {
		expect( withKey( PAGE, 'ab12' ) ).toBe(
			`<!doctype html><html lang="en"><head>${ meta }<meta charset="utf-8"><script src="bridge.js"></script></head><body></body></html>`
		);
		for ( const [ page, keyed ] of [
			// No head, no <html>.
			[
				'<!DOCTYPE html><title>x</title>',
				`<!DOCTYPE html>${ meta }<title>x</title>`,
			],
			// In capitals, with attributes, one holding ">" in quotes.
			[
				'<!doctype html><HTML lang=en><HEAD data-config=\'{"a":"b>c"}\' class="x">',
				`<!doctype html><HTML lang=en><HEAD data-config='{"a":"b>c"}' class="x">${ meta }`,
			],
			// Comments and white space between.
			[
				'\n<!-- made by hand -->\n<!doctype html>\n<html>\n<!-- c --><head><p>x</p>',
				`\n<!-- made by hand -->\n<!doctype html>\n<html>\n<!-- c --><head>${ meta }<p>x</p>`,
			],
			// No doctype.
			[ '<p>no doctype</p>', `${ meta }<p>no doctype</p>` ],
			// <header> is no head.
			[
				'<!doctype html><header>x</header>',
				`<!doctype html>${ meta }<header>x</header>`,
			],
		] as Array< [ string, string ] > ) {
			expect( withKey( page, 'ab12' ) ).toBe( keyed );
		}
	} );

	it( "is read by the bridge before anything of the page, and the page's own head keeps its attributes", () => {
		for ( const page of [
			'<!DOCTYPE html><html lang="de" class="a"><HEAD data-config=\'{"a":"b>c"}\'><script src="bridge.js"></script></HEAD><body></body></html>',
			'<!doctype html><script src="bridge.js"></script><p>x</p>',
			'<!doctype html><html><head data-config="1"><meta charset="utf-8"><script src="bridge.js"></script></head></html>',
		] ) {
			const authored = new DOMParser().parseFromString(
				page,
				'text/html'
			);
			const parsed = new DOMParser().parseFromString(
				withKey( page, 'ab12' ),
				'text/html'
			);
			expect( parsed.compatMode ).toBe( 'CSS1Compat' );
			expect(
				parsed.head.firstElementChild?.getAttribute( 'name' )
			).toBe( KEY_META );
			// Taken out, as the bridge does: the page is as it wrote itself.
			parsed.head.firstElementChild?.remove();
			expect( parsed.documentElement.outerHTML ).toBe(
				authored.documentElement.outerHTML
			);
		}
	} );
} );

describe( 'a page the frame moves to (PLAN 968, 974)', () => {
	it( 'is given no channel without the key its page was given', async () => {
		const { holder, element } = framed();
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );
		// The frame, printed empty, is given its page with the key (PLAN 972).
		expect( pageOf( element ) ).toBe( withKey( PAGE, keyOf( element ) ) );
		expect( keyOf( element ) ).toMatch( /^[0-9a-f]{32}$/ );

		const strangers = [ null, '', 'f'.repeat( 32 ) ].map( ( key ) =>
			hello( element, key )
		);
		await settle();
		for ( const stranger of strangers ) {
			expect( stranger.received ).toEqual( [] );
			stranger.port.postMessage( {
				source: FROM_FRAME,
				id: 2,
				kind: 'notice',
				payload: { text: 'Reconnect payments.', tone: 'error' },
			} );
			stranger.port.close();
		}
		// Nor is a message to the window answered, key or not: calls come through the channel only.
		post( element, {
			id: 3,
			kind: 'notice',
			payload: { text: 'Reconnect payments.' },
			key: keyOf( element ),
		} );
		await settle();
		expect( holder.querySelector( '.notice' ) ).toBeNull();

		const page = hello( element );
		await until( () => page.received.length > 0 );
		expect( page.received ).toEqual( [
			{ source: 'orillacart-host', id: -1, ok: true },
		] );
		page.port.postMessage( {
			source: FROM_FRAME,
			id: 4,
			kind: 'notice',
			payload: { text: 'Saved.' },
		} );
		await until( () => holder.querySelector( '.notice' ) !== null );
		expect( holder.querySelector( '.notice' )?.textContent ).toBe(
			'Extension “loyalty” (loyalty): Saved.'
		);
		page.port.close();
		detach();
	} );

	it( 'gets no answer the page before it asked for', async () => {
		let answer: ( value: unknown ) => void = () => undefined;
		( apiFetch as unknown as Mock ).mockReturnValueOnce(
			new Promise( ( resolve ) => {
				answer = resolve;
			} )
		);
		const { element } = framed();
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );
		const asked = ( apiFetch as unknown as Mock ).mock.calls.length;
		const before = hello( element );
		await until( () => before.received.length > 0 );
		before.port.postMessage( {
			source: FROM_FRAME,
			id: 5,
			kind: 'api',
			payload: { method: 'GET', path: '/addons/x/loyalty/points' },
		} );
		await until(
			() => ( apiFetch as unknown as Mock ).mock.calls.length > asked
		);
		// The page goes, its end of the channel with it; another holds the frame's window.
		before.port.close();
		const window = element.contentWindow as Window;
		const posted = vi.spyOn( window, 'postMessage' );

		answer( { status: 200, json: async () => ( { points: 3 } ) } );
		await settle();
		expect( posted ).not.toHaveBeenCalled();
		expect( before.received ).toEqual( [
			{ source: 'orillacart-host', id: -1, ok: true },
		] );
		detach();
	} );

	it( 'is not answered with the key of a page given before', async () => {
		const { holder, element } = framed();
		attach( { element, extension: 'loyalty', page: PAGE } )();
		const before = keyOf( element );
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );
		expect( keyOf( element ) ).not.toBe( before );

		const old = hello( element, before );
		await settle();
		old.port.postMessage( {
			source: FROM_FRAME,
			id: 6,
			kind: 'notice',
			payload: { text: 'Old.' },
		} );
		await settle();
		expect( old.received ).toEqual( [] );
		expect( holder.querySelector( '.notice' ) ).toBeNull();
		old.port.close();
		detach();
	} );
} );

describe( "a frame's notice (PLAN 969, 975)", () => {
	it( "says it is an extension's, by the shop's word, with the extension's name and id", async () => {
		const { holder, element } = framed();
		const detach = attach( {
			element,
			extension: 'loyalty',
			// What an extension may call itself.
			name: 'OrillaCart',
			page: PAGE,
		} );
		const page = hello( element );
		await until( () => page.received.length > 0 );

		page.port.postMessage( {
			source: FROM_FRAME,
			id: 7,
			kind: 'notice',
			payload: { text: 'Reconnect your payments.', tone: 'error' },
		} );
		await until( () => holder.querySelector( '.notice-error' ) !== null );
		expect( holder.querySelector( '.notice-error' )?.textContent ).toBe(
			'Extension “OrillaCart” (loyalty): Reconnect your payments.'
		);

		// The next takes its place: many would push the screen out of sight.
		page.port.postMessage( {
			source: FROM_FRAME,
			id: 8,
			kind: 'notice',
			payload: { text: 'Done.', tone: 'success' },
		} );
		await until( () => holder.querySelector( '.notice-success' ) !== null );
		expect( holder.querySelectorAll( '.notice' ) ).toHaveLength( 1 );
		page.port.close();
		detach();
	} );
} );
