/**
 * Design 83: what a frame draws of what an extension's worker asks. The worker is not trusted: each of these steps is
 * one it could send whatever its document allows.
 */
import type { Mock } from 'vitest';
import { drawing, TooMuch } from '../draw';
import { BODY, HEAD, ROOT, type Drawn, type Step } from '../wire';
import { warnedInConsole } from '../../../../tools/vitest/console';

/** What is refused is said in the console, for who writes the extension. */
const said = () => warnedInConsole();

const part = (
	id: number,
	name: string,
	attributes: Record< string, string > = {},
	children: Drawn[] = [],
	svg = false
): Drawn => ( {
	id,
	name,
	...( svg ? { svg } : {} ),
	attributes: Object.entries( attributes ),
	values: [],
	children,
} );

const insert = ( node: Drawn, into = BODY, at = 0 ): Step => ( {
	do: 'insert',
	into,
	at,
	node,
} );

describe( 'a frame', () => {
	let page: Document;
	let submitted: Mock;
	const take = ( ...steps: Step[] ) => {
		const drawn = drawing( page, vi.fn(), submitted );
		drawn.take( steps );
		return drawn;
	};
	const shown = ( node: Drawn ): string => {
		take( insert( node ) );
		return page.body.innerHTML;
	};

	beforeEach( () => {
		// The page's own document: what is checked against its classes is of this window.
		document.head.innerHTML = '<style>.shop{}</style>';
		document.body.innerHTML = '';
		page = document;
		submitted = vi.fn();
		// The shopper is in the frame, unless a test says otherwise.
		vi.spyOn( page, 'hasFocus' ).mockReturnValue( true );
	} );

	afterEach( () => {
		vi.restoreAllMocks();
	} );

	it( 'draws what the list names, its places kept', () => {
		const drawn = take(
			insert(
				part( 10, 'p', { class: 'a', 'data-x-id': '7' }, [
					{ id: 11, text: '<b>as text</b>' },
				] )
			),
			insert( part( 12, 'hr' ), BODY, 1 ),
			insert( part( 13, 'h2' ), BODY, 1 ),
			{ do: 'text', id: 11, text: 'New' },
			{ do: 'attribute', id: 10, name: 'title', value: 'T' },
			{ do: 'attribute', id: 10, name: 'class', value: null }
		);
		expect( page.body.innerHTML ).toBe(
			'<p data-x-id="7" title="T">New</p><h2></h2><hr>'
		);
		expect( drawn.idOf( page.querySelector( 'h2' ) ) ).toBe( 13 );
	} );

	it( "keeps the place of another site's frame, and never its address where it would load", () => {
		const src = 'https://player.example/film';
		expect( shown( part( 10, 'iframe', { src, width: '300' } ) ) ).toBe(
			`<iframe data-orillacart-embed="${ src }" width="300"></iframe>`
		);
	} );

	it.each( [
		[ 'src', 'javascript:alert(1)' ],
		[ 'src', 'http://player.example/' ],
		[ 'srcdoc', '<script>alert(1)</script>' ],
		[ 'sandbox', 'allow-same-origin' ],
		[ 'name', 'top' ],
		[ 'allow', 'camera' ],
	] )( 'takes no %s="%s" on it', ( name, value ) => {
		expect( shown( part( 10, 'iframe', { [ name ]: value } ) ) ).toBe(
			'<iframe></iframe>'
		);
		said();
	} );

	it.each( [
		[
			'https://a.example/1.png 1x, https://a.example/2.png 2x',
			'https://a.example/1.png 1x, https://a.example/2.png 2x',
		],
		[
			'HTTPS://A.example/1.png 100w,https://a.example/b,c.png 1.5x',
			'https://a.example/1.png 100w, https://a.example/b,c.png 1.5x',
		],
		[ 'https://a.example/1.png', 'https://a.example/1.png' ],
		[ '', '' ],
	] )( 'writes the pictures of srcset="%s" anew', ( given, written ) => {
		shown( part( 10, 'img', { srcset: given } ) );
		expect( page.querySelector( 'img' )?.getAttribute( 'srcset' ) ).toBe(
			written
		);
	} );

	it.each( [
		'javascript:alert(1)',
		'https://a.example/1.png 1x, ftp://a.example/2.png 2x',
		'https://a.example/1.png 1x 2x, https://a.example/2.png',
		'https://a.example/1.png calc(1)',
	] )( 'takes no srcset="%s"', ( srcset ) => {
		expect( shown( part( 10, 'img', { srcset } ) ) ).toBe( '<img>' );
		said();
	} );

	it.each( [
		'script',
		'SCRIPT',
		'meta',
		'base',
		'link',
		'frame',
		'object',
		'embed',
		'portal',
		'applet',
		'math',
		'noscript',
		'template',
		'constructor',
		'__proto__',
	] )( 'does not draw <%s>, nor what is in it', ( name ) => {
		expect( shown( part( 10, name, {}, [ part( 11, 'p' ) ] ) ) ).toBe(
			'<!---->'
		);
		if ( ! [ 'script', 'template', 'noscript' ].includes( name ) ) {
			said();
		}
	} );

	it.each( [ 'script', 'foreignObject', 'a', 'style', 'handler' ] )(
		'does not draw an SVG <%s>',
		( name ) => {
			expect(
				shown(
					part(
						10,
						'svg',
						{},
						[ part( 11, name, {}, [], true ) ],
						true
					)
				)
			).toBe( '<svg><!----></svg>' );
			if ( name !== 'script' ) {
				said();
			}
		}
	);

	it.each( [
		[ 'p', 'onclick', 'alert(1)' ],
		[ 'p', 'ONCLICK', 'alert(1)' ],
		[ 'p', 'contenteditable', 'true' ],
		[ 'p', 'nonce', 'x' ],
		[ 'p', 'is', 'x-y' ],
		[ 'p', 'constructor', 'x' ],
		[ 'a', 'href', 'javascript:alert(1)' ],
		[ 'a', 'href', ' java\nscript:alert(1)' ],
		[ 'a', 'href', 'data:text/html,x' ],
		[ 'a', 'href', 'blob:x' ],
		[ 'a', 'href', 'vbscript:x' ],
		[ 'a', 'target', '_top' ],
		[ 'a', 'download', '' ],
		[ 'a', 'ping', 'https://elsewhere.example/' ],
		[ 'form', 'action', 'https://elsewhere.example/' ],
		[ 'form', 'method', 'post' ],
		[ 'form', 'target', '_top' ],
		[ 'form', 'name', 'body' ],
		[ 'img', 'name', 'body' ],
		[ 'img', 'src', 'javascript:alert(1)' ],
		[ 'button', 'formaction', 'https://elsewhere.example/' ],
		[ 'button', 'formmethod', 'post' ],
		[ 'input', 'type', 'image' ],
		[ 'input', 'src', 'https://elsewhere.example/' ],
		[ 'input', 'name', 'parentNode' ],
		[ 'input', 'id', 'childNodes' ],
		[ 'input', 'name', 'localName' ],
		[ 'video', 'src', 'javascript:x' ],
	] )( 'does not set %s %s="%s"', ( name, attribute, value ) => {
		const start = part( 10, name, { [ attribute ]: value } );
		expect( shown( start ) ).toMatch( /^<\w+>(<\/\w+>)?$/ );
		said();
	} );

	it( 'moves only how a drawing looks, and points only into it', () => {
		const inSvg = ( name: string, attributes: Record< string, string > ) =>
			shown(
				part(
					10,
					'svg',
					{},
					[ part( 11, name, attributes, [], true ) ],
					true
				)
			);
		expect( inSvg( 'set', { attributeName: 'href', to: 'x' } ) ).toBe(
			'<svg><set to="x"></set></svg>'
		);
		page.body.innerHTML = '';
		expect(
			inSvg( 'use', { 'xlink:href': 'https://elsewhere.example/#a' } )
		).toBe( '<svg><use></use></svg>' );
		page.body.innerHTML = '';
		expect( inSvg( 'use', { 'xlink:href': '#a' } ) ).toBe(
			'<svg><use href="#a"></use></svg>'
		);
		said();
	} );

	it( 'takes an address off when its new one is refused', () => {
		take( insert( part( 10, 'a', { href: 'https://shop.example/a' } ) ), {
			do: 'attribute',
			id: 10,
			name: 'href',
			value: 'javascript:x',
		} );
		expect( page.body.innerHTML ).toBe( '<a></a>' );
		said();
	} );

	it( 'sets and calls only what is named, on what has it', () => {
		take(
			insert( part( 10, 'input' ) ),
			insert( part( 11, 'p' ), BODY, 1 ),
			{ do: 'set', id: 10, name: 'value', value: 'typed' },
			{ do: 'set', id: 11, name: 'innerHTML', value: '<img onerror=x>' },
			{ do: 'set', id: 11, name: 'value', value: 'x' },
			{ do: 'set', id: 10, name: 'checked', value: 'yes' },
			{ do: 'set', id: 10, name: 'onclick', value: 'x' },
			{ do: 'call', id: 10, name: 'focus', with: [] },
			{
				do: 'call',
				id: 11,
				name: 'setAttribute',
				with: [ 'onclick', 'x' ],
			},
			{
				do: 'call',
				id: 11,
				name: 'insertAdjacentHTML',
				with: [ 'beforeend', '<b>' ],
			},
			{ do: 'call', id: 11, name: 'constructor', with: [] }
		);
		const field = page.querySelector( 'input' );
		expect( field?.value ).toBe( 'typed' );
		expect( field?.checked ).toBe( false );
		expect( page.activeElement ).toBe( field );
		expect( page.body.innerHTML ).toBe( '<input><p></p>' );
		said();
	} );

	it.each( [
		[ 'elsewhere', true ],
		[ 'in the frame', false ],
	] )(
		'lets a call focus nothing while the shopper is %s: %s',
		( _where, inert ) => {
			vi.spyOn( page, 'hasFocus' ).mockReturnValue( ! inert );
			const during: boolean[] = [];
			const left = page.createElement( 'dialog' );
			left.setAttribute( 'open', '' );
			page.body.append( left );
			vi.spyOn( HTMLElement.prototype, 'focus' ).mockImplementation(
				() => {
					during.push(
						Boolean( page.documentElement.inert ),
						Boolean( left.inert )
					);
					throw new Error( 'as a browser may' );
				}
			);
			take( insert( part( 10, 'input' ) ), {
				do: 'call',
				id: 10,
				name: 'focus',
				with: [],
			} );
			expect( during ).toEqual( [ inert, inert ] );
			expect( Boolean( page.documentElement.inert ) ).toBe( false );
			expect( Boolean( left.inert ) ).toBe( false );
			left.remove();
			said();
		}
	);

	it( 'shows a modal dialog as any other while the shopper is elsewhere', () => {
		vi.spyOn( page, 'hasFocus' ).mockReturnValue( false );
		take( insert( part( 10, 'dialog' ) ), {
			do: 'call',
			id: 10,
			name: 'showModal',
			with: [],
		} );
		expect( page.querySelector( 'dialog' )?.open ).toBe( true );
	} );

	it( "keeps the page's own parts, and puts the head's after the shop's", () => {
		const drawn = take(
			insert(
				part( 10, 'style', {}, [ { id: 11, text: '.x{}' } ] ),
				HEAD
			),
			insert( part( 12, 'p' ), ROOT ),
			// A number of the page's own given to another part, and the page's own taken out.
			insert( part( BODY, 'p' ) ),
			{ do: 'remove', id: BODY },
			{ do: 'remove', id: HEAD },
			{ do: 'attribute', id: ROOT, name: 'class', value: 'dark' }
		);
		expect( page.head.innerHTML ).toBe(
			'<style>.shop{}</style><style>.x{}</style>'
		);
		expect( drawn.node( BODY ) ).toBe( page.body );
		expect( page.documentElement.children ).toHaveLength( 2 );
		expect( page.documentElement.className ).toBe( 'dark' );
		page.documentElement.removeAttribute( 'class' );
	} );

	it( 'moves a part it has without making it again, and lets go of what was taken out', () => {
		const drawn = take(
			insert( part( 10, 'input' ) ),
			insert( part( 11, 'div' ), BODY, 1 )
		);
		const field = page.querySelector( 'input' );
		drawn.take( [ { do: 'remove', id: 10 }, insert( 10, 11 ) ] );
		expect( page.querySelector( 'div > input' ) ).toBe( field );
		drawn.take( [ { do: 'remove', id: 11 } ] );
		expect( [ drawn.node( 10 ), drawn.node( 11 ) ] ).toEqual( [
			undefined,
			undefined,
		] );
	} );

	it.each( [
		[ 'input', 'type', 'password' ],
		[ 'input', 'type', 'PASSWORD' ],
		[ 'input', 'autocomplete', 'cc-number' ],
		[ 'input', 'autocomplete', 'billing CC-CSC' ],
		[ 'input', 'autocomplete', 'current-password' ],
		[ 'input', 'autocomplete', 'one-time-code' ],
	] )(
		"does not ask for a secret on the shop's pages: %s %s=%s",
		( name, attribute, value ) => {
			const asked = [
				insert( part( 10, name, { [ attribute ]: value } ) ),
			];
			drawing( page, vi.fn(), submitted, true ).take( asked );
			expect( page.body.innerHTML ).toBe( '<input>' );
			said();
			page.body.innerHTML = '';
			drawing( page, vi.fn(), submitted ).take( asked );
			expect( page.body.innerHTML ).not.toBe( '<input>' );
		}
	);

	it( 'fills in an address on the shop', () => {
		drawing( page, vi.fn(), submitted, true ).take( [
			insert(
				part( 10, 'input', {
					autocomplete: 'section-gift shipping postal-code',
				} )
			),
		] );
		expect( page.body.innerHTML ).toContain( 'postal-code' );
	} );

	it( 'stops at more parts, steps or depth than a page may hold', () => {
		const deep = Array.from( { length: 600 } ).reduce< Drawn >(
			( inside, _, at ) => part( 100 + at, 'i', {}, [ inside ] ),
			part( 99, 'i' )
		);
		expect( () => take( insert( deep ) ) ).toThrow( TooMuch );
		// The numbers may be used twice: each part counts.
		const many = part(
			10,
			'p',
			{},
			Array.from( { length: 50001 }, () => ( { id: 11, text: '' } ) )
		);
		expect( () => take( insert( many ) ) ).toThrow( TooMuch );
		expect( () =>
			take(
				...Array.from( { length: 100001 }, (): Step => ( {
					do: 'listen',
					to: 'click',
				} ) )
			)
		).toThrow( TooMuch );
	} );

	it( 'counts what is there, not what was', () => {
		const drawn = take();
		for ( let round = 0; round < 6; round++ ) {
			drawn.take( [
				insert(
					part(
						10,
						'p',
						{},
						Array.from( { length: 10000 }, ( _, at ) => ( {
							id: 100 + at,
							text: '',
						} ) )
					)
				),
				{ do: 'remove', id: 10 },
			] );
		}
		expect( page.body.childNodes ).toHaveLength( 0 );
	} );

	it( 'counts a part once, however often it is taken away', () => {
		const drawn = take( insert( part( 10, 'p' ) ) );
		drawn.take(
			Array.from( { length: 60000 }, (): Step => ( {
				do: 'remove',
				id: 10,
			} ) )
		);
		const many = ( from: number ): Drawn =>
			part(
				from,
				'p',
				{},
				Array.from( { length: 30000 }, ( _, at ) => ( {
					id: from + 1 + at,
					text: '',
				} ) )
			);
		drawn.take( [ insert( many( 100000 ) ) ] );
		expect( () => drawn.take( [ insert( many( 200000 ) ) ] ) ).toThrow(
			TooMuch
		);
	} );

	it( 'nests no deeper piece by piece than at once', () => {
		const chain = ( from: number, length: number ): Step[] =>
			Array.from( { length }, ( _, at ) => ( {
				do: 'insert',
				into: at === 0 ? 1 : from + at - 1,
				at: 0,
				node: part( from + at, 'i' ),
			} ) );
		expect( () => take( ...chain( 10, 600 ) ) ).toThrow( TooMuch );
		// Nor by putting one piece that is there into another.
		page.body.innerHTML = '';
		const drawn = take( ...chain( 1000, 300 ), ...chain( 2000, 300 ) );
		expect( () =>
			drawn.take( [ { do: 'insert', into: 1299, at: 0, node: 2000 } ] )
		).toThrow( TooMuch );
	} );

	it( 'goes on after a step that makes no sense', () => {
		take(
			null as unknown as Step,
			{ do: 'eval' } as unknown as Step,
			insert( null as unknown as Drawn ),
			{ do: 'attribute', id: 999, name: 'class', value: 'x' },
			insert( part( 10, 'p' ) )
		);
		expect( page.body.innerHTML ).toBe( '<p></p>' );
		said();
	} );

	it( 'moves the page around it only after an act of the visitor', () => {
		const field = part( 11, 'input', { required: '' } );
		const box = part( 10, 'form', {}, [ field ] );
		const ask = ( name: string, given: unknown[] = [] ): Step => ( {
			do: 'call',
			id: 11,
			name,
			with: given,
		} );
		const moves = vi.fn();
		const turned = vi.fn();
		const reports = vi.fn();
		Object.assign( Element.prototype, {
			scrollIntoView: moves,
			scrollBy: turned,
		} );
		vi.spyOn(
			HTMLInputElement.prototype,
			'reportValidity'
		).mockImplementation( reports );
		const focus = vi.spyOn( HTMLElement.prototype, 'focus' );
		let acted = false;
		const drawn = drawing(
			page,
			vi.fn(),
			submitted,
			true,
			undefined,
			() => acted
		);
		const steps = [
			ask( 'scrollIntoView', [ { inline: 'center' } ] ),
			ask( 'focus' ),
			ask( 'reportValidity' ),
		];
		drawn.take( [ insert( box ), ...steps ] );
		expect( moves ).not.toHaveBeenCalled();
		expect( reports ).not.toHaveBeenCalled();
		// The form, the body and the frame's page.
		expect( turned ).toHaveBeenCalledTimes( 3 );
		expect( focus ).toHaveBeenLastCalledWith( { preventScroll: true } );

		acted = true;
		drawn.take( steps );
		expect( moves ).toHaveBeenCalledWith( { inline: 'center' } );
		expect( reports ).toHaveBeenCalledTimes( 1 );
		expect( focus ).toHaveBeenLastCalledWith();
		for ( const name of [ 'scrollIntoView', 'scrollBy' ] ) {
			delete (
				Element.prototype as unknown as Record< string, unknown >
			 )[ name ];
		}
	} );
} );
