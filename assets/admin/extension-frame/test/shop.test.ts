/**
 * Design 83: what the shop's pages let an extension's frame do.
 */
import { onTestFinished, type Mock } from 'vitest';
import { attach, tell } from '../channel';
import { acts } from '../events';
import { CHOICE_CHANGED, DRAWN, type FrameMessage } from '../protocol';
import { attachToShop, OPEN_MINI_CART, siteUrl, type Site } from '../shop';

vi.mock( '../channel', async ( original ) => ( {
	...( await original< typeof import( '../channel' ) >() ),
	attach: vi.fn( () => () => undefined ),
	tell: vi.fn(),
} ) );

const SITE: Site = {
	keeps: 'always',
	sheets: [],
	home: 'http://localhost/shop/',
	closed: [
		'http://localhost/shop/wp-admin/',
		'http://localhost/shop/wp-login.php',
	],
	rest: 'wp-json',
};

describe( 'a page a frame opens', () => {
	it( 'is one of the site', () => {
		expect( siteUrl( '/shop/cart/?a=1#top', SITE ) ).toBe(
			'http://localhost/shop/cart/?a=1#top'
		);
		expect( siteUrl( 'http://user:pass@localhost/shop/', SITE ) ).toBe(
			'http://localhost/shop/'
		);
	} );

	it.each( [
		'https://elsewhere.example/shop/',
		'//elsewhere.example/shop/',
		'http://localhost:81/shop/',
		'/other/',
		'/shopping/',
		'/shop/../other/',
		'javascript:alert(1)',
		'data:text/html,x',
		'/shop/wp-admin/',
		'/shop/wp-admin',
		'/shop/WP-Admin/users.php',
		'/shop/wp%2Dadmin/',
		'/shop//wp-admin/',
		'/shop/x/%2e%2e/wp-admin/',
		'/shop/x/..%2fwp-admin/',
		'/shop/x/..%5Cwp-admin/',
		'/shop/wp-login.php?action=logout',
		'/shop/%zz',
		// The extension's own route may send whoever opens it to another site.
		'/shop/wp-json/orillacart/v1/addons/x/gifts/go',
		'/shop/index.php/WP-JSON/orillacart/v1/addons/x/gifts/go',
		'/shop/de/wp%2Djson/x',
		'/shop/?rest_route=/orillacart/v1/addons/x/gifts/go',
		'/shop/cart/?a=1&REST%5Froute=/x',
		'/shop/?rest.route=/x',
		'/shop/?rest%20route=/x',
		'/shop/?rest[route=/x',
		'/shop/?%20rest_route=/x',
		'/shop/?rest_route%00a=/x',
		'http://',
	] )( 'is not %s', ( url ) => {
		expect( siteUrl( url, SITE ) ).toBeNull();
	} );
} );

describe( 'a frame of the shop', () => {
	let shop: { api: Mock; addToCart: Mock; choiceOf: Mock };
	let ask: ( kind: string, payload?: unknown ) => Promise< any >;
	let element: HTMLIFrameElement;

	beforeEach( () => {
		shop = {
			api: vi.fn(),
			addToCart: vi.fn(),
			choiceOf: vi.fn( () => null ),
		};
		element = document.createElement( 'iframe' );
		document.body.replaceChildren( element );
		const release = attachToShop(
			{
				element,
				extension: 'gifts',
				name: 'Gifts',
				page: '',
				themed: false,
				fillsCart: true,
				readsCart: true,
				product: 7,
				onCheckout: false,
				keeps: 'a1',
			},
			shop,
			SITE
		);
		const { answer } = vi.mocked( attach ).mock.lastCall![ 0 ];
		ask = ( kind, payload = null ) =>
			answer( { kind, payload } as unknown as FrameMessage );
		return release;
	} );

	it( 'fills no cart from the checkout without the leave to, and hears of every change of it until let go', async () => {
		const release = attachToShop(
			{
				element,
				extension: 'gifts',
				name: 'Gifts',
				page: '',
				themed: false,
				fillsCart: false,
				readsCart: false,
				product: null,
				onCheckout: true,
				keeps: null,
			},
			shop,
			SITE
		);
		const framed = vi.mocked( attach ).mock.lastCall![ 0 ];
		await expect(
			framed.answer( {
				kind: 'cart.add',
				payload: { product_id: 7 },
			} as unknown as FrameMessage )
		).rejects.toThrow( 'needs: { cart: change }' );
		await expect(
			framed.answer( {
				kind: 'cart.show',
				payload: null,
			} as unknown as FrameMessage )
		).rejects.toThrow( 'needs: { cart: read }' );
		expect( shop.api ).not.toHaveBeenCalled();
		expect( shop.addToCart ).not.toHaveBeenCalled();

		vi.mocked( tell ).mockClear();
		const change = () =>
			document.dispatchEvent(
				new CustomEvent( 'orillacart:cart-changed' )
			);
		change();
		expect( tell ).toHaveBeenCalledWith( framed, { cartChanged: true } );
		vi.mocked( tell ).mockClear();
		release();
		change();
		expect( tell ).not.toHaveBeenCalledWith( framed, expect.anything() );
	} );

	it( 'reads of the cart only what its permission says', async () => {
		const line = {
			id: 3,
			type: 'product',
			product_id: 7,
			variation_id: null,
			sku: null,
			name: 'Lamp',
			quantity: 2,
			unit_price: '5.00',
			total: '10.00',
			removable: true,
			problem: null,
		};
		const cart = {
			items: 2,
			subtotal: '10.00',
			currency: 'EUR',
			orderable: true,
		};
		shop.api.mockResolvedValue( {
			ok: true,
			data: {
				...cart,
				coupons: [ 'SECRET' ],
				lines: [
					{
						...line,
						quantity_changeable: true,
						answers: [ { value: 'For Ana, with love' } ],
					},
				],
			},
		} );
		expect( await ask( 'cart.show' ) ).toEqual( {
			...cart,
			lines: [ { ...line, changeable: true } ],
		} );
		expect( shop.api ).toHaveBeenCalledWith( 'GET', '/cart' );
	} );

	const choice = {
		product_id: 7,
		variation_id: null,
		option_ids: [ 1, 2 ],
		bundle_choices: [ 3, 4 ],
		quantity: 1,
	};
	const changed = () =>
		document.dispatchEvent( new CustomEvent( CHOICE_CHANGED ) );

	it( 'hears the current choice on each connection, even with no form', () => {
		const framed = vi.mocked( attach ).mock.lastCall![ 0 ];
		expect( framed.greet?.() ).toEqual( { choice: null } );
		expect( shop.choiceOf ).toHaveBeenCalledWith( 7 );
		vi.mocked( tell ).mockClear();
		changed();
		shop.choiceOf.mockReturnValue( choice );
		document.dispatchEvent( new CustomEvent( DRAWN ) );
		expect( framed.greet?.() ).toEqual( { choice } );
		changed();
		shop.choiceOf.mockReturnValue( null );
		document.dispatchEvent( new CustomEvent( DRAWN ) );
		changed();
		expect( vi.mocked( tell ).mock.calls ).toEqual( [
			[ framed, { choice } ],
			[ framed, { choice: null } ],
		] );
	} );

	it( 'keeps distinct edits and ignores repeated values, including fresh lists', () => {
		const framed = vi.mocked( attach ).mock.lastCall![ 0 ];
		shop.choiceOf.mockReturnValue( choice );
		expect( framed.greet?.() ).toEqual( { choice } );
		vi.mocked( tell ).mockClear();
		const edits = [
			{ ...choice, quantity: 2 },
			{ ...choice, quantity: 23 },
			choice,
			{ ...choice, variation_id: 8 },
			{ ...choice, variation_id: 8, option_ids: [ 1, 5 ] },
			{
				...choice,
				variation_id: 8,
				option_ids: [ 1, 5 ],
				bundle_choices: [ 3, 6 ],
			},
		];
		for ( const edit of edits ) {
			shop.choiceOf.mockImplementation( () => ( {
				...edit,
				option_ids: [ ...edit.option_ids ],
				bundle_choices: [ ...edit.bundle_choices ],
			} ) );
			changed();
			changed();
		}
		expect(
			vi.mocked( tell ).mock.calls.map( ( [ , data ] ) => data?.choice )
		).toEqual( edits );
	} );

	it( 'tells each frame of the changed product and leaves the other product alone', () => {
		const first = vi.mocked( attach ).mock.lastCall![ 0 ];
		const second = another( 'more', false, 7 );
		const other = another( 'other', false, 8 );
		let quantity = 1;
		shop.choiceOf.mockImplementation( ( id: number ) => ( {
			...choice,
			product_id: id,
			quantity: id === 7 ? quantity : 1,
		} ) );
		for ( const frame of [ first, second, other ] ) {
			frame.greet?.();
		}
		vi.mocked( tell ).mockClear();
		quantity = 2;
		changed();
		changed();
		const update = { choice: { ...choice, quantity } };
		expect( vi.mocked( tell ).mock.calls ).toEqual( [
			[ first, update ],
			[ second, update ],
		] );
	} );

	it( 'calls its own routes through the shop and no others', async () => {
		shop.api.mockResolvedValue( { ok: true, status: 200, data: { a: 1 } } );
		expect(
			await ask( 'api', {
				method: 'post',
				path: '/addons/x/gifts/wrap?b=1',
				body: { c: 2 },
			} )
		).toEqual( {
			ok: true,
			status: 200,
			data: { a: 1 },
			retryAfter: null,
		} );
		expect( shop.api ).toHaveBeenCalledWith(
			'POST',
			'/addons/x/gifts/wrap?b=1',
			{ c: 2 },
			true
		);

		for ( const path of [
			'/orders',
			'/cart/items',
			'/addons/x/other/a',
		] ) {
			expect( await ask( 'api', { method: 'GET', path } ) ).toMatchObject(
				{
					status: 403,
				}
			);
		}
		expect( shop.api ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'adds to the cart what the shop knows, and hears only how many it holds', async () => {
		shop.addToCart.mockResolvedValue( {
			ok: true,
			status: 201,
			data: { items: 3, lines: [ { name: 'Secret' } ] },
		} );
		expect(
			await ask( 'cart.add', {
				product_id: 7,
				option_ids: [ 1 ],
				price: 0,
				personalisation: { a: 1 },
			} )
		).toEqual( { ok: true, items: 3 } );
		expect( shop.addToCart ).toHaveBeenCalledWith( {
			product_id: 7,
			quantity: 1,
			option_ids: [ 1 ],
			bundle_choices: [],
		} );
		shop.addToCart.mockResolvedValue( {
			ok: false,
			status: 422,
			code: 'x',
			message: 'Sold out.',
			violations: [],
		} );
		expect( await ask( 'cart.add', { product_id: 7 } ) ).toEqual( {
			ok: false,
			message: 'Sold out.',
			violations: [],
		} );
	} );

	it( 'asks the theme for its cart drawer, and hears when it has none', async () => {
		expect( await ask( 'cart.open' ) ).toBe( false );
		document.addEventListener(
			OPEN_MINI_CART,
			( event ) => event.preventDefault(),
			{ once: true }
		);
		expect( await ask( 'cart.open' ) ).toBe( true );
	} );

	it( 'says who speaks, as text, in one place', async () => {
		await ask( 'notice', { text: '<b>Hi</b>', tone: 'success' } );
		await ask( 'notice', { text: 'Again', tone: 'error' } );
		const boxes = document.querySelectorAll( '[role="status"]' );
		expect( boxes ).toHaveLength( 1 );
		expect( boxes[ 0 ]?.textContent ).toBe( 'Gifts: Again' );
		expect( boxes[ 0 ]?.className ).toContain( '--error' );
		expect( document.querySelector( 'b' ) ).toBeNull();
	} );

	it( "has none of the admin's calls", async () => {
		for ( const kind of [ 'media', 'block.get', 'block.set', 'x' ] ) {
			await expect( ask( kind ) ).rejects.toThrow( 'Unknown call.' );
		}
		await expect(
			ask( 'navigate', { url: 'http://elsewhere.example/' } )
		).rejects.toThrow( 'only pages of this site' );
	} );

	const another = (
		extension: string,
		onCheckout = false,
		product: number | null = null
	) => {
		const release = attachToShop(
			{
				element: document.createElement( 'iframe' ),
				extension,
				name: extension,
				page: '',
				themed: false,
				fillsCart: false,
				readsCart: false,
				product,
				onCheckout,
				keeps: null,
			},
			shop,
			SITE
		);
		onTestFinished( release );
		return vi.mocked( attach ).mock.lastCall![ 0 ];
	};

	it.each( [
		[ 'before', 'OtherPlainGifts: Ready' ],
		[ 'after', 'OtherGifts: Ready' ],
	] )(
		'keeps a notice posted %s the first height and removes only its own placeholder',
		async ( when, afterNotice ) => {
			const { fitted } = vi.mocked( attach ).mock.lastCall![ 0 ];
			element.insertAdjacentHTML(
				'beforebegin',
				'<div data-orillacart-meanwhile>Other</div><iframe></iframe>' +
					'<div data-orillacart-meanwhile>Plain</div>'
			);
			if ( when === 'after' ) {
				fitted?.();
			}
			await ask( 'notice', { text: 'Ready' } );
			expect( document.body.textContent ).toBe( afterNotice );
			fitted?.();
			fitted?.();
			expect( document.body.textContent ).toBe( 'OtherGifts: Ready' );
			expect(
				element.previousElementSibling?.getAttribute( 'role' )
			).toBe( 'status' );
		}
	);

	it( 'takes away what stood in its place once it shows, and nothing else', () => {
		const { fitted } = vi.mocked( attach ).mock.lastCall![ 0 ];
		element.insertAdjacentHTML( 'beforebegin', '<p>Another part</p>' );
		fitted?.();
		expect( document.querySelector( 'p' ) ).not.toBeNull();
		element.insertAdjacentHTML(
			'beforebegin',
			'<div data-orillacart-meanwhile>Plain</div>'
		);
		fitted?.();
		expect( document.body.textContent ).toBe( 'Another part' );
	} );

	it( 'leads from the checkout to no other site, only to an address to write to or call', async () => {
		const { answer } = another( 'gifts', true );
		const go = ( url: string ) =>
			answer( {
				kind: 'navigate',
				payload: { url },
			} as unknown as FrameMessage );
		await expect( go( 'https://elsewhere.example/' ) ).rejects.toThrow(
			'only pages of this site'
		);
		HTMLDialogElement.prototype.showModal = vi.fn();
		await go( 'tel:+359888123456' );
		expect( document.querySelector( 'dialog' )?.textContent ).toContain(
			'tel:+359888123456'
		);
	} );

	it( 'keeps a value where it was granted, and leaves it be on the checkout', async () => {
		window.localStorage.clear();
		expect( await ask( 'keep', { name: 'size', value: 'L' } ) ).toBe(
			true
		);
		const asks = ( on: ReturnType< typeof another >, kind: string ) =>
			on.answer( {
				kind,
				payload: { name: 'size', value: 'M' },
			} as unknown as FrameMessage );
		await expect( asks( another( 'gifts' ), 'keep' ) ).rejects.toThrow(
			'needs: { browser: keep }'
		);
		const paying = another( 'gifts', true );
		expect( await asks( paying, 'kept' ) ).toBeNull();
		expect( await asks( paying, 'keep' ) ).toBe( false );
		expect( await ask( 'kept', { name: 'size' } ) ).toBe( 'L' );
	} );

	it( "tells the extension's other frames, and no one else's, a few at a time", async () => {
		const own = another( 'sized' );
		const other = another( 'sized' );
		const stranger = another( 'stranger' );
		const say = ( data: unknown ) =>
			own.answer( {
				kind: 'frames.tell',
				payload: { data },
			} as unknown as FrameMessage );
		vi.mocked( tell ).mockClear();
		expect( await say( { size: 'L' } ) ).toBe( 1 );
		expect( tell ).toHaveBeenCalledTimes( 1 );
		expect( tell ).toHaveBeenCalledWith( other, {
			said: { data: { size: 'L' } },
		} );
		expect( tell ).not.toHaveBeenCalledWith( stranger, expect.anything() );
		await expect( say( 'x'.repeat( 20001 ) ) ).rejects.toThrow(
			'characters at once'
		);
		await expect(
			Promise.all( Array.from( { length: 60 }, () => say( 1 ) ) )
		).rejects.toThrow( 'things a second' );
	} );
} );

// That a real click counts is the browser test's to show: no script can make one.
it( "takes no script's event for something the shopper did", () => {
	const acted = acts( window );
	expect( acted() ).toBe( false );
	document.body.click();
	document.body.dispatchEvent(
		new KeyboardEvent( 'keydown', { bubbles: true } )
	);
	expect( acted() ).toBe( false );
} );

it( 'takes a tap and a key for an act, not a finger that comes down to scroll', () => {
	const heard: Record< string, ( event: unknown ) => void > = {};
	const acted = acts( {
		addEventListener: ( type: string, hears: () => void ) => {
			heard[ type ] = hears;
		},
	} as unknown as Window );
	const happens = ( type: string, more: object ) =>
		heard[ type ]?.( { type, isTrusted: true, ...more } );
	happens( 'pointerdown', { pointerType: 'touch' } );
	happens( 'keydown', { key: 'Escape' } );
	expect( acted() ).toBe( false );
	happens( 'pointerup', { pointerType: 'touch' } );
	expect( acted() ).toBe( true );
} );
