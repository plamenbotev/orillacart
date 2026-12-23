import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { readdirSync, readFileSync } from 'fs';
import { join } from 'path';

import { SETTINGS_AREAS } from '../settingsAreas';
import { SettingsNav } from '../SettingsNav';

const TABS = [
	{ id: 'settings', label: 'General', href: '?page=orillacart-settings' },
	{ id: 'tax', label: 'Tax', href: '?page=orillacart-tax' },
	{ id: 'addon-rates', label: 'Rates', href: '?page=orillacart-addon-rates' },
];

/** The folder of each settings screen whose folder is not named as its page. */
const FOLDERS: Record< string, string > = {
	storefront: 'settings',
	pages: 'settings',
	invoices: 'settings',
	advanced: 'settings',
};

describe( 'SettingsNav', () => {
	beforeAll( () => {
		Element.prototype.scrollIntoView = jest.fn();
	} );

	it( 'lists the screens by area, an added one in the last, and marks the one shown', () => {
		render( <SettingsNav tabs={ TABS } current="tax" /> );

		expect(
			screen
				.getAllByRole( 'heading', { level: 2 } )
				.map( ( heading ) => heading.textContent )
		).toEqual( [ 'Your shop', 'Selling', 'Connections and tools' ] );
		expect( screen.getByRole( 'link', { name: 'Tax' } ) ).toHaveAttribute(
			'aria-current',
			'page'
		);
		expect( screen.getByRole( 'link', { name: 'Rates' } ) ).toBeVisible();
	} );

	it( 'finds a setting by a word of its name, on the screens this user may open', async () => {
		const user = userEvent.setup( { delay: null } );
		render( <SettingsNav tabs={ TABS } current="tax" /> );

		await user.type(
			screen.getByRole( 'searchbox', { name: 'Find a setting' } ),
			'stock low'
		);

		expect(
			screen.getByRole( 'link', { name: 'Low stock at' } )
		).toHaveAttribute(
			'href',
			'?page=orillacart-settings&setting=Low%20stock%20at'
		);
		expect( screen.queryByRole( 'link', { name: 'Tax' } ) ).toBeNull();

		await user.clear( screen.getByRole( 'searchbox' ) );
		await user.type( screen.getByRole( 'searchbox' ), 'webhooks' );
		expect( screen.getByText( /No setting has this name/ ) ).toBeVisible();
	} );

	it( 'puts the cursor in a setting of the screen shown', async () => {
		const user = userEvent.setup( { delay: null } );
		render(
			<>
				<SettingsNav tabs={ TABS } current="settings" />
				<label htmlFor="low">Low stock at</label>
				<input id="low" />
			</>
		);

		await user.type( screen.getByRole( 'searchbox' ), 'low stock' );
		await user.click(
			screen.getByRole( 'link', { name: 'Low stock at' } )
		);

		expect( screen.getByRole( 'textbox' ) ).toHaveFocus();
	} );

	it( 'names each setting as its screen does', () => {
		for ( const page of SETTINGS_AREAS.flatMap( ( area ) => area.pages ) ) {
			const folder = join(
				__dirname,
				'../../..',
				FOLDERS[ page.id ] ?? page.id
			);
			const source = readdirSync( folder )
				.filter( ( file ) => /\.tsx?$/.test( file ) )
				.map( ( file ) => readFileSync( join( folder, file ), 'utf8' ) )
				.join( '\n' );
			for ( const name of page.finds ) {
				expect( [ name, source.includes( `'${ name }'` ) ] ).toEqual( [
					name,
					true,
				] );
			}
		}
	} );
} );
