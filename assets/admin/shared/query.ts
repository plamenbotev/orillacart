import {
	QueryClient,
	QueryClientProvider,
	useMutation,
	useQuery,
	type QueryKey,
} from '@tanstack/react-query';
import { createElement, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';

/**
 * The server's data on the admin screens (design 79): one cache for the page, so a record saved in one place
 * shows saved everywhere it is shown, and a list or search shows only the answer for what is asked now, never an
 * older answer that came back late.
 *
 * A screen reads through useServer() and useSearch() with a key from its data module, and after a save puts the
 * saved record under its key (remember()) or asks for a list again (reload()). What an action answers once (a
 * test's result, a key made, a check) shows through useAction(). Only this module talks to TanStack Query.
 */
export const queryClient = new QueryClient( {
	defaultOptions: {
		// A failure shows at once, as the screens always did; the shop owner retries.
		queries: { retry: false, refetchOnWindowFocus: false },
		mutations: { retry: false },
	},
} );

/**
 * Around an admin screen's root: the page's one cache.
 *
 * @param props
 * @param props.children The screen.
 */
export function ServerData( { children }: { children: ReactNode } ) {
	return createElement(
		QueryClientProvider,
		{ client: queryClient },
		children
	);
}

export type { QueryKey };

export interface Server< T > {
	/** The answer for the key asked now; undefined while it loads or when it failed. */
	data: T | undefined;
	/** Why it failed; null otherwise. */
	error: unknown;
	/** Whether the first answer for the key is still on its way. */
	loading: boolean;
	/** Whether any request for the key runs, a reload included. */
	fetching: boolean;
	/** Asks again. */
	reload: () => void;
}

export interface ServerOptions {
	/** False to wait: nothing is asked while it is (a search too short, a record not chosen yet). */
	enabled?: boolean;
	/** Shows the previous key's answer while the next one loads (a list paged or filtered), not nothing. */
	keepPrevious?: boolean;
	/** Read once for the page: what does not change while it is open (the shop's languages, declared fields). */
	once?: boolean;
	/** Receives a failure, once for each. */
	onError?: ( error: unknown ) => void;
}

/**
 * A read's answer, or a failure for none: a request that answers nothing is not data to show.
 *
 * @param load Reads it.
 */
async function answered< T >( load: () => Promise< T > ): Promise< T > {
	const answer = await load();
	if ( answer === undefined ) {
		throw new Error(
			__( 'The shop answered nothing. Reload the page.', 'orillacart' )
		);
	}
	return answer;
}

/**
 * Server data read for a key: only the answer for the key asked now is shown.
 *
 * @param key     The key, from the data module: the same record has the same key on every screen.
 * @param load    Reads it.
 * @param options Whether to ask yet, whether to keep the previous answer, and who hears of a failure.
 */
export function useServer< T >(
	key: QueryKey,
	load: () => Promise< T >,
	options: ServerOptions = {}
): Server< T > {
	const query = useQuery< T >(
		{
			queryKey: key,
			queryFn: () => answered( load ),
			enabled: options.enabled ?? true,
			...( options.once === true && { staleTime: Infinity } ),
			...( options.keepPrevious === true && {
				placeholderData: ( previous ) => previous,
			} ),
		},
		queryClient
	);
	// The handler of the latest render; a new function each render is no new failure.
	const onError = useRef( options.onError );
	onError.current = options.onError;
	const { error, errorUpdatedAt } = query;
	// Once for each failure: errorUpdatedAt tells two failures apart.
	useEffect( () => {
		if ( error !== null && errorUpdatedAt > 0 ) {
			onError.current?.( error );
		}
	}, [ error, errorUpdatedAt ] );
	return {
		data: query.data,
		error: query.error,
		loading: query.isPending && query.fetchStatus !== 'idle',
		fetching: query.isFetching,
		reload: () => void query.refetch(),
	};
}

/**
 * A value that follows another after it has been still for a while: what a search asks for while the owner types.
 *
 * @param value The value typed.
 * @param delay How long it must stay the same, in milliseconds.
 */
export function useSettled< T >( value: T, delay: number ): T {
	const [ settled, setSettled ] = useState( value );
	useEffect( () => {
		const timer = setTimeout( () => setSettled( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );
	return settled;
}

/**
 * A search as the owner types: asked once the words have been still for a moment, and only the answer for the
 * latest words is shown; the previous answer stays while the next one loads.
 *
 * @param key     The search's key, from the data module; the words are added to it.
 * @param words   The words typed.
 * @param search  Searches for the words.
 * @param options When to search (a minimum, a record chosen), and who hears of a failure; delay in milliseconds.
 */
export function useSearch< T >(
	key: QueryKey,
	words: string,
	search: ( words: string ) => Promise< T >,
	options: Omit< ServerOptions, 'keepPrevious' > & { delay?: number } = {}
): Server< T > & { words: string } {
	const settled = useSettled( words, options.delay ?? 300 );
	const server = useServer( [ ...key, settled ], () => search( settled ), {
		...options,
		keepPrevious: true,
	} );
	return { ...server, words: settled };
}

/**
 * Puts a record the server answered under its key, so every screen and card showing it shows it saved.
 *
 * @param key    The record's key.
 * @param record The record, or a change of what is there.
 */
export function remember< T >(
	key: QueryKey,
	record: T | ( ( current: T | undefined ) => T | undefined )
): void {
	queryClient.setQueryData< T >( key, record );
}

/**
 * The record under a key, if it was read.
 *
 * @param key The record's key.
 */
export function remembered< T >( key: QueryKey ): T | undefined {
	return queryClient.getQueryData< T >( key );
}

/**
 * Asks again for everything under a key (a list, after a change to one of its rows).
 *
 * @param key The key, or the start of the keys.
 */
export function reload( key: QueryKey ): Promise< void > {
	return queryClient.invalidateQueries( { queryKey: key } );
}

export interface Action< A, T > {
	/** What the latest run answered; undefined before one, while it runs, after it failed, or once cleared. */
	result: T | undefined;
	/** Whether a run is on its way. */
	busy: boolean;
	/**
	 * Runs the action; while a run is on its way, another starts nothing (a key is made once however often the
	 * button is pressed), so the result is always the latest run's.
	 *
	 * @param input What the run is given.
	 * @return The answer, or undefined when the run failed (the failure went to onError) or did not start.
	 */
	run: ( input: A ) => Promise< T | undefined >;
	/** Takes the result away (a notice dismissed, a choice changed). */
	clear: () => void;
}

/**
 * An action the owner starts whose answer the screen shows for once, not server data kept under a key: a test
 * run, a connection checked, a key made (shown only now), what a removal left. Only the latest run's answer shows.
 *
 * @param work            Runs it.
 * @param options         Who hears of a failure.
 * @param options.onError Receives a failure, once for each.
 */
export function useAction< A, T >(
	work: ( input: A ) => Promise< T >,
	options: { onError?: ( error: unknown ) => void } = {}
): Action< A, T > {
	const handlers = useRef( options );
	handlers.current = options;
	// The flag in the mutation shows on a later render; the ref stops a second click before it.
	const running = useRef( false );
	const mutation = useMutation< T, unknown, A >(
		{
			mutationFn: work,
			onError: ( error ) => handlers.current.onError?.( error ),
		},
		queryClient
	);
	return {
		result: mutation.data,
		busy: mutation.isPending,
		run: ( input ) => {
			if ( running.current ) {
				return Promise.resolve( undefined );
			}
			running.current = true;
			return mutation
				.mutateAsync( input )
				.catch( () => undefined )
				.finally( () => {
					running.current = false;
				} );
		},
		clear: () => mutation.reset(),
	};
}
