import type { MockedFunction } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { downloadText } from '../../shared/exports';
import { ImportCard } from '../ImportCard';

vi.mock( '@wordpress/api-fetch' );
vi.mock( '../../shared/exports' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const ready = {
	id: 3,
	filename: 'products.csv',
	status: 'ready',
	columns: [
		{
			id: 'sku',
			label: 'SKU',
			add_on: false,
			chosen: true,
			importable: true,
		},
		{
			id: 'id',
			label: 'Product ID',
			add_on: false,
			chosen: true,
			importable: false,
		},
	],
	ignored: [ 'colour' ],
	rows: 2,
	done: 0,
	created: 0,
	updated: 0,
	failed: 0,
	errors: [],
	created_at: '2026-10-20T10:00:00+00:00',
	finished_at: null,
	stalled: false,
};

describe( 'ImportCard', () => {
	afterEach( () => {
		mockedFetch.mockReset();
		vi.mocked( downloadText ).mockClear();
	} );

	it( 'uploads a file, starts it and shows what came of its rows', async () => {
		let polls = 0;
		mockedFetch.mockImplementation( ( options ) => {
			const { path, method } = options as {
				path: string;
				method?: string;
			};
			if ( path.endsWith( '/latest' ) ) {
				return Promise.resolve( { import: null } );
			}
			if ( method === 'POST' && path.endsWith( '/start' ) ) {
				return Promise.resolve( {
					...ready,
					status: 'running',
					done: 1,
				} );
			}
			if ( method === 'POST' ) {
				return Promise.resolve( ready );
			}
			polls++;
			return Promise.resolve( {
				...ready,
				status: 'done',
				done: 2,
				updated: 1,
				failed: 1,
				errors: [
					'Row 3: price: "lots" is not an amount such as 19.90.',
				],
			} );
		} );
		const user = userEvent.setup( { delay: null } );
		const { container } = render( <ImportCard interval={ 10 } /> );

		const input = container.querySelector(
			'input[type="file"]'
		) as HTMLInputElement;
		await user.upload(
			input,
			new File( [ 'sku,price\nX,1\n' ], 'products.csv', {
				type: 'text/csv',
			} )
		);

		expect(
			await screen.findByText( 'products.csv has 2 rows. It changes:' )
		).toBeVisible();
		expect(
			screen.getByText( 'Product ID (finds the row)' )
		).toBeVisible();
		expect( screen.getByText( 'Left as they are: colour.' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: 'Download error summary' } )
		).not.toBeInTheDocument();
		await user.click(
			screen.getByRole( 'button', { name: 'Start the import' } )
		);

		expect(
			await screen.findByText(
				'products.csv is imported: 0 added, 1 updated, 1 refused.',
				// The notice, not what it says to screen readers.
				{ selector: '.components-notice__content' }
			)
		).toBeVisible();
		expect(
			screen.getByText(
				'Row 3: price: "lots" is not an amount such as 19.90.'
			)
		).toBeVisible();
		expect( polls ).toBe( 1 );
	} );

	it.each( [
		{ status: 'done', failed: 0, shown: 0 },
		{ status: 'done', failed: 200, shown: 200 },
		{ status: 'done', failed: 201, shown: 200 },
		{ status: 'failed', failed: 0, shown: 0 },
		{ status: 'failed', failed: 200, shown: 200 },
		{ status: 'failed', failed: 201, shown: 200 },
	] )(
		'shows $shown row reasons for $failed refusals when the import is $status',
		async ( { status, failed, shown } ) => {
			const errors = Array.from(
				{ length: shown },
				( _, index ) => `Row ${ index + 2 }: invalid price.`
			);
			const stopped = status === 'failed';
			const reason = `Row ${ failed + 3 }: the import stopped here: file unreadable.`;
			mockedFetch.mockResolvedValue( {
				import: {
					...ready,
					status,
					rows: failed + ( stopped ? 2 : 1 ),
					done: failed + 1,
					updated: 1,
					failed,
					errors: stopped ? [ ...errors, reason ] : errors,
				},
			} );
			render( <ImportCard /> );

			expect(
				await screen.findByText(
					new RegExp( `1 updated, ${ failed } refused` ),
					{
						selector: '.components-notice__content',
					}
				)
			).toBeVisible();
			expect(
				screen.queryByText( /^Showing reasons for/ )?.textContent
			).toBe(
				shown < failed
					? 'Showing reasons for the first 200 of 201 refused rows.'
					: undefined
			);
			expect( screen.queryAllByRole( 'listitem' ) ).toHaveLength( shown );
			expect( screen.queryAllByText( reason ) ).toHaveLength(
				stopped ? 1 : 0
			);
			const downloads = screen.queryAllByRole( 'button', {
				name: 'Download error summary',
			} );
			expect( downloads ).toHaveLength( stopped || shown > 0 ? 1 : 0 );
		}
	);

	it( 'saves only the visible summary by keyboard without another request', async () => {
		const row = 'Ред 27: невалидна цена.';
		const stopped = 'Файлът не може да бъде прочетен.';
		mockedFetch.mockResolvedValue( {
			import: {
				...ready,
				filename: 'цени.csv',
				status: 'failed',
				rows: 30,
				done: 26,
				created: 23,
				updated: 2,
				failed: 1,
				errors: [ row, stopped ],
			},
		} );
		const user = userEvent.setup( { delay: null } );
		render( <ImportCard /> );
		const button = await screen.findByRole( 'button', {
			name: 'Download error summary',
		} );
		button.focus();
		await user.keyboard( '{Enter}' );

		expect( downloadText ).toHaveBeenCalledTimes( 1 );
		expect( downloadText ).toHaveBeenCalledWith(
			'product-import-errors.txt',
			[
				'The import of цени.csv stopped before its end: 23 added, 2 updated, 1 refused.',
				stopped,
				row,
			].join( '\n' ),
			'plain'
		);
		expect( mockedFetch ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'discards an import whose worker stopped for good', async () => {
		const calls: string[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const { path, method } = options as {
				path: string;
				method?: string;
			};
			calls.push( `${ method ?? 'GET' } ${ path }` );
			if ( path.endsWith( '/latest' ) ) {
				return Promise.resolve( {
					import: {
						...ready,
						status: 'running',
						done: 1,
						stalled: true,
					},
				} );
			}
			return Promise.resolve( null );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <ImportCard interval={ 10 } /> );

		const discard = await screen.findByRole( 'button', {
			name: 'Discard the import',
		} );
		expect(
			screen.queryByRole( 'button', { name: 'Download error summary' } )
		).not.toBeInTheDocument();
		await user.click( discard );

		expect(
			await screen.findByText( 'Choose a products file' )
		).toBeVisible();
		expect( calls ).toEqual( [
			'GET /orillacart/v1/imports/products/latest',
			'DELETE /orillacart/v1/imports/products/3',
		] );
	} );
} );
