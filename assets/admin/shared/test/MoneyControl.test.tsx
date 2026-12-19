import '@testing-library/jest-dom';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from '@wordpress/element';

import { amountProblem, decimalProblem, MoneyControl } from '../MoneyControl';
import { readAmount } from '../money';

function Field( { decimals }: { decimals: number } ) {
	const [ value, setValue ] = useState( '' );
	return (
		<>
			<MoneyControl
				label="Price"
				value={ value }
				onChange={ setValue }
				decimals={ decimals }
			/>
			<output>{ value }</output>
		</>
	);
}

describe( 'MoneyControl', () => {
	it( 'takes a decimal comma as the point and says what is not an amount', async () => {
		const user = userEvent.setup( { delay: null } );
		render( <Field decimals={ 2 } /> );

		await user.type( screen.getByLabelText( 'Price' ), '19,90' );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( '19.90' );

		await user.clear( screen.getByLabelText( 'Price' ) );
		await user.type( screen.getByLabelText( 'Price' ), '19.905' );
		expect( screen.getByText( 'Use up to 2 decimals.' ) ).toBeVisible();
	} );

	it( 'suggests and wants whole amounts in a currency without decimals', () => {
		render( <Field decimals={ 0 } /> );

		expect( screen.getByLabelText( 'Price' ) ).toHaveAttribute(
			'placeholder',
			'0'
		);
		expect( amountProblem( '1200.5', 0 ) ).toBe(
			'Use a whole amount: the currency has no decimals.'
		);
		expect( amountProblem( '1200', 0 ) ).toBeNull();
		expect( amountProblem( 'ten', 2 ) ).toBe(
			'Use an amount such as 19.90.'
		);
	} );

	it( 'takes an amount below zero only where it may be', () => {
		expect( amountProblem( '-2.50', 2, true ) ).toBeNull();
		expect( amountProblem( '-2.50', 2 ) ).toBe(
			'Use an amount such as 19.90.'
		);
	} );

	it( 'takes a number that is not money with a decimal comma too', () => {
		expect( decimalProblem( '7.5' ) ).toBeNull();
		expect( decimalProblem( '7.125', 2 ) ).toBe( 'Use up to 2 decimals.' );
		expect( decimalProblem( 'seven' ) ).toBe( 'Use a number such as 7.5.' );
	} );

	it( 'reads a decimal comma as the server does, and refuses one that may group thousands', async () => {
		const user = userEvent.setup( { delay: null } );
		render( <Field decimals={ 2 } /> );

		await user.type( screen.getByLabelText( 'Price' ), '1,299' );
		expect( screen.getByLabelText( 'Price' ) ).toHaveValue( '1,299' );
		expect(
			screen.getByText(
				'A comma followed by three digits can be a thousands separator or decimals: write 1299 or 1.299.'
			)
		).toBeVisible();

		await user.clear( screen.getByLabelText( 'Price' ) );
		await user.type( screen.getByLabelText( 'Price' ), '1299,5' );
		expect( screen.getByRole( 'status' ) ).toHaveTextContent( '1299.5' );
		expect( screen.getByLabelText( 'Price' ) ).toHaveValue( '1299,5' );
	} );
} );

describe( 'readAmount', () => {
	it( 'reads the ways an amount is known to be written and no other', () => {
		expect( readAmount( '1299' ) ).toBe( '1299' );
		expect( readAmount( '1299.5' ) ).toBe( '1299.5' );
		expect( readAmount( '19,90' ) ).toBe( '19.90' );
		expect( readAmount( '0,1234' ) ).toBe( '0.1234' );
		expect( readAmount( '1,299' ) ).toBeNull();
		expect( readAmount( '1.299,00' ) ).toBeNull();
		expect( readAmount( '1 299' ) ).toBeNull();
		expect( readAmount( '-2,5' ) ).toBeNull();
		expect( readAmount( '-2,5', true ) ).toBe( '-2.5' );
	} );
} );
