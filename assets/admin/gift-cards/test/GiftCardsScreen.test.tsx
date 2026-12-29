import type { MockedFunction } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { GiftCardsScreen } from '../GiftCardsScreen';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

type Request = { path: string; method?: string; data?: unknown };

const CARD = {
	id: 5,
	kind: 'gift_card',
	label: 'Gift card ····7KQ2',
	code_end: '7KQ2',
	initial: '50',
	balance: '50',
	currency: 'EUR',
	expires_at: null,
	active: true,
	recipient_name: 'Grace',
	recipient_email: '',
	message: '',
	order_id: null,
	customer_id: null,
	created_at: '2026-12-01T10:00:00+00:00',
};

const page = ( cards: ( typeof CARD )[] ) => ( {
	cards,
	total: cards.length,
	page: 1,
	pages: 1,
} );

function answering(
	gift: ( request: Request ) => Promise< unknown > | undefined
) {
	mockedFetch.mockImplementation( ( options ) => {
		const request = options as Request;
		const answer = gift( request );
		if ( answer !== undefined ) {
			return answer;
		}
		if ( request.path === '/orillacart/v1/gift-cards/settings' ) {
			return Promise.resolve( {
				product_ids: [],
				valid_months: null,
				paid_with_money_only: true,
			} );
		}
		if ( request.path === '/orillacart/v1/gift-cards/5' ) {
			return request.method === 'PUT'
				? Promise.resolve( {
						...CARD,
						...( request.data as object ),
					} )
				: Promise.resolve( { card: CARD, entries: [] } );
		}
		if ( request.path.startsWith( '/orillacart/v1/gift-cards' ) ) {
			return Promise.resolve( page( [ CARD ] ) );
		}
		return Promise.resolve( [] );
	} );
}

describe( 'GiftCardsScreen', () => {
	afterEach( () => {
		mockedFetch.mockReset();
	} );

	it( 'keeps a typed change of the balance while the card is switched off', async () => {
		answering( () => undefined );
		const user = userEvent.setup( { delay: null } );
		render( <GiftCardsScreen /> );

		await user.click(
			await screen.findByRole( 'button', { name: CARD.label } )
		);
		await user.type(
			await screen.findByLabelText( 'Add, or − to take off' ),
			'-5'
		);
		await user.click( screen.getByLabelText( 'Pays for orders' ) );

		await waitFor( () =>
			expect( mockedFetch ).toHaveBeenCalledWith( {
				path: '/orillacart/v1/gift-cards/5',
				method: 'PUT',
				data: { active: false, expires_at: null },
			} )
		);
		await waitFor( () =>
			expect(
				screen.getByLabelText( 'Pays for orders' )
			).not.toBeChecked()
		);
		expect( screen.getByLabelText( 'Add, or − to take off' ) ).toHaveValue(
			'-5'
		);
	} );

	it( 'shows the cards for the words typed last, not an older answer that came late', async () => {
		let older: ( value: unknown ) => void = () => undefined;
		answering( ( request ) => {
			if ( request.path.includes( 'search=a&' ) ) {
				return new Promise( ( resolve ) => {
					older = resolve;
				} );
			}
			if ( request.path.includes( 'search=ab' ) ) {
				return Promise.resolve(
					page( [ { ...CARD, label: 'For ab' } ] )
				);
			}
			return undefined;
		} );
		const user = userEvent.setup( { delay: null } );
		render( <GiftCardsScreen /> );

		const search = await screen.findByRole( 'searchbox' );
		await user.type( search, 'a' );
		await waitFor( () =>
			expect( mockedFetch ).toHaveBeenCalledWith( {
				path: expect.stringContaining( 'search=a&' ),
			} )
		);
		await user.type( search, 'b' );
		expect(
			await screen.findByRole( 'button', { name: 'For ab' } )
		).toBeVisible();

		await act( async () =>
			older( page( [ { ...CARD, label: 'For a' } ] ) )
		);
		expect(
			screen.queryByRole( 'button', { name: 'For a' } )
		).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'For ab' } )
		).toBeVisible();
	} );
} );
