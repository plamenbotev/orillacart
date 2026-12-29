import type { MockedFunction } from 'vitest';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import type { ProblemPage } from '../api';
import { ProblemsCard } from '../ProblemsCard';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const pageOf = ( page: number ): ProblemPage => ( {
	problems: [
		{
			id: page,
			level: 'warning',
			message: `Problem on page ${ page }`,
			count: 1,
			first_at: '2026-10-21T08:00:00+00:00',
			last_at: '2026-10-21T09:00:00+00:00',
		},
	],
	total: 100,
	page,
	per_page: 50,
} );

describe( 'ProblemsCard', () => {
	it( 'shows the page asked for last, not an older page that came back late', async () => {
		const waiting: ( () => void )[] = [];
		let first = true;
		mockedFetch.mockImplementation( ( options ) => {
			const page = Number(
				/page=(\d+)/.exec( String( options.path ) )?.[ 1 ] ?? 1
			);
			if ( first ) {
				first = false;
				return Promise.resolve( pageOf( page ) );
			}
			return new Promise( ( resolve ) =>
				waiting.push( () => resolve( pageOf( page ) ) )
			);
		} );
		const user = userEvent.setup( { delay: null } );
		render( <ProblemsCard /> );
		await screen.findByText( 'Problem on page 1' );

		// Older, then Newer again before the older page came back.
		await user.click( screen.getByRole( 'button', { name: 'Older' } ) );
		await user.click( screen.getByRole( 'button', { name: 'Newer' } ) );
		// The newer request answers first, the older one last.
		await act( async () => waiting.pop()?.() );
		await act( async () => waiting.pop()?.() );

		expect( await screen.findByText( 'Page 1 of 2' ) ).toBeVisible();
		expect( screen.getByText( 'Problem on page 1' ) ).toBeVisible();
		expect(
			screen.queryByText( 'Problem on page 2' )
		).not.toBeInTheDocument();
	} );
} );
