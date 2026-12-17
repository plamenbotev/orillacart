import '@testing-library/jest-dom';
import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';

import { AdvancedScreen } from '../AdvancedScreen';
import { lastWrite } from '../../shared/testing';
import { serve, staffRoles } from '../testing';

jest.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as jest.MockedFunction< typeof apiFetch >;

const NOTICE = { selector: '.components-notice__content' };

describe( 'AdvancedScreen', () => {
	afterEach( () => mockedFetch.mockReset() );

	it( 'keeps the way downloads are sent only when the test file went through', async () => {
		serve( mockedFetch );
		const user = userEvent.setup();
		render( <AdvancedScreen /> );

		await user.selectOptions(
			await screen.findByRole( 'combobox', {
				name: 'Who sends the files',
			} ),
			'x_sendfile'
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Test and use' } )
		);

		expect(
			await screen.findByText(
				'The web server did not send the test file.',
				NOTICE
			)
		).toBeVisible();
		expect(
			screen.getByText( 'XSendFilePath /srv/downloads' )
		).toBeVisible();
		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/download-delivery',
			method: 'PUT',
			data: {
				method: 'x_sendfile',
				internal_prefix: '/orillacart-files/',
			},
		} );
	} );

	it( 'lists the staff roles, makes one of the shop’s rights, and removes the owner’s own', async () => {
		serve( mockedFetch, [], ( request ) =>
			request.path.startsWith( '/orillacart/v1/staff-roles' ) &&
			request.method !== undefined
				? Promise.resolve( { roles: staffRoles, rights: [] } )
				: undefined
		);
		const user = userEvent.setup();
		render( <AdvancedScreen /> );

		const desk = ( await screen.findByText( 'Order desk' ) ).closest(
			'tr'
		) as HTMLElement;
		expect( desk ).toHaveTextContent(
			'Orders: look and change · Customers: look'
		);
		expect(
			within( desk ).queryByRole( 'button', {
				name: 'Remove Order desk',
			} )
		).toBeNull();
		expect(
			screen.getByText( 'Returns clerk' ).closest( 'tr' )
		).toHaveTextContent( 'Orders: look · Refunds' );

		await user.click(
			screen.getByRole( 'button', { name: 'Add a role' } )
		);
		const add = screen.getByRole( 'button', { name: 'Add the role' } );
		await user.type(
			screen.getByRole( 'textbox', { name: 'Name' } ),
			'Stock keeper'
		);
		expect( add ).toBeDisabled();
		await user.selectOptions(
			screen.getByRole( 'combobox', { name: 'Catalog' } ),
			'change'
		);
		await user.selectOptions(
			screen.getByRole( 'combobox', { name: 'Reports' } ),
			'look'
		);
		await user.click( add );
		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/staff-roles',
			method: 'POST',
			data: {
				name: 'Stock keeper',
				rights: [ 'orillacart_catalog', 'orillacart_view_reports' ],
			},
		} );

		await user.click(
			await screen.findByRole( 'button', {
				name: 'Remove Returns clerk',
			} )
		);
		await user.click( screen.getByRole( 'button', { name: 'Remove' } ) );
		expect( lastWrite( mockedFetch ) ).toEqual( {
			path: '/orillacart/v1/staff-roles/orillacart_role_0a1b2c3d',
			method: 'DELETE',
		} );
	} );

	it( 'keeps the staff roles from whoever is not a full manager', async () => {
		window.orillacartAdmin = {
			page: 'advanced',
			group: 'Settings',
			tabs: [],
			rights: [ 'orillacart_settings', 'orillacart_view_settings' ],
		};
		serve( mockedFetch );
		render( <AdvancedScreen /> );

		await screen.findByRole( 'combobox', { name: 'Who sends the files' } );
		expect( screen.queryByText( 'Staff roles' ) ).toBeNull();
		expect(
			mockedFetch.mock.calls.some( ( [ options ] ) =>
				String( ( options as { path?: string } ).path ).includes(
					'staff-roles'
				)
			)
		).toBe( false );
		delete window.orillacartAdmin;
	} );
} );
