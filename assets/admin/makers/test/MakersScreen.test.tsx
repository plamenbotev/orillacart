import type { MockedFunction } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { NEW_MAKER } from '../api';
import { MakersScreen } from '../MakersScreen';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

type Request = { path: string; method?: string; data?: unknown };

const agent = {
	...NEW_MAKER,
	id: 1,
	name: 'EU Agent GmbH',
	address: '1 Weg, Berlin',
	country: 'DE',
	contact: 'eu@example.com',
	in_eu: true,
	lacks_responsible: false,
};
const abroad = {
	...agent,
	id: 2,
	name: 'Shenzhen Lamps',
	country: 'CN',
	brand_ids: [ 7 ],
	in_eu: false,
	lacks_responsible: true,
};

describe( 'MakersScreen', () => {
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	/** Answers as the shop does; keeps what was sent. */
	function serve(): Request[] {
		const requests: Request[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			requests.push( request );
			if ( request.method === 'POST' ) {
				return Promise.resolve( {
					...( request.data as object ),
					id: 9,
					in_eu: false,
					lacks_responsible: false,
				} );
			}
			switch ( request.path ) {
				case '/orillacart/v1/makers':
					return Promise.resolve( [ agent, abroad ] );
				case '/orillacart/v1/countries':
					return Promise.resolve( [
						{ code: 'CN', name: 'China', in_eu: false },
						{ code: 'DE', name: 'Germany', in_eu: true },
					] );
				case '/orillacart/v1/invoice-settings':
					return Promise.resolve( {
						legal_name: 'Lamp Shop Ltd',
						address: '2 Road, Hamburg',
						email: 'shop@example.com',
					} );
				case '/orillacart/v1/settings':
					return Promise.resolve( { shop_country: 'DE' } );
				default:
					return Promise.resolve( [] );
			}
		} );
		return requests;
	}

	it( 'shows which maker lacks a responsible person in the EU', async () => {
		serve();
		render( <MakersScreen /> );

		expect( await screen.findByText( 'Shenzhen Lamps' ) ).toBeVisible();
		expect( screen.getByText( 'Missing' ) ).toBeVisible();
		expect( screen.getByText( 'brands: 1' ) ).toBeVisible();
		expect(
			screen.getByText( 'Not needed: it is in the EU' )
		).toBeVisible();
	} );

	it( 'asks for a responsible person of a maker outside the EU only', async () => {
		const requests = serve();
		const user = userEvent.setup( { delay: null } );
		render( <MakersScreen /> );
		await screen.findByText( 'Shenzhen Lamps' );
		await user.click(
			screen.getByRole( 'button', { name: 'Add a maker' } )
		);
		await user.click(
			await screen.findByRole( 'button', { name: /We make it/ } )
		);
		expect( screen.getByLabelText( 'Name' ) ).toHaveValue(
			'Lamp Shop Ltd'
		);
		expect( screen.getByLabelText( 'Country' ) ).toHaveValue( 'DE' );
		expect(
			screen.queryByLabelText( 'Responsible person in the EU' )
		).toBeNull();

		await user.selectOptions( screen.getByLabelText( 'Country' ), 'CN' );
		await user.selectOptions(
			screen.getByLabelText( 'Responsible person in the EU' ),
			'EU Agent GmbH'
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Save the maker' } )
		);

		expect(
			await screen.findByText( 'Lamp Shop Ltd was saved.', {
				selector: '.components-notice__content',
			} )
		).toBeVisible();
		expect(
			requests.find( ( request ) => request.method === 'POST' )?.data
		).toEqual( {
			...NEW_MAKER,
			name: 'Lamp Shop Ltd',
			address: '2 Road, Hamburg',
			contact: 'shop@example.com',
			country: 'CN',
			responsible_id: 1,
		} );
	} );
} );
