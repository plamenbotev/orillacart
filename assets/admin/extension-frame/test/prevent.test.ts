/**
 * Design 83: what an element says beforehand that the browser is not to do.
 */
import { preventing } from '../prevent';

const key = ( id: string, name: string, more: KeyboardEventInit = {} ) => {
	const event = new KeyboardEvent( 'keydown', {
		key: name,
		bubbles: true,
		cancelable: true,
		...more,
	} );
	document.getElementById( id )?.dispatchEvent( event );
	return event.defaultPrevented;
};

const fire = ( id: string, type: string ) => {
	const event = new Event( type, { bubbles: true, cancelable: true } );
	document.getElementById( id )?.dispatchEvent( event );
	return event.defaultPrevented;
};

let drawn: () => void;
beforeAll( () => {
	drawn = preventing( document );
} );

beforeEach( () => {
	document.body.innerHTML =
		'<form data-oc-prevent="keydown:Control+K mousedown"><input name="closest"><input name="getAttribute"><input id="in" data-oc-prevent="keydown:ArrowDown keydown:Space beforeinput"></form><p id="out"></p><div id="map" data-oc-prevent="wheel keydown"></div>';
} );

it( 'stops the keys named, for the element and what is in it', () => {
	expect( key( 'in', 'ArrowDown' ) ).toBe( true );
	expect( key( 'in', ' ' ) ).toBe( true );
	expect( key( 'in', 'k', { ctrlKey: true } ) ).toBe( true );
	expect( key( 'in', 'k' ) ).toBe( false );
	expect( key( 'in', 'ArrowDown', { ctrlKey: true } ) ).toBe( false );
	expect( key( 'out', 'ArrowDown' ) ).toBe( false );
} );

it( 'never stops every key at once', () => {
	expect( key( 'map', 'Tab' ) ).toBe( false );
} );

it( 'stops typing and a press', () => {
	expect( fire( 'in', 'beforeinput' ) ).toBe( true );
	expect( fire( 'in', 'mousedown' ) ).toBe( true );
	expect( fire( 'in', 'paste' ) ).toBe( false );
	expect( fire( 'out', 'mousedown' ) ).toBe( false );
} );

it( 'stops the wheel only for who is in the frame', () => {
	const inside = jest.spyOn( document, 'hasFocus' ).mockReturnValue( false );
	expect( fire( 'map', 'wheel' ) ).toBe( false );
	drawn();
	expect( fire( 'map', 'wheel' ) ).toBe( false );
	inside.mockReturnValue( true );
	expect( fire( 'map', 'wheel' ) ).toBe( true );
	expect( fire( 'out', 'wheel' ) ).toBe( false );
} );
