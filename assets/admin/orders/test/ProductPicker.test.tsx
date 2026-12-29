import type { MockedFunction } from 'vitest';
import { act, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { ProductPicker } from '../ProductPicker';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

type Request = { path: string };

const product = ( id: number, name: string, variation: string ) => ( {
	id,
	name,
	offered: [],
	bundle: null,
	variations: [ { id: id * 10, label: variation, option_ids: [] } ],
} );

describe( 'ProductPicker', () => {
	beforeAll( () => {
		// The combobox scrolls its list, which jsdom cannot.
		Element.prototype.scrollIntoView = vi.fn();
	} );
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	it( "never shows an earlier product's choices under the one chosen after it", async () => {
		const answers = new Map< string, ( value: unknown ) => void >();
		mockedFetch.mockImplementation( ( options ) => {
			const { path } = options as Request;
			if ( path.startsWith( '/orillacart/v1/product-choices' ) ) {
				return Promise.resolve( [
					{ id: 1, name: 'Lamp' },
					{ id: 2, name: 'Chair' },
				] );
			}
			return new Promise( ( resolve ) => answers.set( path, resolve ) );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <ProductPicker onPick={ vi.fn() } /> );

		const picker = screen.getByLabelText( 'Add a product' );
		await user.type( picker, 'L' );
		await user.click(
			await screen.findByRole( 'option', { name: 'Lamp' } )
		);
		await user.clear( picker );
		await user.type( picker, 'C' );
		await user.click(
			await screen.findByRole( 'option', { name: 'Chair' } )
		);

		// The chair answers first, the lamp after it.
		await act( async () =>
			answers.get( '/orillacart/v1/products/2' )?.(
				product( 2, 'Chair', 'Oak' )
			)
		);
		await act( async () =>
			answers.get( '/orillacart/v1/products/1' )?.(
				product( 1, 'Lamp', 'Brass' )
			)
		);

		const variation = await screen.findByLabelText( 'Variation' );
		expect(
			within( variation ).getByRole( 'option', { name: 'Oak' } )
		).toBeInTheDocument();
		expect(
			within( variation ).queryByRole( 'option', { name: 'Brass' } )
		).not.toBeInTheDocument();
	} );
} );
