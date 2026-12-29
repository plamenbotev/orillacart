import type { MockedFunction } from 'vitest';
import type apiFetch from '@wordpress/api-fetch';

type Request = Parameters< typeof apiFetch >[ 0 ];

/**
 * The last request that changed something, in a test's mocked apiFetch: after a save the screen may load again,
 * so the last request of all can be a GET that came later.
 *
 * @param mock The mocked apiFetch.
 */
export function lastWrite(
	mock: MockedFunction< typeof apiFetch >
): Request | undefined {
	return mock.mock.calls
		.map( ( [ request ] ) => request )
		.filter(
			( request ) => ( request.method ?? 'GET' ).toUpperCase() !== 'GET'
		)
		.pop();
}

/** What fill() needs of a test's user-event session. */
interface Typist {
	click: ( element: Element ) => Promise< void >;
	paste: ( text: string ) => Promise< void >;
}

/**
 * Puts text in a field as one paste, in a test where what the field does with each key is not what is tested: a
 * whole screen renders again on each key typed, which on a busy machine took a long test past Jest's time limit.
 * Type key by key (user.type) where the keys are what is tested.
 *
 * @param user  The test's user-event session.
 * @param field The field.
 * @param text  The text.
 */
export async function fill(
	user: Typist,
	field: Element,
	text: string
): Promise< void > {
	await user.click( field );
	await user.paste( text );
}
