/**
 * Design 83: an extension's document in its worker and the frame's page, joined as the messages between them join
 * them: each message is copied, so nothing but data passes.
 */
import { mirror, type Mirror } from '../dom';
import { drawing, type Drawing } from '../draw';
import { hearing } from '../events';
import type { Read, Step } from '../wire';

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

	const begin = async ( screen: Read[] = [] ) => {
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
				root: [ [ 'dir', 'rtl' ] ],
				body: [],
				size: { width: 800, height: 600, ratio: 1 },
			},
			( sent ) => {
				steps.push( ...sent );
				drawn.take( copy( sent ) );
			}
		);
		theirs = own.window.document;
		await settled();
	};

	beforeEach( () => begin() );

	it( 'begins as the screen, and is drawn as it changes', async () => {
		await begin( [
			{
				name: 'p',
				attributes: [ [ 'id', 'hello' ] ],
				children: [ 'Hello' ],
			},
		] );
		expect( document.body.innerHTML ).toBe( '<p id="hello">Hello</p>' );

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
		const pressed = jest.fn();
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

	it( 'opens a link through the bridge, unless a listener stops it', async () => {
		const navigate = jest.fn( () => Promise.resolve() );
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
		const box = theirs.createElement( 'canvas' );
		expect( () => box.getBoundingClientRect() ).toThrow(
			'await orillacart.measure'
		);
		expect( () => box.getContext( '2d' ) ).toThrow(
			'await orillacart.canvas'
		);
	} );

	it( 'follows no link it is asked to click, in the page or not', async () => {
		await begin();
		const followed: string[] = [];
		const link = ( id: number, name: string, children: Read[] = [] ) =>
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
					} as unknown as Read,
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
