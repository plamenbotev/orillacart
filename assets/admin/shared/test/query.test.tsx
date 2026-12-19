import '@testing-library/jest-dom';
import { act, render, screen } from '@testing-library/react';

import { remember, useSearch, useServer } from '../query';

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
} );
