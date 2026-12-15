import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { AgentsCard } from '../AgentsCard';
import type { AgentCommerce } from '../api';

jest.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const commerce = (
	changes: Partial< AgentCommerce > = {}
): AgentCommerce => ( {
	on: true,
	signatures_required: false,
	version: '2026-08-25',
	profile: 'https://shop.example/.well-known/ucp',
	rest: 'https://shop.example/wp-json/orillacart/v1/ucp',
	mcp: 'https://shop.example/wp-json/orillacart/v1/ucp/mcp',
	...changes,
} );

describe( 'AgentsCard', () => {
	beforeEach( () => mockedFetch.mockReset() );

	it( 'asks for signed requests only when the owner says so, and changes nothing else', async () => {
		mockedFetch.mockResolvedValueOnce( commerce() );
		mockedFetch.mockResolvedValueOnce(
			commerce( { signatures_required: true } )
		);
		render( <AgentsCard /> );
		const signed = await screen.findByLabelText(
			'Only agents that sign their requests'
		);
		expect( signed ).not.toBeChecked();

		await userEvent.click( signed );

		expect( mockedFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/agent-commerce',
			method: 'PUT',
			data: { signatures_required: true },
		} );
		expect(
			await screen.findByLabelText(
				'Only agents that sign their requests'
			)
		).toBeChecked();
	} );

	it( 'offers the choice only while agents may buy', async () => {
		mockedFetch.mockResolvedValueOnce( commerce( { on: false } ) );
		render( <AgentsCard /> );
		await screen.findByLabelText( 'Let shoppers’ agents buy here' );

		expect(
			screen.queryByLabelText( 'Only agents that sign their requests' )
		).not.toBeInTheDocument();
	} );
} );
