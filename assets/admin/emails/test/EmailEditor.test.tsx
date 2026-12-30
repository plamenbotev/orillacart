import type { MockedFunction } from 'vitest';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { Block } from '@wordpress/blocks';
import apiFetch from '@wordpress/api-fetch';

import type { EmailContent, EmailPiece } from '../api';
import { toBlocks, toPieces } from '../blocks';
import { EmailEditor } from '../EmailEditor';
import { lastWrite } from '../../shared/testing';
import { forgetContentLanguages } from '../../shared/Translations';
import { hasUnsavedChanges } from '../../shared/useUnsavedChanges';

vi.mock( '@wordpress/api-fetch' );
const mockedFetch = apiFetch as MockedFunction< typeof apiFetch >;

// The canvas is a document of its own, which jsdom does not load: what it holds, and what is written in it.
let canvas: {
	blocks: Block[];
	onChange: ( blocks: Block[], staged: boolean ) => void;
};
vi.mock( '../Canvas', () => ( {
	Canvas: ( props: typeof canvas & { layout?: ( c: null ) => unknown } ) => {
		canvas = props;
		return null;
	},
} ) );
const shows = () => toPieces( canvas.blocks );
const write = ( pieces: EmailPiece[] ) =>
	act( () => canvas.onChange( toBlocks( pieces ), false ) );

const layout = {
	subject: 'Welcome',
	pieces: [
		{ type: 'heading', text: 'Hello', level: 1 },
		{ type: 'text', text: 'Come in' },
	] as EmailPiece[],
};
const content: EmailContent = {
	name: 'account-welcome',
	kind: 'account_welcome',
	title: null,
	edited: false,
	updated_at: null,
	layout,
	default: layout,
	values: [ { name: 'first_name', label: 'First name', extension: null } ],
	places: [],
	parts: [],
	needs_parts: [],
	needs_places: [],
	needs_values: [],
	translations: [],
	provided: [ { text: 'Hello', locale: 'de_DE', words: 'Hallo' } ],
};
const look = { fonts: {}, font: 'system', foot: null };
const preview = {
	to: 'ada@example.com',
	subject: 'Welcome, Ada',
	html: '<p>Welcome</p>',
	text: 'Welcome',
	parts: {},
};

type Request = { path: string; method?: string; data?: unknown };

function serve( others: ( request: Request ) => unknown = () => undefined ) {
	mockedFetch.mockImplementation( ( options ) => {
		const request = options as Request;
		const answer = others( request );
		if ( answer !== undefined ) {
			return Promise.resolve( answer );
		}
		switch ( request.path ) {
			case '/orillacart/v1/content-languages':
				return Promise.resolve( [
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
				] );
			case '/orillacart/v1/email-look':
				return Promise.resolve( look );
			case '/orillacart/v1/emails/account-welcome/preview':
				return Promise.resolve( preview );
			default:
				return Promise.resolve( content );
		}
	} );
}

const open = async () => {
	render(
		<EmailEditor
			name="account-welcome"
			siteName="Lamps"
			onClose={ vi.fn() }
		/>
	);
	return screen.findByLabelText( 'Subject' );
};

afterEach( () => {
	mockedFetch.mockReset();
} );
beforeEach( () => {
	forgetContentLanguages();
} );

it( 'saves the email as it was written, and shows it as the shop kept it', async () => {
	const kept: EmailPiece[] = [
		{ type: 'text', text: '<strong>Hi</strong>' },
	];
	serve( ( { method } ) =>
		method === 'PUT'
			? {
					...content,
					edited: true,
					layout: { subject: 'Welcome!', pieces: kept },
				}
			: undefined
	);
	const user = userEvent.setup( { delay: null } );
	const subject = await open();
	const save = screen.getByRole( 'button', { name: 'Save' } );
	expect( save ).toBeDisabled();
	expect( hasUnsavedChanges() ).toBe( false );

	await user.type( subject, '!' );
	write( [ { type: 'text', text: '<b>Hi</b>' } ] );
	expect( hasUnsavedChanges() ).toBe( true );
	await user.click( save );

	expect( lastWrite( mockedFetch ) ).toEqual( {
		path: '/orillacart/v1/emails/account-welcome',
		method: 'PUT',
		data: {
			subject: 'Welcome!',
			pieces: [ { type: 'text', text: '<b>Hi</b>' } ],
			translations: [],
		},
	} );
	await waitFor( () => expect( shows() ).toEqual( kept ) );
	expect( hasUnsavedChanges() ).toBe( false );
} );

it( 'does not send an email with a button that goes nowhere', async () => {
	serve();
	const user = userEvent.setup( { delay: null } );
	await open();
	write( [ { type: 'button', text: 'Shop' } ] );
	expect(
		screen.getByRole( 'button', { name: 'Preview and test' } )
	).toBeDisabled();
	await user.click( screen.getByRole( 'button', { name: 'Save' } ) );
	expect(
		await screen.findByText( 'Choose where the button “Shop” goes.', {
			selector: '.components-notice__content',
		} )
	).toBeVisible();
	expect( mockedFetch ).not.toHaveBeenCalledWith(
		expect.objectContaining( { method: 'PUT' } )
	);
} );

it( 'is written in another language where its words stand, its layout staying', async () => {
	serve();
	const user = userEvent.setup( { delay: null } );
	await open();
	await user.selectOptions(
		await screen.findByLabelText( 'Language' ),
		'de_DE'
	);
	expect( shows() ).toEqual( [
		{ type: 'heading', text: 'Hallo', level: 1 },
		{ type: 'text', text: 'Come in' },
	] );
	write( [
		{ type: 'heading', text: 'Hallo', level: 1 },
		{ type: 'text', text: 'Komm herein' },
	] );
	// A piece more is no translation.
	write( [ { type: 'text', text: 'Nur eines' } ] );
	expect( shows() ).toEqual( [
		{ type: 'heading', text: 'Hallo', level: 1 },
		{ type: 'text', text: 'Komm herein' },
	] );
	await user.type( screen.getByLabelText( 'Subject' ), 'Willkommen' );
	await user.click( screen.getByRole( 'button', { name: 'Save' } ) );

	expect( lastWrite( mockedFetch ) ).toMatchObject( {
		data: {
			...layout,
			translations: [
				{ text: 'Come in', locale: 'de_DE', words: 'Komm herein' },
				{ text: 'Welcome', locale: 'de_DE', words: 'Willkommen' },
			],
		},
	} );
} );

it( 'shows the email as it would go, and says so when the test of it was refused', async () => {
	let sent = true;
	serve( ( { path } ) =>
		path.endsWith( '/test' ) ? { to: 'owner@shop.test', sent } : undefined
	);
	const user = userEvent.setup( { delay: null } );
	await open();
	await user.click(
		screen.getByRole( 'button', { name: 'Preview and test' } )
	);
	expect( await screen.findByTitle( 'Preview' ) ).toHaveAttribute(
		'srcdoc',
		preview.html
	);
	const test = screen.getByRole( 'button', { name: 'Send me a test' } );
	await user.click( test );
	expect(
		await screen.findByText( 'Test sent to owner@shop.test.', {
			selector: '.components-snackbar__content',
		} )
	).toBeInTheDocument();
	sent = false;
	await waitFor( () => expect( test ).toBeEnabled() );
	await user.click( test );
	expect(
		await screen.findByText( 'The mail system refused the test.', {
			selector: '.components-notice__content',
		} )
	).toBeVisible();
} );

it( 'says why an order email cannot be shown', async () => {
	mockedFetch.mockImplementation( ( options ) => {
		const { path } = options as Request;
		if ( path.endsWith( '/preview' ) ) {
			return Promise.reject( {
				code: 'orillacart_order_email_right',
				message: 'Ask a shop manager to preview this one.',
			} );
		}
		if ( path.endsWith( 'content-languages' ) ) {
			return Promise.resolve( [] );
		}
		return Promise.resolve( path.endsWith( 'look' ) ? look : content );
	} );
	const user = userEvent.setup( { delay: null } );
	await open();
	await user.click(
		screen.getByRole( 'button', { name: 'Preview and test' } )
	);
	expect(
		await screen.findByText( 'Ask a shop manager to preview this one.', {
			selector: '.components-notice__content',
		} )
	).toBeVisible();
	expect( screen.queryByTitle( 'Preview' ) ).not.toBeInTheDocument();
} );
