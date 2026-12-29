import type { MockedFunction } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';

import { ProductTokens, TermTokens } from '../CatalogTokens';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const TERMS = [
	{ id: 4, name: 'Shoes' },
	{ id: 9, name: 'Shoes' },
	{ id: 11, name: 'Hats' },
];

function Terms( { onChange }: { onChange: ( ids: number[] ) => void } ) {
	const [ ids, setIds ] = useState( [ 4, 9, 11 ] );
	return (
		<TermTokens
			label="Categories"
			terms={ TERMS }
			ids={ ids }
			onChange={ ( next ) => {
				setIds( next );
				onChange( next );
			} }
		/>
	);
}

const removeOf = ( text: string ): HTMLElement =>
	within(
		screen
			.getByText( text )
			.closest( '.components-form-token-field__token' ) as HTMLElement
	).getByRole( 'button', { name: 'Remove item' } );

function deferred< T >() {
	let resolve: ( value: T ) => void = () => undefined;
	const promise = new Promise< T >( ( done ) => {
		resolve = done;
	} );
	return { promise, resolve };
}

describe( 'the catalog pickers', () => {
	beforeEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'keep two categories with one name apart', async () => {
		const user = userEvent.setup( { delay: null } );
		const onChange = vi.fn();
		render( <Terms onChange={ onChange } /> );

		await user.click( removeOf( 'Hats' ) );
		expect( onChange ).toHaveBeenLastCalledWith( [ 4, 9 ] );

		await user.click( removeOf( 'Shoes (#4)' ) );
		expect( onChange ).toHaveBeenLastCalledWith( [ 9 ] );
	} );

	it( 'keep a product whose name is not loaded', async () => {
		const user = userEvent.setup( { delay: null } );
		mockedFetch.mockResolvedValue( [ { id: 3, name: 'Cap' } ] );
		const onChange = vi.fn();
		render(
			<ProductTokens
				label="Products"
				ids={ [ 3, 7 ] }
				onChange={ onChange }
				onError={ () => undefined }
			/>
		);

		await screen.findByText( 'Cap' );
		await user.click( removeOf( 'Cap' ) );
		expect( onChange ).toHaveBeenLastCalledWith( [ 7 ] );
	} );

	it( 'suggest the products found for the latest words, not an older answer', async () => {
		const user = userEvent.setup( { delay: null } );
		const answers = new Map< string, ReturnType< typeof deferred > >();
		mockedFetch.mockImplementation( ( options ) => {
			const path = ( options as { path: string } ).path;
			const search = new URL(
				path,
				'https://shop.test'
			).searchParams.get( 'search' );
			if ( search === null ) {
				return Promise.resolve( [] );
			}
			const answer = deferred< unknown >();
			answers.set( search, answer );
			return answer.promise;
		} );
		render(
			<ProductTokens
				label="Products"
				ids={ [] }
				onChange={ () => undefined }
				onError={ () => undefined }
			/>
		);

		const field = screen.getByLabelText( 'Products' );
		await user.type( field, 'ca' );
		await waitFor( () => expect( answers.has( 'ca' ) ).toBe( true ) );
		await user.type( field, 'p' );
		await waitFor( () => expect( answers.has( 'cap' ) ).toBe( true ) );

		answers.get( 'cap' )?.resolve( [ { id: 3, name: 'Cap' } ] );
		expect( await screen.findByText( 'Cap' ) ).toBeInTheDocument();
		answers.get( 'ca' )?.resolve( [ { id: 8, name: 'Cardigan' } ] );
		await new Promise( ( done ) => setTimeout( done, 20 ) );
		expect( screen.queryByText( 'Cardigan' ) ).not.toBeInTheDocument();
	} );
} );
