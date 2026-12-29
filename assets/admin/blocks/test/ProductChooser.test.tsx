import type { MockedFunction } from 'vitest';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { ProductChooser } from '../ProductChooser';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

// The suggestions scroll to the one chosen; jsdom has no scrolling.
beforeAll( () => {
	Element.prototype.scrollIntoView = vi.fn();
} );

describe( 'ProductChooser', () => {
	it( 'offers what the latest words found, not what older words found later', async () => {
		const answers = new Map< string, () => void >();
		mockedFetch.mockImplementation(
			( options ) =>
				new Promise( ( resolve ) => {
					const words =
						new URL(
							String( options.path ),
							'https://shop.test'
						).searchParams.get( 'search' ) ?? '';
					answers.set( words, () =>
						resolve( [
							{
								id: words.length,
								name: `Shirt found for ${ words }`,
							},
						] )
					);
				} )
		);
		const user = userEvent.setup( { delay: null } );
		render(
			<ProductChooser
				label="Product"
				help="Which"
				value={ 0 }
				onChange={ () => undefined }
			/>
		);
		const field = screen.getByRole( 'combobox' );

		await user.type( field, 'sh' );
		await act( () => new Promise( ( done ) => setTimeout( done, 400 ) ) );
		await user.type( field, 'i' );
		await act( () => new Promise( ( done ) => setTimeout( done, 400 ) ) );
		await act( async () => answers.get( 'shi' )?.() );
		await act( async () => answers.get( 'sh' )?.() );

		// The suggestions mark the words typed, so they are read whole.
		const offered = await screen.findAllByRole( 'option' );
		expect( offered.map( ( option ) => option.textContent ) ).toEqual( [
			'Shirt found for shi',
		] );
	} );
} );
