import { useCallback, useRef, useState } from '@wordpress/element';

import { useSave } from './ui';
import { differs, useUnsavedChanges } from './useUnsavedChanges';

/**
 * What a save keeps of the form: the answer, except what was typed while the save ran, which stays as typed.
 * A form of named values is merged value by value; any other form is the answer unless it changed meanwhile.
 *
 * @param current The form now.
 * @param sent    The form as it was sent.
 * @param answer  The form as the server answered it.
 */
export function keepTyped< T >( current: T, sent: T, answer: T ): T {
	if ( ! isRecord( current ) || ! isRecord( sent ) || ! isRecord( answer ) ) {
		return differs( current, sent ) ? current : answer;
	}
	const kept: Record< string, unknown > = { ...answer };
	for ( const key of Object.keys( current ) ) {
		if ( differs( current[ key ], sent[ key ] ) ) {
			kept[ key ] = current[ key ];
		}
	}
	for ( const key of Object.keys( sent ) ) {
		// Taken out while the save ran.
		if ( ! ( key in current ) ) {
			delete kept[ key ];
		}
	}
	return kept as T;
}

function isRecord( value: unknown ): value is Record< string, unknown > {
	return (
		typeof value === 'object' && value !== null && ! Array.isArray( value )
	);
}

export interface FormOptions {
	/** Receives a save that failed. */
	onError: ( error: unknown ) => void;
	/** The leave guard's part the form is in, for a form rendered outside it (useLeaveGuard). */
	scope?: symbol;
	/** The values that are decimals: "2.5" typed is "2.50" saved. */
	decimals?: readonly string[];
}

export interface Form< T > {
	/** What the form shows. */
	draft: T;
	/** What is saved, as last loaded or saved. */
	saved: T;
	/** Whether the draft differs from what is saved. */
	dirty: boolean;
	/** Whether a save runs. */
	busy: boolean;
	/** Changes the draft. */
	set: ( change: T | ( ( draft: T ) => T ) ) => void;
	/** Changes one value of the draft. */
	edit: < K extends keyof T >( key: K, value: T[ K ] ) => void;
	/**
	 * Saves the draft: busy while it runs, a second save while it does starts nothing; done, the form is what the
	 * server answered, with what was typed meanwhile kept.
	 *
	 * @param work        Sends the draft as it was when the save began.
	 * @param after
	 * @param after.form  The form as the answer has it.
	 * @param after.saved What the toast says.
	 * @return The answer, or undefined when the save failed (the error went to onError).
	 */
	save: < R >(
		work: ( draft: T ) => Promise< R >,
		after: {
			form: ( answer: R, sent: T ) => T;
			saved?: string | ( ( answer: R ) => string );
		}
	) => Promise< R | undefined >;
	/** Puts the draft back to what is saved, or to a new saved copy. */
	reset: ( saved?: T ) => void;
}

/**
 * A form (design 79): the draft the owner edits, the copy that is saved, the leave guard while they differ, and
 * the busy flag of its save. When the record is loaded anew, the form follows it unless the owner has typed
 * something; then the typed draft stays, compared to the new copy.
 *
 * @param loaded  The record as loaded, as the form holds it.
 * @param options Who hears of a failed save, the guard's part, the decimals.
 */
export function useForm< T >( loaded: T, options: FormOptions ): Form< T > {
	const [ state, setState ] = useState( () => ( {
		draft: loaded,
		saved: loaded,
		loaded,
	} ) );
	// The draft as it is now, for a save that ends after more typing.
	const latest = useRef( state );
	latest.current = state;
	const decimals = options.decimals ?? [];

	let current = state;
	// Loaded anew (another card saved it, the list was read again): only a change of what it holds counts.
	if ( differs( loaded, state.loaded, decimals ) ) {
		const typed = differs( state.draft, state.saved, decimals );
		current = {
			draft: typed ? state.draft : loaded,
			saved: loaded,
			loaded,
		};
		setState( current );
	}

	const dirty = differs( current.draft, current.saved, decimals );
	useUnsavedChanges( dirty, options.scope );
	const [ busy, run ] = useSave( options.onError );

	const set = useCallback( ( change: T | ( ( draft: T ) => T ) ) => {
		setState( ( now ) => ( {
			...now,
			draft:
				typeof change === 'function'
					? ( change as ( draft: T ) => T )( now.draft )
					: change,
		} ) );
	}, [] );

	const edit = useCallback(
		< K extends keyof T >( key: K, value: T[ K ] ) =>
			set( ( draft ) => ( { ...draft, [ key ]: value } ) ),
		[ set ]
	);

	const save: Form< T >[ 'save' ] = async ( work, after ) => {
		const sent = latest.current.draft;
		// Wrapped, so an answer with no body (204) is told apart from a save that failed.
		const { saved } = after;
		const done = await run(
			() => work( sent ).then( ( answer ) => ( { answer } ) ),
			typeof saved === 'function'
				? ( { answer } ) => saved( answer )
				: saved
		);
		if ( done === undefined ) {
			return undefined;
		}
		const form = after.form( done.answer, sent );
		setState( ( now ) => ( {
			draft: keepTyped( now.draft, sent, form ),
			saved: form,
			loaded: now.loaded,
		} ) );
		return done.answer;
	};

	const reset = useCallback( ( saved?: T ) => {
		setState( ( now ) => ( {
			draft: saved ?? now.saved,
			saved: saved ?? now.saved,
			loaded: now.loaded,
		} ) );
	}, [] );

	return {
		draft: current.draft,
		saved: current.saved,
		dirty,
		busy,
		set,
		edit,
		save,
		reset,
	};
}
