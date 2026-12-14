/**
 * Design 73: what the admin lets an extension's frame do.
 */
import apiFetch from '@wordpress/api-fetch';

import { attach, isAdminUrl, isOwnRoute, withKey } from '../host';
import { FROM_FRAME, KEY_META } from '../protocol';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

describe( 'a frame', () => {
	it( "calls only its own extension's routes", () => {
		expect( isOwnRoute( 'loyalty', '/x/loyalty' ) ).toBe( true );
		expect( isOwnRoute( 'loyalty', '/x/loyalty/points/use' ) ).toBe( true );
		expect( isOwnRoute( 'loyalty', '/x/loyalty?page=2' ) ).toBe( true );
		expect( isOwnRoute( 'loyalty', '/x/loyalty-two/points' ) ).toBe(
			false
		);
		expect( isOwnRoute( 'loyalty', '/x/other/points' ) ).toBe( false );
		expect( isOwnRoute( 'loyalty', '/orders' ) ).toBe( false );
		expect( isOwnRoute( 'loyalty', '/x/loyalty/../../orders' ) ).toBe(
			false
		);
		expect( isOwnRoute( 'loyalty', '/x/loyalty/..%2f..%2forders' ) ).toBe(
			false
		);
		expect(
			isOwnRoute( 'loyalty', '/x/loyalty/points?filter[status]=open&p=2' )
		).toBe( true );
		expect( isOwnRoute( 'loyalty', '/x/loyalty/a%20b/' ) ).toBe( true );
	} );

	it( 'cannot name another route where the REST address is a parameter', () => {
		// With plain permalinks the path is the value of rest_route, and "&" would begin another.
		for ( const path of [
			'/x/loyalty/a&rest_route=/wp/v2/users',
			'/x/loyalty/a&rest_route=/wp/v2/users/1&_method=DELETE',
			'/x/loyalty/a=b',
			'/x/loyalty/a%26rest_route%3D%2Fwp',
			'/x/loyalty/a;b',
			'/x/loyalty/a b',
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
			'/x/loyalty?rest_route=/wp/v2/users',
			'/x/loyalty/points?a=1&rest_route=/wp/v2/users',
			'/x/loyalty?%72est_route=/wp/v2/users',
			'/x/loyalty?rest.route=/wp/v2/users',
			'/x/loyalty?rest route=/wp/v2/users',
			'/x/loyalty?rest_route[]=/wp/v2/users',
			'/x/loyalty?REST_ROUTE=/wp/v2/users',
			'/x/loyalty?_method=DELETE',
			'/x/loyalty?_envelope=1',
			'/x/loyalty/%3Frest_route=/wp/v2/users',
			'/x/loyalty/a%252fb',
			'/x/loyalty/a%0Ab',
			'/x/loyalty/a%00',
			'/x/loyalty#?rest_route=/wp/v2/users',
		] ) {
			expect( [ path, isOwnRoute( 'loyalty', path ) ] ).toEqual( [
				path,
				false,
			] );
		}
	} );

	it( "opens only the admin's screens", () => {
		const admin = 'https://shop.example/wp-admin/';
		expect(
			isAdminUrl( 'https://shop.example/wp-admin/edit.php', admin )
		).toBe( true );
		expect( isAdminUrl( 'admin.php?page=orillacart', admin ) ).toBe( true );
		expect( isAdminUrl( 'https://shop.example/cart/', admin ) ).toBe(
			false
		);
		expect( isAdminUrl( 'https://evil.example/wp-admin/', admin ) ).toBe(
			false
		);
		expect( isAdminUrl( 'javascript:alert(1)', admin ) ).toBe( false );
	} );

	it( 'tells the manager when its extension was asked too much', async () => {
		( apiFetch as unknown as jest.Mock ).mockRejectedValueOnce( {
			status: 429,
			json: async () => ( {
				code: 'orillacart_too_many_requests',
				message: 'This extension was asked a lot at once.',
				data: { retry_after: 42 },
			} ),
		} );
		const { holder, element, post } = framed();
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );

		send( element, {
			id: 1,
			kind: 'api',
			payload: { method: 'GET', path: '/x/loyalty/points' },
			key: keyOf( element ),
		} );
		await new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

		expect( holder.querySelector( '.notice-warning' )?.textContent ).toBe(
			'loyalty: This extension was asked a lot at once.'
		);
		expect( post ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				id: 1,
				ok: true,
				value: expect.objectContaining( {
					ok: false,
					status: 429,
					retryAfter: 42,
				} ),
			} ),
			'*'
		);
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
	const post = jest.fn();
	Object.defineProperty( element.contentWindow, 'postMessage', {
		value: post,
	} );
	return { holder, element, post };
}

function keyOf( element: HTMLIFrameElement ): string {
	return (
		new RegExp( `name="${ KEY_META }" content="([0-9a-f]+)"` ).exec(
			element.srcdoc
		)?.[ 1 ] ?? ''
	);
}

function send(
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

describe( 'a page the frame moves to (PLAN 968)', () => {
	it( 'is not the page given the key, which goes in the head before the bridge', () => {
		expect( withKey( PAGE, 'ab12' ) ).toBe(
			`<!doctype html><html lang="en"><head><meta name="${ KEY_META }" content="ab12"><meta charset="utf-8"><script src="bridge.js"></script></head><body></body></html>`
		);
		// Given again, the page keeps one key: the new one.
		expect( withKey( withKey( PAGE, 'ab12' ) ?? '', 'cd34' ) ).toBe(
			withKey( PAGE, 'cd34' )
		);
		expect( withKey( '<p>no head</p>', 'ab12' ) ).toBeNull();
	} );

	it( 'is not answered without the key its page was given', () => {
		const { holder, element, post } = framed();
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );
		// The frame, printed empty, is given its page with the key (PLAN 972).
		expect( element.srcdoc ).toBe( withKey( PAGE, keyOf( element ) ) );
		const key = keyOf( element );
		expect( key ).toMatch( /^[0-9a-f]{32}$/ );

		for ( const other of [ undefined, '', 'f'.repeat( 32 ) ] ) {
			send( element, {
				id: 2,
				kind: 'notice',
				payload: { text: 'Reconnect payments.', tone: 'error' },
				key: other,
			} );
			send( element, {
				id: 0,
				kind: 'hello',
				payload: null,
				key: other,
			} );
		}
		expect( holder.querySelector( '.notice' ) ).toBeNull();
		expect( post ).not.toHaveBeenCalled();

		send( element, {
			id: 3,
			kind: 'notice',
			payload: { text: 'Saved.' },
			key,
		} );
		expect( holder.querySelector( '.notice' )?.textContent ).toBe(
			'loyalty: Saved.'
		);
		detach();
	} );

	it( 'is not answered with the key of a page given before', () => {
		const { holder, element } = framed();
		attach( { element, extension: 'loyalty', page: PAGE } )();
		const before = keyOf( element );
		const detach = attach( { element, extension: 'loyalty', page: PAGE } );
		expect( keyOf( element ) ).not.toBe( before );

		send( element, {
			id: 4,
			kind: 'notice',
			payload: { text: 'Old.' },
			key: before,
		} );
		expect( holder.querySelector( '.notice' ) ).toBeNull();
		detach();
	} );

	it( 'is not answered when the page has no head to hold a key', () => {
		const { holder, element } = framed();
		const detach = attach( {
			element,
			extension: 'loyalty',
			page: '<p>Elsewhere</p>',
		} );
		expect( element.srcdoc ).toBe( '' );

		send( element, {
			id: 5,
			kind: 'notice',
			payload: { text: 'Hi.' },
			key: '',
		} );
		expect( holder.querySelector( '.notice' ) ).toBeNull();
		detach();
	} );
} );

describe( "a frame's notice (PLAN 969)", () => {
	it( "begins with its extension's name, so it does not read as the shop's own", () => {
		const { holder, element } = framed();
		const detach = attach( {
			element,
			extension: 'loyalty',
			name: 'Loyalty points',
			page: PAGE,
		} );

		send( element, {
			id: 6,
			kind: 'notice',
			payload: { text: 'Reconnect your payments.', tone: 'error' },
			key: keyOf( element ),
		} );
		expect( holder.querySelector( '.notice-error' )?.textContent ).toBe(
			'Loyalty points: Reconnect your payments.'
		);
		detach();
	} );
} );
