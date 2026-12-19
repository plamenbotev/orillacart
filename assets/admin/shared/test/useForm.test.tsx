import '@testing-library/jest-dom';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { keepTyped, useForm } from '../useForm';
import { hasUnsavedChanges } from '../useUnsavedChanges';

interface Names {
	first: string;
	last: string;
}

function NameForm( {
	loaded,
	send,
}: {
	loaded: Names;
	send: ( names: Names ) => Promise< Names >;
} ) {
	const form = useForm( loaded, { onError: () => undefined } );
	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				void form.save( send, { form: ( answer ) => answer } );
			} }
		>
			<input
				aria-label="First"
				value={ form.draft.first }
				onChange={ ( event ) =>
					form.edit( 'first', event.target.value )
				}
			/>
			<input
				aria-label="Last"
				value={ form.draft.last }
				onChange={ ( event ) =>
					form.edit( 'last', event.target.value )
				}
			/>
			<button type="submit" aria-busy={ form.busy }>
				Save
			</button>
		</form>
	);
}

describe( 'useForm', () => {
	it( 'keeps what was typed while a save ran', async () => {
		let answer: ( names: Names ) => void = () => undefined;
		const send = jest.fn(
			( names: Names ) =>
				new Promise< Names >( ( resolve ) => {
					answer = () => resolve( { ...names, first: 'ADA' } );
				} )
		);
		const user = userEvent.setup( { delay: null } );
		render( <NameForm loaded={ { first: '', last: '' } } send={ send } /> );

		await user.type( screen.getByLabelText( 'First' ), 'Ada' );
		await user.click( screen.getByRole( 'button' ) );
		await user.type( screen.getByLabelText( 'Last' ), 'Lovelace' );
		await act( async () => answer( { first: 'Ada', last: '' } ) );

		// The answer's value for what was sent; the typing done meanwhile stays, and is still not saved.
		expect( screen.getByLabelText( 'First' ) ).toHaveValue( 'ADA' );
		expect( screen.getByLabelText( 'Last' ) ).toHaveValue( 'Lovelace' );
		expect( send ).toHaveBeenCalledWith( { first: 'Ada', last: '' } );
		expect( hasUnsavedChanges() ).toBe( true );
	} );

	it( 'follows the record loaded anew unless the owner typed, and not a new object holding the same', async () => {
		const user = userEvent.setup( { delay: null } );
		const send = () => Promise.resolve( { first: '', last: '' } );
		const { rerender } = render(
			<NameForm loaded={ { first: 'Ada', last: '' } } send={ send } />
		);

		rerender(
			<NameForm loaded={ { first: 'Ada', last: '' } } send={ send } />
		);
		await user.type( screen.getByLabelText( 'Last' ), 'L' );
		rerender(
			<NameForm loaded={ { first: 'Ada', last: '' } } send={ send } />
		);
		expect( screen.getByLabelText( 'Last' ) ).toHaveValue( 'L' );

		rerender(
			<NameForm loaded={ { first: 'Grace', last: '' } } send={ send } />
		);
		expect( screen.getByLabelText( 'First' ) ).toHaveValue( 'Ada' );
		expect( screen.getByLabelText( 'Last' ) ).toHaveValue( 'L' );
	} );

	it( 'takes a reload while nothing is typed', () => {
		const send = () => Promise.resolve( { first: '', last: '' } );
		const { rerender } = render(
			<NameForm loaded={ { first: 'Ada', last: '' } } send={ send } />
		);
		rerender(
			<NameForm loaded={ { first: 'Grace', last: '' } } send={ send } />
		);
		expect( screen.getByLabelText( 'First' ) ).toHaveValue( 'Grace' );
		expect( hasUnsavedChanges() ).toBe( false );
	} );
} );

describe( 'keepTyped', () => {
	it( 'drops what was sent, keeps what was typed after, and what was taken out', () => {
		expect(
			keepTyped< Record< string, string > >(
				{ a: '1', c: '3' },
				{ a: '1', b: '2' },
				{}
			)
		).toEqual( { c: '3' } );
	} );
} );
