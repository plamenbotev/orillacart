/**
 * Design 83: an extension's document in its worker and the frame's page, joined as the messages between them join
 * them: each message is copied, so nothing but data passes.
 */
import { mirror, type Mirror } from '../dom';
import { drawing, type Drawing } from '../draw';
import { hearing } from '../events';
import type { Drawn, Step } from '../wire';

// jsdom has no structuredClone; what passes here is plain data.
const copy = < T >( value: T ): T => JSON.parse( JSON.stringify( value ) );

const settled = () => new Promise( ( resolve ) => setTimeout( resolve ) );

describe( "an extension's document", () => {
	let own: Mirror;
	let theirs: any;
	let steps: Step[];
	let drawnNow: Drawing;

	const heardBefore: Array< Parameters< Document[ 'addEventListener' ] > > =
		[];

	const begin = async ( screen: Drawn[] = [] ) => {
		// A page of its own each time: the listeners of the one before go with it.
		document.body.replaceWith( document.createElement( 'body' ) );
		for ( const [ type, listener, how ] of heardBefore.splice( 0 ) ) {
			document.removeEventListener( type, listener, how );
		}
		document.addEventListener = (
			...given: Parameters< Document[ 'addEventListener' ] >
		) => {
			heardBefore.push( given );
			EventTarget.prototype.addEventListener.apply( document, given );
		};
		steps = [];
		const drawn: Drawing = drawing(
			document,
			( type ) => heard.listen( type ),
			( form, by ) => heard.submit( form, by )
		);
		drawnNow = drawn;
		drawn.take(
			screen.map( ( node, at ) => ( {
				do: 'insert',
				into: 1,
				at,
				node,
			} ) )
		);
		const heard = hearing(
			document,
			() => drawn,
			( happened ) => own.happen( copy( happened ) )
		);
		own = mirror(
			{
				page: { product: 7, category: null },
				shop: {
					language: 'de-DE',
					currency: 'EUR',
					prices: {},
					words: {},
					plurals: {},
				},
				screen,
				measured: null,
				root: [ [ 'dir', 'rtl' ] ],
				body: [],
				size: {
					width: 800,
					height: 600,
					ratio: 1,
					features: { 'prefers-color-scheme': 'light' },
				},
			},
			( sent ) => {
				steps.push( ...sent );
				drawn.take( copy( sent ) );
			}
		);
		theirs = own.window.document;
		await settled();
	};

	beforeEach( async () => {
		await begin();
	} );

	it( 'begins as the screen, and is drawn as it changes', async () => {
		await begin( [
			{
				id: 4,
				name: 'p',
				attributes: [ [ 'id', 'hello' ] ],
				values: [],
				children: [ { id: 5, text: 'Hello' } ],
			},
		] );
		expect( document.body.innerHTML ).toBe( '<p id="hello">Hello</p>' );
		expect( steps ).toEqual( [] );

		const hello = theirs.getElementById( 'hello' );
		hello.textContent = 'Bye';
		hello.style.backgroundColor = 'red';
		hello.style.setProperty( '--x', '1' );
		hello.hidden = true;
		hello.insertAdjacentHTML( 'afterend', '<b>1&nbsp;&times;&nbsp;2</b>' );
		await settled();
		expect( document.body.innerHTML ).toBe(
			'<p id="hello" style="background-color: red; --x: 1" hidden="">Bye</p><b>1&nbsp;×&nbsp;2</b>'
		);
	} );

	it( 'hears of a move once for a picture drawn, in its place among the rest', async () => {
		theirs.body.innerHTML = '<p>x</p>';
		await settled();
		const heard: Array< [ string, number ] > = [];
		for ( const type of [ 'mousemove', 'wheel', 'click' ] ) {
			theirs.addEventListener(
				type,
				( event: { clientX: number; deltaY?: number } ) =>
					heard.push( [ type, event.deltaY ?? event.clientX ] )
			);
		}
		await settled();
		const part = document.querySelector( 'p' );
		const fire = ( event: Event ) => part?.dispatchEvent( event );
		for ( const clientX of [ 1, 2, 3 ] ) {
			fire( new MouseEvent( 'mousemove', { clientX, bubbles: true } ) );
			fire( new WheelEvent( 'wheel', { deltaY: 10, bubbles: true } ) );
		}
		expect( heard ).toEqual( [] );
		fire( new MouseEvent( 'click', { clientX: 4, bubbles: true } ) );
		expect( heard ).toEqual( [
			[ 'mousemove', 3 ],
			[ 'wheel', 30 ],
			[ 'click', 4 ],
		] );
	} );

	it( 'moves, wraps and takes out parts as it does', async () => {
		theirs.body.innerHTML = '<i>1</i><i>2</i><i>3</i>';
		await settled();
		const [ first, second, third ] = Array.from( document.body.children );
		const [ one, two, three ] = theirs.body.children;
		const box = theirs.createElement( 'div' );
		theirs.body.insertBefore( three, one );
		box.append( two );
		theirs.body.append( box );
		await settled();
		expect( document.body.innerHTML ).toBe(
			'<i>3</i><i>1</i><div><i>2</i></div>'
		);
		// The same parts, not ones made again: what was typed or focused in them stays.
		expect( Array.from( document.querySelectorAll( 'i' ) ) ).toEqual( [
			third,
			first,
			second,
		] );
		box.remove();
		await settled();
		theirs.body.append( box );
		await settled();
		expect( document.body.innerHTML ).toBe(
			'<i>3</i><i>1</i><div><i>2</i></div>'
		);
	} );

	it( 'hears what happens, with what a field holds', async () => {
		theirs.body.innerHTML =
			'<div><input name="a" value="1"><select><option>x</option><option>y</option></select></div>';
		const seen: unknown[] = [];
		theirs.addEventListener( 'input', ( event: any ) =>
			seen.push( [ event.target.localName, event.target.value ] )
		);
		await settled();
		const field = document.querySelector( 'input' )!;
		field.value = 'typed';
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		const list = document.querySelector( 'select' )!;
		list.selectedIndex = 1;
		list.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		expect( seen ).toEqual( [
			[ 'input', 'typed' ],
			[ 'select', 'y' ],
		] );

		steps = [];
		theirs.querySelector( 'input' ).value = '';
		theirs.querySelector( 'select' ).value = 'x';
		await settled();
		expect( [ field.value, list.value ] ).toEqual( [ '', 'x' ] );
	} );

	it( 'has what libraries ask a page for', async () => {
		expect( 'oninput' in theirs ).toBe( true );
		const { getSelection, HTMLIFrameElement } = own.window as any;
		expect( getSelection().anchorNode ).toBeNull();
		expect( theirs.body instanceof HTMLIFrameElement ).toBe( false );
		theirs.body.innerHTML = '<input>';
		await settled();
		const field = document.querySelector( 'input' )!;
		field.value = 'abc';
		field.setSelectionRange( 1, 2 );
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		const mine = theirs.querySelector( 'input' );
		expect( [ mine.selectionStart, mine.selectionEnd ] ).toEqual( [
			1, 2,
		] );
		mine.selectionEnd = 3;
		await settled();
		expect( field.selectionEnd ).toBe( 3 );
	} );

	it( 'keeps one circle of a name chosen', async () => {
		theirs.body.innerHTML =
			'<form><input type="radio" name="r" value="a" checked><input type="radio" name="r" value="b"></form>';
		await settled();
		document.querySelectorAll( 'input' )[ 1 ]!.click();
		const [ a, b ] = theirs.querySelectorAll( 'input' );
		expect( [ a.checked, b.checked ] ).toEqual( [ false, true ] );
		a.checked = true;
		await settled();
		expect(
			Array.from( document.querySelectorAll( 'input' ) ).map(
				( circle ) => circle.checked
			)
		).toEqual( [ true, false ] );
	} );

	it( 'hears at its window what bubbles to it', async () => {
		const pressed = vi.fn();
		( own.listeners.addEventListener as any )( 'keydown', pressed );
		await settled();
		document.body.dispatchEvent(
			new KeyboardEvent( 'keydown', { key: 'a', bubbles: true } )
		);
		expect( pressed ).toHaveBeenCalledWith(
			expect.objectContaining( { key: 'a' } )
		);
	} );

	it( 'is given a form’s fields; the browser sends nothing', async () => {
		theirs.body.innerHTML =
			'<form><input name="email" required><input type="checkbox" name="terms"><input name="off" value="x" disabled><button name="by" value="me">Send</button></form>';
		const sent: unknown[] = [];
		theirs.querySelector( 'form' ).onsubmit = ( event: any ) =>
			sent.push(
				Array.from(
					new ( own.window as any ).FormData(
						event.target,
						event.submitter
					)
				)
			);
		await settled();
		const button = document.querySelector( 'button' )!;
		const click = () => {
			const event = new MouseEvent( 'click', {
				bubbles: true,
				cancelable: true,
			} );
			button.dispatchEvent( event );
			return event;
		};
		// Not filled in: the browser says so, and nothing is told.
		expect( click().defaultPrevented ).toBe( true );
		await settled();
		expect( sent ).toEqual( [] );

		document.querySelector( 'input' )!.value = 'ada@shop.test';
		document
			.querySelector< HTMLInputElement >( '[type=checkbox]' )!
			.click();
		click();
		await settled();
		expect( sent ).toEqual( [
			[
				[ 'email', 'ada@shop.test' ],
				[ 'terms', 'on' ],
				[ 'by', 'me' ],
			],
		] );
	} );

	it( 'keeps a form with a word of the extension’s against a field from being sent', async () => {
		theirs.body.innerHTML =
			'<form><input name="code" type="email" required><input type="radio" name="size" value="s" required checked><input type="radio" name="size" value="l" required><button>Send</button></form>';
		const form = theirs.querySelector( 'form' );
		const [ code, , other ] = theirs.querySelectorAll( 'input' );
		let sent = 0;
		form.onsubmit = () => ( sent += 1 );
		code.addEventListener( 'input', () => undefined );
		await settled();
		expect( [ code.checkValidity(), other.checkValidity() ] ).toEqual( [
			false,
			true,
		] );
		const field = document.querySelector( 'input' )!;
		const type = async ( value: string ) => {
			field.value = value;
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			await settled();
		};
		await type( 'ada@shop.test' );
		expect( form.checkValidity() ).toBe( true );

		code.setCustomValidity( 'It is used.' );
		expect( [ code.validationMessage, code.validity.valid ] ).toEqual( [
			'It is used.',
			false,
		] );
		await settled();
		expect( field.validationMessage ).toBe( 'It is used.' );
		document.querySelector( 'button' )!.click();
		await settled();
		expect( sent ).toBe( 0 );

		// The browser's own check goes on under it.
		await type( 'ada' );
		code.setCustomValidity( '' );
		expect( code.checkValidity() ).toBe( false );
		await type( 'bo@shop.test' );
		await settled();
		document.querySelector( 'button' )!.click();
		await settled();
		expect( [ form.checkValidity(), sent ] ).toEqual( [ true, 1 ] );
	} );

	it( 'opens a link through the bridge, unless a listener stops it', async () => {
		const navigate = vi.fn( () => Promise.resolve() );
		( globalThis as any ).orillacart = { navigate };
		theirs.body.innerHTML =
			'<a href="edit.php"><b>1</b></a><a href="post.php" class="stop">2</a>';
		theirs.querySelector( '.stop' ).onclick = ( event: any ) =>
			event.preventDefault();
		await settled();
		for ( const at of [ 'b', '.stop' ] ) {
			const event = new MouseEvent( 'click', {
				bubbles: true,
				cancelable: true,
			} );
			document.querySelector( at )!.dispatchEvent( event );
			expect( event.defaultPrevented ).toBe( true );
		}
		expect( navigate.mock.calls ).toEqual( [ [ 'edit.php' ] ] );
		delete ( globalThis as any ).orillacart;
	} );

	it( 'says what to use where only the page can answer', () => {
		const canvas = theirs.createElement( 'canvas' );
		expect( [ canvas.width, canvas.height ] ).toEqual( [ 300, 150 ] );
		expect( () => canvas.getContext( 'webgl' ) ).toThrow(
			'await orillacart.canvas'
		);
		expect( () => canvas.toDataURL() ).toThrow( 'toBlob' );
	} );

	it( 'answers from what the window told of the layout, and asks for what it was not', async () => {
		theirs.body.innerHTML =
			'<div id="a" style="width: 40px; color: red"><i></i></div>';
		await settled();
		steps = [];
		const box = theirs.getElementById( 'a' );
		const { getComputedStyle: look } = own.window as any;
		expect( [ box.offsetWidth, look( box ).color ] ).toEqual( [
			40,
			'red',
		] );
		expect( look( box ).getPropertyValue( '--gap' ) ).toBe( '' );
		await settled();
		const id = own.idOf( box );
		expect( steps ).toEqual( [
			{ do: 'look', id, what: 'box' },
			{ do: 'look', id, what: 'style' },
			{ do: 'look', id, what: 'style', name: '--gap' },
		] );

		const inside = own.idOf( box.firstChild );
		const at = ( ...four: number[] ) => [ ...four, 1, 2, 30.4, 40, id ];
		own.told( {
			measured: {
				boxes: [
					[ id, at( 0, 0, 100, 50 ) ],
					[ inside, at( 10, 10, 20, 20 ) ],
				],
				styles: [ [ id, { 'padding-top': '4px', '--gap': '8px' } ] ],
			},
		} );
		expect( box.getBoundingClientRect() ).toMatchObject( {
			right: 100,
			bottom: 50,
		} );
		expect( [ box.offsetWidth, box.offsetParent ] ).toEqual( [ 30, box ] );
		const style = look( box );
		expect( [
			style.paddingTop,
			style.padding,
			style.display,
			style.getPropertyValue( '--gap' ),
		] ).toEqual( [ '4px', '4px 0px 0px', 'block', '8px' ] );
		expect( theirs.elementFromPoint( 15, 15 ) ).toBe( box.firstChild );
		expect( theirs.elementFromPoint( 40, 40 ) ).toBe( box );
		expect( theirs.elementFromPoint( 400, 40 ) ).toBeNull();
		expect( box.isEqualNode( box.cloneNode( true ) ) ).toBe( true );
		expect( box.isEqualNode( box.firstChild ) ).toBe( false );
	} );

	it( 'has what an observer watches watched once it is drawn, and lets it go', async () => {
		const { ResizeObserver, matchMedia } = own.window as any;
		const seen: unknown[] = [];
		const observer = new ResizeObserver( ( entries: any[] ) =>
			entries.forEach( ( { target, contentRect } ) =>
				seen.push( [ target.localName, contentRect.width ] )
			)
		);
		const part = theirs.createElement( 'b' );
		observer.observe( part );
		await settled();
		expect( steps ).toEqual( [] );
		theirs.body.append( part );
		await settled();
		const id = own.idOf( part );
		expect( steps.at( -1 ) ).toEqual( {
			do: 'watch',
			by: 1,
			id,
			as: 'size',
		} );
		const entries = [
			{ id, sizes: [ [ 20, 10 ] ] as Array< [ number, number ] > },
		];
		own.told( { observed: { by: 1, entries } } );
		observer.disconnect();
		own.told( { observed: { by: 1, entries } } );
		await settled();
		expect( seen ).toEqual( [ [ 'b', 20 ] ] );
		expect( steps.at( -1 ) ).toEqual( { do: 'unwatch', by: 1, id: null } );

		const dark = matchMedia( '(prefers-color-scheme: dark)' );
		const heard = vi.fn();
		dark.addEventListener( 'change', ( { matches }: any ) =>
			heard( matches )
		);
		expect( dark.matches ).toBe( false );
		own.told( { features: { 'prefers-color-scheme': 'dark' } } );
		own.told( { features: { 'prefers-color-scheme': 'dark' } } );
		expect( heard.mock.calls ).toEqual( [ [ true ] ] );
	} );

	it( 'makes the elements of its own that were there before their name was', async () => {
		theirs.body.innerHTML = '<x-one title="2"></x-one>';
		const one = theirs.querySelector( 'x-one' );
		const { HTMLElement: Html, customElements: names } = own.window as any;
		class One extends Html {
			static observedAttributes = [ 'title' ];
			said: string[] = [ 'made' ];
			attributeChangedCallback( name: string, _: null, value: string ) {
				this.said.push( name + value );
			}
			connectedCallback() {
				this.said.push( 'there' );
			}
		}
		names.define( 'x-one', One );
		expect( one ).toBeInstanceOf( One );
		expect( one.said ).toEqual( [ 'made', 'title2', 'there' ] );
		expect( theirs.createElement( 'x-one' ) ).toBeInstanceOf( One );
		expect( theirs.createElement( 'p' ) ).toBeInstanceOf( Html );
	} );

	it( 'follows no link it is asked to click, in the page or not', async () => {
		await begin();
		const followed: string[] = [];
		const link = ( id: number, name: string, children: Drawn[] = [] ) =>
			( {
				do: 'insert',
				into: 1,
				at: 0,
				node: {
					id,
					name: 'a',
					attributes: [
						[ 'href', `https://elsewhere.example/${ name }` ],
					],
					values: [],
					children,
				},
			} ) as unknown as Step;
		// What the browser does with a click nobody stopped, told by the link itself.
		const click = HTMLElement.prototype.click;
		HTMLElement.prototype.click = function () {
			const event = new MouseEvent( 'click', {
				bubbles: true,
				cancelable: true,
			} );
			this.dispatchEvent( event );
			if ( ! event.defaultPrevented ) {
				followed.push( this.localName );
			}
		};
		// A listener that throws is told to the window, and the click goes on.
		const thrown = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'error', thrown );
		try {
			drawnNow.take( [
				link( 9001, 'here' ),
				{ do: 'call', id: 9001, name: 'click', with: [] },
				link( 9002, 'removed' ),
				{ do: 'remove', id: 9002 },
				{ do: 'call', id: 9002, name: 'click', with: [] },
				link( 9003, 'named', [
					{
						id: 9004,
						name: 'form',
						attributes: [],
						values: [],
						children: [
							{
								id: 9005,
								name: 'input',
								attributes: [ [ 'name', 'closest' ] ],
								values: [],
								children: [],
							},
						],
					},
				] ),
				{ do: 'call', id: 9004, name: 'click', with: [] },
			] );
		} finally {
			HTMLElement.prototype.click = click;
			window.removeEventListener( 'error', thrown );
		}
		expect( document.querySelector( 'a form input' ) ).not.toBeNull();
		expect( followed ).toEqual( [] );
	} );
} );
