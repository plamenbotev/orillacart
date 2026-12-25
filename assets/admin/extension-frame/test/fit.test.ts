/**
 * Design 83: how tall a frame asks to be.
 */
import { fitting } from '../fit';

let shown = 100;
const screen = { innerWidth: 300 };
const tell = jest.fn();
const fit = () => fitting( document, screen, tell, () => shown );

beforeEach( () => {
	shown = 100;
	screen.innerWidth = 300;
	tell.mockClear();
} );

it( 'asks for what is shown, when it changes', () => {
	const { changed } = fit();
	changed();
	changed();
	shown = 60;
	changed();
	expect( tell.mock.calls ).toEqual( [ [ 100 ], [ 60 ] ] );
} );

it( 'does not grow after its own growth', () => {
	const { changed, resized } = fit();
	changed();
	// 100vh and a line's worth of padding: taller with each frame it is given.
	shown = 102;
	resized();
	changed();
	expect( tell.mock.calls ).toEqual( [ [ 100 ] ] );
	shown = 400;
	changed();
	expect( tell.mock.calls ).toEqual( [ [ 100 ], [ 400 ] ] );
} );

it( 'is measured anew in another width', () => {
	const { changed, resized } = fit();
	changed();
	screen.innerWidth = 200;
	shown = 180;
	resized();
	expect( tell ).toHaveBeenLastCalledWith( 180 );
} );
