import type { MockedFunction } from 'vitest';
import apiFetch from '@wordpress/api-fetch';
import { fireEvent, render, screen } from '@testing-library/react';

import { reportText, type Status } from '../api';
import { StatusScreen } from '../StatusScreen';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const status: Status = {
	checks: [
		{
			id: 'jobs',
			check: 'The shop’s background jobs',
			status: 'critical',
			finding: 'Nothing runs the shop’s background jobs',
			description: 'Make sure WP-Cron runs.',
			action_url: 'admin.php?page=orillacart-jobs',
			action_label: 'Background jobs',
		},
		{
			id: 'problems',
			check: 'Problems the shop logged',
			status: 'good',
			finding: 'The shop logged no problems in the last day',
			description: '',
			action_url: 'admin.php?page=orillacart-status',
			action_label: 'Open Status',
		},
	],
	sections: [
		{ title: 'Server', fields: [ { label: 'PHP', value: '8.4.26' } ] },
	],
};

describe( 'StatusScreen', () => {
	it( 'shows each check and what the shop runs on', async () => {
		const problems = {
			problems: [
				{
					id: 4,
					level: 'error',
					message:
						'An email could not be sent: SMTP connect() failed.',
					count: 3,
					first_at: '2026-10-21T08:00:00+00:00',
					last_at: '2026-10-21T09:00:00+00:00',
				},
			],
			total: 1,
			page: 1,
			per_page: 50,
		};
		const changes = {
			records: [
				{
					id: 1,
					user_id: 1,
					user: 'admin',
					area: 'payment-methods',
					route: 'PUT /payment-methods/{gateway}',
					path: '/payment-methods/paypal',
					values: { client_secret: '••••' },
					made_at: '2026-10-21T08:00:00+00:00',
				},
			],
			total: 1,
			page: 1,
			pages: 1,
			areas: [ 'payment-methods' ],
		};
		mockedFetch.mockImplementation( ( options ) => {
			const path = String( options.path );
			if ( path.startsWith( '/orillacart/v1/problems' ) ) {
				return Promise.resolve( problems );
			}
			if ( path === '/orillacart/v1/test-data' ) {
				return Promise.resolve( { orders: 0, customers: 0 } );
			}
			return Promise.resolve(
				path.startsWith( '/orillacart/v1/change-log' )
					? changes
					: status
			);
		} );

		render( <StatusScreen /> );

		await screen.findByText( 'Nothing runs the shop’s background jobs' );
		screen.getByText( 'Needs fixing' );
		expect(
			screen
				.getByRole( 'link', { name: 'Background jobs' } )
				.getAttribute( 'href' )
		).toBe( 'admin.php?page=orillacart-jobs' );
		// What is well, and what the shop runs on, are folded.
		screen.getByRole( 'heading', { name: '1 thing to look at' } );
		expect(
			screen.queryByText( 'The shop logged no problems in the last day' )
		).toBeNull();
		fireEvent.click(
			screen.getByRole( 'button', {
				name: '1 check found nothing wrong',
			} )
		);
		screen.getByText( 'The shop logged no problems in the last day' );
		// The status screen is no way on from the status screen.
		expect(
			screen.queryByRole( 'link', { name: 'Open Status' } )
		).toBeNull();
		expect( screen.queryByText( '8.4.26' ) ).toBeNull();
		fireEvent.click( screen.getByRole( 'button', { name: 'Show them' } ) );
		screen.getByText( '8.4.26' );
		await screen.findByText( 'PUT /payment-methods/{gateway}' );
		await screen.findByText(
			'An email could not be sent: SMTP connect() failed.'
		);
	} );

	it( 'asks whose the downloads folder is after the site moved or was copied', async () => {
		const posted: unknown[] = [];
		let claim: string | null = 'elsewhere';
		mockedFetch.mockImplementation( ( options ) => {
			const path = String( options.path );
			if ( path === '/orillacart/v1/download-storage/answer' ) {
				posted.push( options.data );
				claim = null;
			}
			if ( path === '/orillacart/v1/test-data' ) {
				return Promise.resolve( { orders: 0, customers: 0 } );
			}
			if ( path.startsWith( '/orillacart/v1/download-storage' ) ) {
				return Promise.resolve( {
					location: 'outside_web_root',
					directory: '/srv/orillacart-downloads/abc-site-1',
					reachable: null,
					nginx_rule: '',
					claim,
				} );
			}
			if ( path.startsWith( '/orillacart/v1/problems' ) ) {
				return Promise.resolve( {
					problems: [],
					total: 0,
					page: 1,
					per_page: 50,
				} );
			}
			if ( path.startsWith( '/orillacart/v1/change-log' ) ) {
				return Promise.resolve( {
					records: [],
					total: 0,
					page: 1,
					pages: 1,
					areas: [],
				} );
			}
			return Promise.resolve( {
				checks: [
					{
						id: 'downloads',
						check: 'The shop’s download files',
						status: claim === null ? 'good' : 'critical',
						finding:
							claim === null
								? 'The shop’s download files are private'
								: 'The shop does not know the downloads folder as its own',
						description: '',
						action_url: '',
						action_label: '',
					},
				],
				sections: [],
			} );
		} );

		render( <StatusScreen /> );

		const adopt = await screen.findByRole( 'button', {
			name: 'The site moved: adopt the folder',
		} );
		screen.getByRole( 'button', {
			name: 'This is a copy: start a new folder',
		} );
		fireEvent.click( adopt );

		await screen.findByRole( 'heading', { name: 'The shop is well' } );
		expect( posted ).toEqual( [ { answer: 'adopt' } ] );
	} );

	it( 'writes the report as plain text', () => {
		expect( reportText( status ) ).toBe(
			[
				'### Checks',
				'',
				'The shop’s background jobs: critical — Nothing runs the shop’s background jobs',
				'Problems the shop logged: good — The shop logged no problems in the last day',
				'',
				'### Server',
				'',
				'PHP: 8.4.26',
			].join( '\n' )
		);
	} );

	/**
	 * The status screen's server, with the test data as the test has it.
	 *
	 * @param testData Answers the test data's requests, by method.
	 */
	function serveWithTestData( testData: ( method: string ) => unknown ) {
		mockedFetch.mockImplementation( ( options ) => {
			const path = String( options.path );
			if ( path === '/orillacart/v1/test-data' ) {
				return Promise.resolve( testData( options.method ?? 'GET' ) );
			}
			if ( path.startsWith( '/orillacart/v1/problems' ) ) {
				return Promise.resolve( {
					problems: [],
					total: 0,
					page: 1,
					per_page: 50,
				} );
			}
			if ( path.startsWith( '/orillacart/v1/change-log' ) ) {
				return Promise.resolve( {
					records: [],
					total: 0,
					page: 1,
					pages: 1,
					areas: [],
				} );
			}
			return Promise.resolve( status );
		} );
	}

	const removeTestData = async () => {
		fireEvent.click(
			await screen.findByRole( 'button', {
				name: 'Remove the test data',
			} )
		);
		fireEvent.click(
			await screen.findByRole( 'button', { name: 'Remove them' } )
		);
	};

	it( 'counts the test data and removes it when asked', async () => {
		let data = { orders: 2, customers: 1 };
		const removed: string[] = [];
		serveWithTestData( ( method ) => {
			if ( method === 'DELETE' ) {
				removed.push( method );
				const gone = data;
				data = { orders: 0, customers: 0 };
				return gone;
			}
			return data;
		} );

		render( <StatusScreen /> );

		await screen.findByText( '2 test orders and 1 test customer.' );
		await removeTestData();

		await screen.findByText( 'The shop has no test data.' );
		expect( removed ).toHaveLength( 1 );
		expect(
			screen.queryByRole( 'button', { name: 'Remove the test data' } )
		).toBeNull();
	} );

	it( 'says which test orders stayed, and why', async () => {
		let data = { orders: 2, customers: 0 };
		serveWithTestData( ( method ) => {
			if ( method === 'DELETE' ) {
				data = { orders: 1, customers: 0 };
				return {
					orders: 1,
					customers: 0,
					held: [ { number: 1042, reason: 'It is being paid.' } ],
				};
			}
			return data;
		} );

		render( <StatusScreen /> );
		await screen.findByText( '2 test orders.' );
		await removeTestData();

		expect(
			await screen.findByText( '#1042: It is being paid.' )
		).toBeInTheDocument();
		expect(
			await screen.findByText( '1 test order.' )
		).toBeInTheDocument();
	} );
} );
