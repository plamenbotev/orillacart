import '@testing-library/jest-dom';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { remember, useAction, useSearch, useServer } from '../query';

function deferred< T >() {
	let resolve: ( value: T ) => void = () => undefined;
	const promise = new Promise< T >( ( done ) => {
		resolve = done;
	} );
	return { promise, resolve };
}

function Search( {
	words,
	search,
}: {
	words: string;
	search: ( words: string ) => Promise< string >;
} ) {
	const found = useSearch( [ 'test-search' ], words, search, { delay: 0 } );
	return <p>{ found.data ?? 'nothing' }</p>;
}

function Record( { id }: { id: number } ) {
	const record = useServer( [ 'test-record', id ], () =>
		Promise.resolve( `record ${ id }` )
	);
	return <p>{ record.data ?? 'loading' }</p>;
}

describe( 'the server data', () => {
	it( 'shows the answer for the latest words, not an older one that came late', async () => {
		const answers = new Map(
			[ 'a', 'ab' ].map( ( words ) => [ words, deferred< string >() ] )
		);
		const search = ( words: string ) =>
			( answers.get( words ) ?? deferred< string >() ).promise;
		const { rerender } = render( <Search words="a" search={ search } /> );
		await act( () => new Promise( ( done ) => setTimeout( done, 5 ) ) );
		rerender( <Search words="ab" search={ search } /> );
		await act( () => new Promise( ( done ) => setTimeout( done, 5 ) ) );

		await act( async () => answers.get( 'ab' )?.resolve( 'for ab' ) );
		await act( async () => answers.get( 'a' )?.resolve( 'for a' ) );

		expect( await screen.findByText( 'for ab' ) ).toBeInTheDocument();
		expect( screen.queryByText( 'for a' ) ).not.toBeInTheDocument();
	} );

	it( 'shows a saved record wherever it is shown', async () => {
		render(
			<>
				<Record id={ 7 } />
				<Record id={ 7 } />
			</>
		);
		expect( await screen.findAllByText( 'record 7' ) ).toHaveLength( 2 );

		act( () => remember( [ 'test-record', 7 ], 'saved 7' ) );

		expect( await screen.findAllByText( 'saved 7' ) ).toHaveLength( 2 );
	} );

	it( 'shows what an action answered, runs it once while it runs, and says why it failed', async () => {
		const runs: ReturnType< typeof deferred< string > >[] = [];
		const failures: unknown[] = [];
		function Check() {
			const check = useAction(
				( what: string ) => {
					const run = deferred< string >();
					runs.push( run );
					return run.promise.then( ( answer ) => {
						if ( answer === 'fails' ) {
							throw new Error( `${ what } failed` );
						}
						return `${ what }: ${ answer }`;
					} );
				},
				{ onError: ( error ) => failures.push( error ) }
			);
			return (
				<>
					<button onClick={ () => void check.run( 'mail' ) }>
						Check
					</button>
					<button onClick={ check.clear }>Clear</button>
					<p>
						{ check.busy ? 'checking' : ( check.result ?? 'none' ) }
					</p>
				</>
			);
		}
		const user = userEvent.setup( { delay: null } );
		render( <Check /> );

		await user.click( screen.getByRole( 'button', { name: 'Check' } ) );
		// A second click while the first runs starts nothing.
		await user.click( screen.getByRole( 'button', { name: 'Check' } ) );
		expect( runs ).toHaveLength( 1 );
		expect( await screen.findByText( 'checking' ) ).toBeInTheDocument();
		await act( async () => runs[ 0 ]?.resolve( 'works' ) );
		expect( await screen.findByText( 'mail: works' ) ).toBeInTheDocument();

		await user.click( screen.getByRole( 'button', { name: 'Check' } ) );
		await act( async () => runs[ 1 ]?.resolve( 'fails' ) );
		expect( await screen.findByText( 'none' ) ).toBeInTheDocument();
		expect( failures ).toEqual( [ new Error( 'mail failed' ) ] );

		await user.click( screen.getByRole( 'button', { name: 'Check' } ) );
		await act( async () => runs[ 2 ]?.resolve( 'works' ) );
		expect( await screen.findByText( 'mail: works' ) ).toBeInTheDocument();
		await user.click( screen.getByRole( 'button', { name: 'Clear' } ) );
		expect( await screen.findByText( 'none' ) ).toBeInTheDocument();
	} );
} );
