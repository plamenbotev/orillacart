import type { ApiResult } from '../api';
import { allowButton, lockDrawn, send } from '../send';

type Answer = ApiResult< string >;

const ok = ( data: string ): Answer => ( { ok: true, status: 200, data } );

function deferred() {
	let resolve: ( answer: Answer ) => void = () => undefined;
	const promise = new Promise< Answer >( ( done ) => {
		resolve = done;
	} );
	return { promise, resolve };
}

function form(): HTMLFormElement {
	document.body.innerHTML =
		'<form><button type="submit">Pay</button><button type="submit" disabled>Off</button></form>';
	return document.querySelector( 'form' ) as HTMLFormElement;
}

const button = ( name: string ) =>
	Array.from( document.querySelectorAll( 'button' ) ).find(
		( found ) => found.textContent === name
	) as HTMLButtonElement;

describe( 'sending a storefront form', () => {
	it( 'locks the form while it sends, and sends once', async () => {
		const sending = form();
		const first = deferred();
		const request = jest.fn( () => first.promise );

		const answer = send( sending, request );
		expect( button( 'Pay' ).disabled ).toBe( true );
		await expect( send( sending, request ) ).resolves.toBeNull();
		expect( request ).toHaveBeenCalledTimes( 1 );

		first.resolve( ok( 'paid' ) );
		await expect( answer ).resolves.toEqual( ok( 'paid' ) );
		expect( button( 'Pay' ).disabled ).toBe( false );
		// A button another script turned off stays off.
		expect( button( 'Off' ).disabled ).toBe( true );
	} );

	it( "drops an older request's answer for the same input, and opens once both are done", async () => {
		const sending = form();
		const first = deferred();
		const second = deferred();

		const older = send( sending, () => first.promise, { input: 'file' } );
		const newer = send( sending, () => second.promise, { input: 'file' } );
		second.resolve( ok( 'second' ) );
		await expect( newer ).resolves.toEqual( ok( 'second' ) );
		expect( button( 'Pay' ).disabled ).toBe( true );

		first.resolve( ok( 'first' ) );
		await expect( older ).resolves.toBeNull();
		expect( button( 'Pay' ).disabled ).toBe( false );
	} );

	it( 'stays locked when the answer leaves the page, and opens after Back', async () => {
		const sending = form();

		await send( sending, () => Promise.resolve( ok( 'away' ) ), {
			leaves: () => true,
		} );
		expect( button( 'Pay' ).disabled ).toBe( true );
		await expect(
			send( sending, () => Promise.resolve( ok( 'again' ) ) )
		).resolves.toBeNull();

		const back = new Event( 'pageshow' ) as PageTransitionEvent;
		Object.defineProperty( back, 'persisted', { value: true } );
		window.dispatchEvent( back );
		expect( button( 'Pay' ).disabled ).toBe( false );
	} );

	it( 'opens the form when the request throws', async () => {
		const sending = form();

		await expect(
			send( sending, () => Promise.reject( new Error( 'offline' ) ) )
		).rejects.toThrow( 'offline' );
		expect( button( 'Pay' ).disabled ).toBe( false );
	} );

	it( 'locks the button that sends, and a button drawn anew while it sends', async () => {
		document.body.innerHTML =
			'<form><button type="button">Remove</button><div></div></form>';
		const sending = document.querySelector( 'form' ) as HTMLFormElement;
		const remove = button( 'Remove' );
		const first = deferred();

		const answer = send( remove, () => first.promise );
		expect( remove.disabled ).toBe( true );
		first.resolve( ok( 'removed' ) );
		await answer;
		expect( remove.disabled ).toBe( false );

		const placing = deferred();
		const placed = send( sending, () => placing.promise );
		const part = sending.querySelector( 'div' ) as HTMLElement;
		part.innerHTML = '<button type="submit">Place</button>';
		lockDrawn( sending, part );
		expect( button( 'Place' ).disabled ).toBe( true );
		// A reason of its own keeps it off after the request; none lets it back on.
		allowButton( sending, button( 'Place' ), true );
		placing.resolve( ok( 'placed' ) );
		await placed;
		expect( button( 'Place' ).disabled ).toBe( false );
	} );
} );
