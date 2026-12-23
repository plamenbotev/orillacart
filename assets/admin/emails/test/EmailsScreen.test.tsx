import '@testing-library/jest-dom';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { readdirSync } from 'fs';
import { join } from 'path';

import { EmailsScreen } from '../EmailsScreen';
import { templateLabel } from '../templates';
import { lastWrite } from '../../shared/testing';
import { hasUnsavedChanges } from '../../shared/useUnsavedChanges';
import { forgetContentLanguages } from '../../shared/Translations';

jest.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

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
};

const shipped = {
	name: 'order-shipped',
	edited: false,
	previews: 'order_shipped',
	updated_at: null,
	source: '{% block subject %}Shipped{% endblock %}',
	file_source: '{% block subject %}Shipped{% endblock %}',
};

type Request = { path: string; method?: string; data?: unknown };

function serve( answer: ( request: Request ) => unknown ) {
	mockedFetch.mockImplementation( ( options ) =>
		Promise.resolve( answer( options as Request ) )
	);
}

describe( 'EmailsScreen', () => {
	it( 'names every template in words', () => {
		const files = readdirSync(
			join( __dirname, '../../../../templates/emails' )
		)
			.filter( ( file ) => file.endsWith( '.html.twig' ) )
			.map( ( file ) => file.replace( '.html.twig', '' ) );
		expect( files ).toContain( 'layout' );
		expect(
			files.filter( ( name ) => templateLabel( name ) === name )
		).toEqual( [] );
	} );

	afterEach( () => mockedFetch.mockReset() );
	beforeEach( () => forgetContentLanguages() );

	it( 'offers the codes for the words typed last, not an older answer that came late', async () => {
		let older: ( value: unknown ) => void = () => undefined;
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			if ( request.path.startsWith( '/orillacart/v1/email-templates' ) ) {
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
		Element.prototype.scrollIntoView = jest.fn();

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

	it( 'shows the site defaults and turns an email off', async () => {
		serve( ( request ) => {
			if ( request.path.startsWith( '/orillacart/v1/email-templates' ) ) {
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
		Element.prototype.scrollIntoView = jest.fn();
		await user.type(
			screen.getByLabelText( 'Coupon in the cart reminder' ),
			'COME'
		);
		await user.click(
			await screen.findByRole( 'option', { name: 'COMEBACK' } )
		);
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
			},
		} );
	} );

	it( 'previews an edited template, then saves it', async () => {
		serve( ( request ) => {
			switch ( request.path ) {
				case '/orillacart/v1/email-templates':
					return [ shipped ];
				case '/orillacart/v1/email-templates/order-shipped':
					return request.method === 'PUT'
						? {
								...shipped,
								edited: true,
								source: ( request.data as { source: string } )
									.source,
							}
						: shipped;
				case '/orillacart/v1/email-templates/order-shipped/preview':
					return {
						to: 'ada@example.com',
						subject: 'On its way',
						html: '<p>On its way</p>',
						text: 'On its way',
					};
				default:
					return settings;
			}
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );

		await user.click(
			await screen.findByRole( 'button', { name: 'Edit: Order shipped' } )
		);
		const source = await screen.findByLabelText( 'Template (Twig)' );
		expect( screen.getByRole( 'button', { name: 'Save' } ) ).toBeDisabled();
		await user.clear( source );
		await user.type( source, 'On its way' );
		await user.click( screen.getByRole( 'button', { name: 'Preview' } ) );

		expect( await screen.findByTitle( 'Preview' ) ).toHaveAttribute(
			'srcdoc',
			'<p>On its way</p>'
		);
		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/email-templates/order-shipped/preview',
			method: 'POST',
			data: { source: 'On its way', kind: null, order: null, locale: '' },
		} );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect(
			await screen.findByText( 'Template saved.', {
				selector: '.components-notice__content',
			} )
		).toBeVisible();
		expect(
			screen.getByRole( 'button', { name: 'Reset to the file' } )
		).toBeVisible();
	} );

	it( 'sends a test, and says so when the mail system refused it', async () => {
		let sent = true;
		serve( ( request ) => {
			switch ( request.path ) {
				case '/orillacart/v1/email-templates':
					return [ shipped ];
				case '/orillacart/v1/email-templates/order-shipped':
					return shipped;
				case '/orillacart/v1/email-templates/order-shipped/test':
					return { to: 'owner@shop.test', sent };
				default:
					return settings;
			}
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );
		await user.click(
			await screen.findByRole( 'button', { name: 'Edit: Order shipped' } )
		);
		const send = await screen.findByRole( 'button', {
			name: 'Send me a test',
		} );

		await user.click( send );
		expect(
			await screen.findByText( 'Test sent to owner@shop.test.', {
				selector: '.components-snackbar__content',
			} )
		).toBeVisible();

		sent = false;
		await waitFor( () => expect( send ).toBeEnabled() );
		await user.click( send );
		expect(
			await screen.findByText( 'The mail system refused the test.', {
				selector: '.components-notice__content',
			} )
		).toBeVisible();
	} );

	it( 'shows the preview asked for last, not an older one that came late', async () => {
		const answers: ( ( value: unknown ) => void )[] = [];
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			switch ( request.path ) {
				case '/orillacart/v1/email-templates':
					return Promise.resolve( [ shipped ] );
				case '/orillacart/v1/email-templates/order-shipped':
					return Promise.resolve( shipped );
				case '/orillacart/v1/email-templates/order-shipped/preview':
					return new Promise( ( resolve ) =>
						answers.push( resolve )
					);
				default:
					return Promise.resolve( settings );
			}
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );
		await user.click(
			await screen.findByRole( 'button', { name: 'Edit: Order shipped' } )
		);
		const source = await screen.findByLabelText( 'Template (Twig)' );
		const preview = ( html: string ) => ( {
			to: 'ada@example.com',
			subject: 'On its way',
			html,
			text: html,
		} );

		await user.click( screen.getByRole( 'button', { name: 'Preview' } ) );
		await waitFor( () => expect( answers ).toHaveLength( 1 ) );
		await act( async () => answers[ 0 ]?.( preview( '<p>first</p>' ) ) );
		await user.type( source, ' again' );
		await user.click( screen.getByRole( 'button', { name: 'Preview' } ) );
		await waitFor( () => expect( answers ).toHaveLength( 2 ) );
		await act( async () => answers[ 1 ]?.( preview( '<p>second</p>' ) ) );

		expect( await screen.findByTitle( 'Preview' ) ).toHaveAttribute(
			'srcdoc',
			'<p>second</p>'
		);
	} );

	it( 'says why an order email cannot be previewed without the right to look at orders', async () => {
		const refusal =
			'Order emails show a real order, and your role in the shop does not include looking at orders. Ask a shop manager to preview or test this one.';
		mockedFetch.mockImplementation( ( options ) => {
			const request = options as Request;
			switch ( request.path ) {
				case '/orillacart/v1/email-templates':
					return Promise.resolve( [ shipped ] );
				case '/orillacart/v1/email-templates/order-shipped':
					return Promise.resolve( shipped );
				case '/orillacart/v1/email-templates/order-shipped/preview':
					return Promise.reject( {
						code: 'orillacart_order_email_right',
						message: refusal,
						data: { status: 403 },
					} );
				default:
					return Promise.resolve( settings );
			}
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );

		await user.click(
			await screen.findByRole( 'button', { name: 'Edit: Order shipped' } )
		);
		await screen.findByLabelText( 'Template (Twig)' );
		await user.click( screen.getByRole( 'button', { name: 'Preview' } ) );

		expect(
			await screen.findByText( refusal, {
				selector: '.components-notice__content',
			} )
		).toBeVisible();
		expect( screen.queryByTitle( 'Preview' ) ).not.toBeInTheDocument();
	} );

	it( 'saves a template of its own for one of the site’s languages', async () => {
		const german = {
			...shipped,
			locale: 'de_DE',
			every_language: null,
		};
		serve( ( request ) => {
			if ( request.path === '/orillacart/v1/content-languages' ) {
				return [
					{
						code: 'en',
						locale: 'en_US',
						name: 'English',
						default: true,
					},
					{
						code: 'de',
						locale: 'de_DE',
						name: 'Deutsch',
						default: false,
					},
				];
			}
			if ( request.path === '/orillacart/v1/email-templates' ) {
				return [ shipped ];
			}
			if (
				request.path ===
				'/orillacart/v1/email-templates/order-shipped?locale=de_DE'
			) {
				return german;
			}
			if (
				request.path === '/orillacart/v1/email-templates/order-shipped'
			) {
				return request.method === 'PUT'
					? {
							...german,
							edited: true,
							source: ( request.data as { source: string } )
								.source,
						}
					: shipped;
			}
			return settings;
		} );
		const user = userEvent.setup( { delay: null } );
		render( <EmailsScreen /> );

		await user.click(
			await screen.findByRole( 'button', { name: 'Edit: Order shipped' } )
		);
		await user.selectOptions(
			await screen.findByLabelText( 'Language' ),
			'de_DE'
		);
		expect(
			await screen.findByText(
				'Readers in Deutsch get the template for every language. Saving keeps one of their own.'
			)
		).toBeVisible();
		const source = screen.getByLabelText( 'Template (Twig)' );
		await user.clear( source );
		await user.type( source, 'Unterwegs' );
		await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/email-templates/order-shipped',
			method: 'PUT',
			data: { source: 'Unterwegs', locale: 'de_DE' },
		} );
	} );
} );
