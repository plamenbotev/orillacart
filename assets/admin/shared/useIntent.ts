import { useCallback, useRef, useState } from '@wordpress/element';

interface Intended< T > {
	value: T;
	/** The server's copy when the value was meant: a newer copy (saved elsewhere, read again) wins over it. */
	basis: T;
	/** Whether the value is still being sent. */
	pending: boolean;
}

export interface IntentOptions< T > {
	/** Receives the server's answer to the latest value sent, to keep it where the record is kept. */
	onSaved?: ( answer: T ) => void;
	/** Receives a failure; the control goes back to the server's copy. */
	onError: ( error: unknown ) => void;
}

/**
 * A control that saves on each click (checkboxes, a toggle, a radio) and sends the whole of what it means, such as
 * the set of a customer's groups. A click changes what is meant at once, from what was meant last, not from the
 * server's last answer; the requests go one after another, the latest meaning last, so a quick second click is
 * neither lost nor undone by the first one's answer. A failure goes back to the server's copy.
 *
 * @param server  The server's copy.
 * @param send    Sends the whole value meant; resolves with the server's answer.
 * @param options Who keeps the answer, who hears of a failure.
 * @return What the control shows, the function that changes it, and whether a request runs.
 */
export function useIntent< T >(
	server: T,
	send: ( value: T ) => Promise< T >,
	options: IntentOptions< T >
): [ T, ( change: ( current: T ) => T ) => void, boolean ] {
	const [ intended, setIntended ] = useState< Intended< T > | null >( null );
	const shown =
		intended !== null && ( intended.pending || intended.basis === server )
			? intended.value
			: server;
	// What is meant now and the server's copy, for two clicks before the next render.
	const meant = useRef( shown );
	meant.current = shown;
	const serverNow = useRef( server );
	serverNow.current = server;
	const sendNow = useRef( send );
	sendNow.current = send;
	const handlers = useRef( options );
	handlers.current = options;
	const queued = useRef< { value: T } | null >( null );
	const running = useRef( false );

	const flush = useCallback( async () => {
		running.current = true;
		let answer: T | undefined;
		while ( queued.current !== null ) {
			const { value } = queued.current;
			queued.current = null;
			try {
				answer = await sendNow.current( value );
			} catch ( error ) {
				queued.current = null;
				running.current = false;
				setIntended( null );
				handlers.current.onError( error );
				return;
			}
		}
		running.current = false;
		if ( answer !== undefined ) {
			const saved = answer;
			setIntended( {
				value: saved,
				basis: serverNow.current,
				pending: false,
			} );
			handlers.current.onSaved?.( saved );
		}
	}, [] );

	const change = useCallback(
		( make: ( current: T ) => T ) => {
			const value = make( meant.current );
			meant.current = value;
			setIntended( { value, basis: serverNow.current, pending: true } );
			queued.current = { value };
			if ( ! running.current ) {
				void flush();
			}
		},
		[ flush ]
	);

	return [ shown, change, intended?.pending ?? false ];
}
