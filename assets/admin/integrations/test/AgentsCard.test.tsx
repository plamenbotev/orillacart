import type { MockedFunction } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { hasUnsavedChanges } from '../../shared/useUnsavedChanges';
import { AgentsCard } from '../AgentsCard';
import type { AgentCommerce } from '../api';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const commerce = (
	changes: Partial< AgentCommerce > = {}
): AgentCommerce => ( {
	on: true,
	signatures_required: false,
	platforms: 'any',
	platform_names: [],
	linking: false,
	link_platforms: [],
	linking_available: true,
	version: '2026-08-25',
	profile: 'https://shop.example/.well-known/ucp',
	rest: 'https://shop.example/wp-json/orillacart/v1/ucp',
	mcp: 'https://shop.example/wp-json/orillacart/v1/ucp/mcp',
	activity: { days: 30, platforms: [], errors: [], sales: null },
	...changes,
} );

describe( 'AgentsCard', () => {
	beforeEach( () => {
		mockedFetch.mockReset();
	} );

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

	it( 'shows what agents did and what stopped them, once there is any', async () => {
		mockedFetch.mockResolvedValueOnce( commerce() );
		const { unmount } = render( <AgentsCard /> );
		await screen.findByLabelText( 'Let shoppers’ agents buy here' );
		expect( screen.queryByRole( 'table' ) ).not.toBeInTheDocument();
		unmount();

		mockedFetch.mockResolvedValueOnce(
			commerce( {
				activity: {
					days: 30,
					platforms: [
						{
							platform: 'assistant.example',
							started: 12,
							handed: 7,
							completed: 3,
							last: '2026-12-14',
							abandoned: 9,
						},
					],
					sales: {
						currency: 'EUR',
						platforms: {
							'assistant.example': { orders: 2, total: '180.5' },
						},
					},
					errors: [
						{
							at: '2026-12-15T10:00:00+00:00',
							platform: 'assistant.example',
							operation: 'create_checkout',
							code: 'signature_missing',
							text: 'This shop takes signed requests only.',
						},
					],
				},
			} )
		);
		render( <AgentsCard /> );

		const row = (
			await screen.findByRole( 'rowheader', {
				name: 'assistant.example',
			} )
		).closest( 'tr' ) as HTMLElement;
		expect(
			Array.from( row.querySelectorAll( 'td' ) )
				.slice( 0, 5 )
				.map( ( cell ) => cell.textContent )
		).toEqual( [ '12', '7', '3', '9', '2' ] );
		expect( row ).toHaveTextContent( '180.50' );
		expect( row ).toHaveTextContent( '2026-12-14' );
		expect(
			screen.getByText( 'What stopped agents lately' )
		).toBeInTheDocument();
		expect( screen.getByText( 'signature_missing' ) ).toBeInTheDocument();
		expect(
			screen.getByText( 'This shop takes signed requests only.' )
		).toBeInTheDocument();
	} );

	it( 'shows the sales only to staff who may see the reports', async () => {
		mockedFetch.mockResolvedValueOnce(
			commerce( {
				activity: {
					days: 30,
					platforms: [
						{
							platform: 'assistant.example',
							started: 12,
							handed: 7,
							completed: 3,
							last: '2026-12-14',
							abandoned: 9,
						},
					],
					errors: [],
					sales: null,
				},
			} )
		);
		render( <AgentsCard /> );

		await screen.findByRole( 'rowheader', { name: 'assistant.example' } );
		expect(
			screen.queryByRole( 'columnheader', { name: 'Sales' } )
		).not.toBeInTheDocument();
		expect(
			screen.queryByRole( 'columnheader', { name: 'Paid orders' } )
		).not.toBeInTheDocument();
	} );

	it( 'lets the owner say which platforms may buy, and names them only then', async () => {
		mockedFetch.mockResolvedValueOnce( commerce() );
		mockedFetch.mockResolvedValueOnce(
			commerce( { platforms: 'except' } )
		);
		mockedFetch.mockResolvedValueOnce(
			commerce( {
				platforms: 'except',
				platform_names: [ 'pushy.example' ],
			} )
		);
		render( <AgentsCard /> );
		const which = await screen.findByLabelText(
			'Platforms whose agents may buy'
		);
		expect(
			screen.queryByLabelText( 'Platforms turned away, one a line' )
		).not.toBeInTheDocument();

		await userEvent.selectOptions( which, 'except' );
		expect( mockedFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/agent-commerce',
			method: 'PUT',
			data: { platforms: 'except' },
		} );

		await userEvent.type(
			await screen.findByLabelText( 'Platforms turned away, one a line' ),
			'pushy.example\n'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save the list' } )
		);
		expect( mockedFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/agent-commerce',
			method: 'PUT',
			data: { platform_names: [ 'pushy.example' ] },
		} );
	} );

	it( 'lets buyers link their account only to the platforms the owner names', async () => {
		mockedFetch.mockResolvedValueOnce( commerce() );
		mockedFetch.mockResolvedValueOnce( commerce( { linking: true } ) );
		mockedFetch.mockResolvedValueOnce(
			commerce( {
				linking: true,
				link_platforms: [ 'agents.example.com' ],
			} )
		);
		render( <AgentsCard /> );
		expect(
			screen.queryByLabelText( 'Platforms that may ask, one a line' )
		).not.toBeInTheDocument();

		await userEvent.click(
			await screen.findByLabelText(
				'Buyers may link their account to an agent'
			)
		);
		expect( mockedFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/agent-commerce',
			method: 'PUT',
			data: { linking: true },
		} );

		await userEvent.type(
			await screen.findByLabelText(
				'Platforms that may ask, one a line'
			),
			' agents.example.com {enter}{enter}'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save the platforms' } )
		);
		expect( mockedFetch ).toHaveBeenLastCalledWith( {
			path: '/orillacart/v1/agent-commerce',
			method: 'PUT',
			data: { link_platforms: [ 'agents.example.com' ] },
		} );
		expect(
			await screen.findByLabelText( 'Platforms that may ask, one a line' )
		).toHaveValue( 'agents.example.com' );
	} );

	it( 'says so where the site cannot offer linking', async () => {
		mockedFetch.mockResolvedValueOnce(
			commerce( { linking_available: false } )
		);
		render( <AgentsCard /> );

		expect(
			await screen.findByText( /it needs pretty permalinks and https/ )
		).toBeInTheDocument();
		expect(
			screen.queryByLabelText(
				'Buyers may link their account to an agent'
			)
		).not.toBeInTheDocument();
	} );

	it( 'keeps a list of platforms typed while it is saved, and asks before it is left unsaved', async () => {
		let answer: ( value: AgentCommerce ) => void = () => undefined;
		mockedFetch.mockImplementation( ( options ) =>
			options.method === 'PUT'
				? new Promise( ( resolve ) => {
						answer = resolve;
					} )
				: Promise.resolve( commerce( { platforms: 'only' } ) )
		);
		const user = userEvent.setup( { delay: null } );
		render( <AgentsCard /> );
		const list = await screen.findByLabelText(
			'Platforms that may buy, one a line'
		);

		await user.type( list, 'a.example' );
		expect( hasUnsavedChanges() ).toBe( true );
		await user.click(
			screen.getByRole( 'button', { name: 'Save the list' } )
		);
		answer(
			commerce( { platforms: 'only', platform_names: [ 'a.example' ] } )
		);

		await waitFor( () => expect( hasUnsavedChanges() ).toBe( false ) );
		expect( list ).toHaveValue( 'a.example' );
	} );
} );
