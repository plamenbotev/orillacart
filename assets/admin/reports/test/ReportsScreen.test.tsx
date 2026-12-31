import type { MockedFunction } from 'vitest';
import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { ReportsScreen } from '../ReportsScreen';
import type { RankingReport, ProductRow, SalesReport, Totals } from '../api';
import * as csv from '../csv';
import { change, day, presetOf } from '../periods';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

// Charts measure their box; jsdom has none.
globalThis.ResizeObserver = class {
	observe() {}
	unobserve() {}
	disconnect() {}
};

const frame = {
	from: '2030-03-01',
	to: '2030-03-31',
	interval: 'day' as const,
	previous_from: '2030-01-29',
	previous_to: '2030-02-28',
	currency: 'EUR',
	report_day: 'paid' as const,
	other_currencies: [ 'USD' ],
	pending: 3,
};

const totals = ( changes: Partial< Totals > = {} ): Totals => ( {
	orders: 10,
	items: 25,
	gross: '1100',
	discounts: '50',
	refunds: '50',
	shipping: '40',
	taxes: '200',
	total: '1290',
	customers: 8,
	new_customers: 5,
	net: '1000',
	total_sales: '1240',
	average_order: '129',
	...changes,
} );

const sales: SalesReport = {
	frame,
	totals: totals(),
	previous: totals( { net: '800', orders: 8, refunds: '0' } ),
	series: [
		{
			date: '2030-03-01',
			orders: 4,
			net: '400',
			total: '500',
			refunds: '0',
			previous_orders: 3,
			previous_net: '300',
		},
		{
			date: '2030-03-02',
			orders: 6,
			net: '600',
			total: '740',
			refunds: '50',
			previous_orders: 5,
			previous_net: '500',
		},
	],
	payments: [ { key: 'Bank transfer', orders: 10, total: '1290' } ],
	countries: [ { key: 'BG', orders: 10, total: '1290' } ],
	shipping: [ { key: '', orders: 10, total: '1290' } ],
	sources: [ { key: '', orders: 10, total: '1290' } ],
};

const products: RankingReport< ProductRow > = {
	frame,
	rows: [
		{
			product_id: 47,
			name: 'Desk Lamp',
			quantity: 5,
			given: 1,
			net: '295',
			orders: 4,
			previous_quantity: 2,
			previous_net: '118',
		},
	],
};

describe( 'ReportsScreen', () => {
	beforeEach( () => {
		window.history.replaceState(
			null,
			'',
			'/wp-admin/admin.php?page=orillacart-reports&from=2030-03-01&to=2030-03-31'
		);
		mockedFetch.mockReset();
		mockedFetch.mockImplementation( ( options ) =>
			Promise.resolve(
				String( options.path ).includes( '/reports/products' )
					? products
					: sales
			)
		);
	} );

	it.each( [
		[ 'paid', 'Sales count on the payment date.' ],
		[ 'placed', 'Sales count on the order date.' ],
	] )(
		'explains the %s rule and keeps refunds on their own date',
		async ( reportDay, caption ) => {
			mockedFetch.mockImplementation( () =>
				Promise.resolve( {
					...sales,
					frame: { ...frame, report_day: reportDay },
				} )
			);
			render( <ReportsScreen /> );

			const about = (
				await screen.findByRole( 'button', {
					name: 'Count every order again',
				} )
			).closest( 'p' );
			expect( about ).toHaveTextContent( caption );
			expect( about ).toHaveTextContent(
				'Refunds count on the day the money went back.'
			);
		}
	);

	it( 'says once that no order was paid, without a fall in every figure', async () => {
		mockedFetch.mockImplementation( () =>
			Promise.resolve( {
				...sales,
				totals: { ...sales.totals, orders: 0, net: '0' },
				previous: { ...sales.totals, orders: 8 },
			} )
		);
		render( <ReportsScreen /> );

		expect(
			await screen.findByText(
				'No paid orders in these days; the days compared with had 8.'
			)
		).toBeVisible();
		expect( screen.queryByText( /▼/ ) ).not.toBeInTheDocument();
	} );

	it( 'shows the period’s figures against the days before, and what it leaves out', async () => {
		render( <ReportsScreen /> );

		const net = (
			await screen.findByText( 'Net sales', {
				selector: '.orillacart-reports__kpi-label',
			} )
		).closest( '.orillacart-reports__kpi' ) as HTMLElement;
		expect( within( net ).getByText( '▲ 25.0 %' ) ).toBeInTheDocument();
		const refunds = screen
			.getByText( 'Refunds', {
				selector: '.orillacart-reports__kpi-label',
			} )
			.closest( '.orillacart-reports__kpi' ) as HTMLElement;
		expect( within( refunds ).getByText( 'new' ) ).toBeInTheDocument();
		expect(
			screen.getAllByText( /3 orders are still being counted/ ).length
		).toBeGreaterThan( 0 );
		// Notices are also read out, in a hidden region.
		expect(
			screen.getAllByText( /Orders paid in USD are left out/ ).length
		).toBeGreaterThan( 0 );
		expect( screen.getByText( 'Not shipped' ) ).toBeInTheDocument();
		// Every order came through the shop's own checkout: nothing to split.
		expect(
			screen.queryByText( 'Where orders came from' )
		).not.toBeInTheDocument();
		expect( mockedFetch.mock.calls[ 0 ]?.[ 0 ].path ).toBe(
			'/orillacart/v1/reports/sales?from=2030-03-01&to=2030-03-31&compare=previous&limit=10&sort=net'
		);
	} );

	it( 'splits sales between the shop’s checkout and AI agents once an agent sold', async () => {
		mockedFetch.mockImplementation( () =>
			Promise.resolve( {
				...sales,
				sources: [
					{ key: '', orders: 8, total: '1000' },
					{ key: 'agent:assistant.example', orders: 2, total: '290' },
				],
			} )
		);
		render( <ReportsScreen /> );

		const card = (
			await screen.findByText( 'Where orders came from' )
		).closest( '.components-card' ) as HTMLElement;
		expect(
			within( card ).getByText( 'The shop’s checkout' )
		).toBeInTheDocument();
		expect(
			within( card ).getByText( 'AI agent: assistant.example' )
		).toBeInTheDocument();
		expect( within( card ).getByText( /2 orders/ ) ).toBeInTheDocument();
	} );

	it( 'shows sales and tax after refunds, and what was refunded of each', async () => {
		window.history.replaceState( null, '', '?report=taxes' );
		mockedFetch.mockResolvedValue( {
			frame,
			rows: [
				{
					country: 'DE',
					region: null,
					level: 'country',
					code: 'DE',
					jurisdiction: 'Germany',
					percent: '20',
					orders: 2,
					taxable: '100',
					exempt: '0',
					tax: '20',
					refunded_taxable: '70',
					refunded_tax: '14',
				},
			],
		} );
		render( <ReportsScreen /> );

		const row = ( await screen.findByText( 'Germany' ) ).closest( 'tr' );
		const cells = within( row as HTMLElement )
			.getAllByRole( 'cell' )
			.slice( -5 )
			.map( ( cell ) =>
				Number( cell.textContent?.replace( /[^\d.]/g, '' ) )
			);
		expect( cells ).toEqual( [ 100, 0, 20, 70, 14 ] );
	} );

	it( 'ranks products and keeps the report in the address', async () => {
		const user = userEvent.setup( { delay: null } );
		render( <ReportsScreen /> );
		await screen.findByText( 'Bank transfer' );

		await user.click( screen.getByRole( 'tab', { name: 'Products' } ) );

		const row = (
			await screen.findByRole( 'link', { name: 'Desk Lamp' } )
		).closest( 'tr' ) as HTMLElement;
		expect( within( row ).getByText( '+150.0 %' ) ).toBeInTheDocument();
		expect( window.location.search ).toContain( 'report=products' );

		await user.selectOptions(
			screen.getByLabelText( 'Compare with' ),
			'year'
		);
		expect( mockedFetch.mock.lastCall?.[ 0 ].path ).toContain(
			'compare=year'
		);
	} );

	describe( 'across midnight in the shop', () => {
		beforeEach( () => {
			window.orillacartTimeZone = 'Europe/Sofia';
			vi.useFakeTimers( { toFake: [ 'Date' ] } ).setSystemTime(
				new Date( '2026-12-31T21:59:00Z' )
			);
		} );

		afterEach( () => {
			vi.useRealTimers();
			vi.restoreAllMocks();
			delete window.orillacartTimeZone;
		} );

		it.each( [
			[ 'today', '2027-01-01' ],
			[ 'yesterday', '2026-12-31' ],
			[ 'year', '2027-01-01' ],
		] )(
			'uses the day when choosing %s for the report, address and CSV',
			async ( key, date ) => {
				window.history.replaceState(
					null,
					'',
					'?page=orillacart-reports'
				);
				const download = vi
					.spyOn( csv, 'download' )
					.mockImplementation( () => {} );
				const user = userEvent.setup( { delay: null } );
				render( <ReportsScreen /> );
				await screen.findByText( 'Bank transfer' );
				const period = screen.getByLabelText( 'Period' );
				expect( period ).toHaveValue( '30d' );
				await user.click( period );

				vi.setSystemTime( new Date( '2026-12-31T22:01:00Z' ) );
				mockedFetch.mockImplementationOnce( () =>
					Promise.resolve( {
						...sales,
						frame: { ...frame, from: date, to: date },
						series: [ { ...sales.series[ 0 ]!, date } ],
					} )
				);
				await user.selectOptions( period, key );

				const range = `from=${ date }&to=${ date }`;
				expect( mockedFetch.mock.lastCall?.[ 0 ].path ).toContain(
					range
				);
				expect( window.location.search ).toContain( range );
				const button = screen.getByRole( 'button', {
					name: 'Download CSV',
				} );
				await waitFor( () => expect( button ).toBeEnabled() );
				await user.click( button );
				expect( download ).toHaveBeenCalledWith(
					`orillacart-sales-${ date }-${ date }.csv`,
					expect.stringContaining( `\r\n${ date },` )
				);
			}
		);

		it( 'keeps the dates in a saved address when Today becomes Yesterday', async () => {
			const range = 'from=2026-12-31&to=2026-12-31';
			window.history.replaceState(
				null,
				'',
				`?page=orillacart-reports&${ range }`
			);
			const user = userEvent.setup( { delay: null } );
			render( <ReportsScreen /> );
			await screen.findByText( 'Bank transfer' );
			const period = screen.getByLabelText( 'Period' );
			expect( period ).toHaveValue( 'today' );

			vi.setSystemTime( new Date( '2026-12-31T22:01:00Z' ) );
			await user.click( period );

			expect( period ).toHaveValue( 'yesterday' );
			expect( window.location.search ).toContain( range );
			expect( mockedFetch ).toHaveBeenCalledTimes( 1 );
		} );
	} );
} );

describe( 'report helpers', () => {
	it( 'puts the sales splits in one file, a row for each share', () => {
		expect(
			csv.splitsCsv( {
				...sales,
				payments: [ { key: 'stripe', orders: 2, total: '40.00' } ],
				countries: [ { key: 'BG', orders: 2, total: '40.00' } ],
				shipping: [ { key: '', orders: 1, total: '10.00' } ],
				sources: [
					{ key: '', orders: 1, total: '30.00' },
					{ key: 'agent:agent.example', orders: 1, total: '10.00' },
				],
			} )
		).toBe(
			'\uFEFFsplit,name,orders,total_sales\r\n' +
				'payment_method,stripe,2,40.00\r\n' +
				'country,BG,2,40.00\r\n' +
				'shipping,,1,10.00\r\n' +
				'source,,1,30.00\r\n' +
				'source,agent:agent.example,1,10.00'
		);
	} );

	it( 'writes CSV that spreadsheets open safely', () => {
		expect(
			csv.toCsv(
				[ 'name', 'net' ],
				[
					[ 'Lamp, large', '-5' ],
					[ '=HYPERLINK("x")', null ],
				]
			)
		).toBe( '﻿name,net\r\n"Lamp, large",-5\r\n"\'=HYPERLINK(""x"")",' );
	} );

	it( 'escapes a formula that starts like a number, or with a tab or CR', () => {
		expect(
			csv.toCsv(
				[ 'a' ],
				[
					[ "-1+1+cmd|' /C calc'!A0" ],
					[ '\t=1' ],
					[ '\r=1' ],
					[ '-5.25' ],
					[ -3 ],
				]
			)
		).toBe(
			"﻿a\r\n'-1+1+cmd|' /C calc'!A0\r\n'\t=1\r\n\"'\r=1\"\r\n-5.25\r\n-3"
		);
	} );

	it( 'names the period chosen and the change from the one before', () => {
		const today = new Date( 2030, 2, 31 );
		expect( presetOf( '2030-03-02', '2030-03-31', today ) ).toBe( '30d' );
		expect( presetOf( '2030-03-01', '2030-03-31', today ) ).toBe( 'month' );
		expect( presetOf( '2030-03-05', '2030-03-31', today ) ).toBe(
			'custom'
		);
		expect( day( new Date( 2030, 0, 5 ) ) ).toBe( '2030-01-05' );
		expect( [
			change( 120, 100 ),
			change( 5, 0 ),
			change( 0, 0 ),
			change( 5, null ),
		] ).toEqual( [ 20, null, 0, null ] );
	} );
} );
