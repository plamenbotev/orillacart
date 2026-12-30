import type { MockedFunction } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { readdirSync, readFileSync } from 'fs';
import { join } from 'path';

import { EmailsScreen } from '../EmailsScreen';
import { emailName } from '../labels';
import { lastWrite } from '../../shared/testing';
import { hasUnsavedChanges } from '../../shared/useUnsavedChanges';
import { forgetContentLanguages } from '../../shared/Translations';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

const settings = {
	from_name: null,
	from_address: null,
	shop_address: null,
	disabled: [],
	default_name: 'Lamp Shop',
	default_address: 'owner@shop.test',
	kinds: [ 'order_received', 'new_order' ],
	reminder_days: 3,
	cart_reminder_hours: 4,
	cart_reminder_coupon: null,
	item_fields: [],
	item_fields_offered: [
		{
			name: 'product.courier.care',
			label: 'Care',
			extension: 'Courier',
		},
	],
};

type Request = { path: string; method?: string; data?: unknown };

function serve( answer: ( request: Request ) => unknown ) {
	mockedFetch.mockImplementation( ( options ) =>
		Promise.resolve( answer( options as Request ) )
	);
}

describe( 'EmailsScreen', () => {
	it( 'names every email in words', () => {
		const folder = join(
			__dirname,
			'../../../../src/Notifications/Application/Messages'
		);
		const names = readdirSync( folder ).flatMap( ( file ) =>
			Array.from(
				readFileSync( join( folder, file ), 'utf8' ).matchAll(
					/(?:new EmailMessage|self::refund)\(\s*'([a-z-]+)'/g
				),
				( [ , name = '' ] ) => name
			)
		);
		expect( names ).toContain( 'account-invited' );
		expect( names ).toContain( 'order-refunded-in-part' );
		expect(
			names.filter( ( name ) => emailName( name ) === name )
		).toEqual( [] );
	} );

	afterEach( () => {
		mockedFetch.mockReset();
	} );
	beforeEach( () => {
		forgetContentLanguages();
	} );

	it( 'opens the email its address names', async () => {
		window.history.replaceState( null, '', '?email=add-on-acme_1' );
		mockedFetch.mockImplementation( () => new Promise( () => undefined ) );
		render( <EmailsScreen /> );
		await waitFor( () =>
			expect(
				mockedFetch.mock.calls.map(
					( [ options ] ) => ( options as Request ).path
				)
			).toContain( '/orillacart/v1/emails/add-on-acme_1' )
		);
		window.history.replaceState( null, '', '?' );
	} );

	it( 'offers the codes for the words typed last, not an older answer that came late', async () => {
		let older: ( value: unknown ) => void = () => undefined;
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path.startsWith( '/orillacart/v1/emails' ) ) {
				return Promise.resolve( [] );
			}
			if ( request.path.includes( 'search=CO&' ) ) {
				return new Promise( ( resolve ) => {
					older = resolve;
				} );
			}
			if ( request.path.includes( 'search=COM&' ) ) {
				return Promise.resolve( {
					coupons: [ { code: 'COMEBACK' } ],
					total: 1,
				} );
			}
			if ( request.path.startsWith( '/orillacart/v1/coupons' ) ) {
				return Promise.resolve( { coupons: [], total: 0 } );
			}
			return Promise.resolve( settings );
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );
		Element.prototype.scrollIntoView = vi.fn();

		const field = await screen.findByLabelText(
			'Coupon in the cart reminder'
		);
		await user.type( field, 'CO' );
		await waitFor( () =>
			expect( mockedFetch ).toHaveBeenCalledWith( {
				path: expect.stringContaining( 'search=CO&' ),
			} )
		);
		await user.type( field, 'M' );
		expect(
			await screen.findByRole( 'option', { name: 'COMEBACK' } )
		).toBeVisible();

		await act( async () =>
			older( { coupons: [ { code: 'COMET' } ], total: 1 } )
		);
		expect(
			screen.queryByRole( 'option', { name: 'COMET' } )
		).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'option', { name: 'COMEBACK' } )
		).toBeVisible();
	} );

	it( 'lists an extension’s own emails by their title, apart from those always sent', async () => {
		const email = {
			edited: false,
			updated_at: null,
			title: null,
			extension: null,
		};
		serve( ( request ) =>
			request.path.startsWith( '/orillacart/v1/emails' )
				? [
						{ ...email, name: 'gift-card', kind: 'gift_card' },
						{
							...email,
							name: 'add-on-wishes_birthday',
							kind: 'extension',
							title: 'Birthday wishes',
							extension: 'Wishes (wishes)',
						},
					]
				: settings
		);
		render( <EmailsScreen /> );

		const table = await screen.findByRole( 'table', {
			name: 'Emails of extensions',
		} );
		expect( table ).toHaveTextContent( 'Birthday wishes' );
		expect( table ).toHaveTextContent( 'Wishes (wishes)' );
		expect(
			screen.getByRole( 'button', { name: 'Edit: Birthday wishes' } )
		).toBeVisible();
		expect(
			screen.getByRole( 'table', { name: 'Emails always sent' } )
		).not.toHaveTextContent( 'Birthday wishes' );
	} );

	it( 'shows the site defaults and turns an email off', async () => {
		serve( ( request ) => {
			if ( request.path.startsWith( '/orillacart/v1/emails' ) ) {
				return [];
			}
			if ( request.path.startsWith( '/orillacart/v1/coupons' ) ) {
				return { coupons: [ { code: 'COMEBACK' } ], total: 1 };
			}
			return request.method === undefined
				? settings
				: { ...settings, ...( request.data as object ) };
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );

		const name = await screen.findByLabelText( 'From name' );
		expect( name ).toHaveAttribute( 'placeholder', 'Lamp Shop' );
		await user.type(
			screen.getByLabelText( 'The shop’s own emails go to' ),
			'orders@shop.test'
		);
		await user.click( screen.getByLabelText( 'New order (to the shop)' ) );
		// A search box over all the codes, not the newest hundred. jsdom does not scroll lists.
		Element.prototype.scrollIntoView = vi.fn();
		await user.type(
			screen.getByLabelText( 'Coupon in the cart reminder' ),
			'COME'
		);
		await user.click(
			await screen.findByRole( 'option', { name: 'COMEBACK' } )
		);
		await user.click( screen.getByRole( 'checkbox', { name: 'Care' } ) );
		// Changes not saved keep the page from being left without asking.
		expect( hasUnsavedChanges() ).toBe( true );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		expect(
			await screen.findByText( 'Email settings saved.', {
				selector: '.components-notice__content',
			} )
		).toBeVisible();
		expect( hasUnsavedChanges() ).toBe( false );
		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/email-settings',
			method: 'PUT',
			data: {
				from_name: null,
				from_address: null,
				shop_address: 'orders@shop.test',
				disabled: [ 'new_order' ],
				reminder_days: 3,
				cart_reminder_hours: 4,
				cart_reminder_coupon: 'COMEBACK',
				item_fields: [ 'product.courier.care' ],
			},
		} );
	} );
} );
