import { TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { ambiguousAmount, readAmount } from './money';

import './money.css';

/**
 * An amount of money as the shop's admin enters it: a decimal comma is read as the server reads it (readAmount),
 * "1,299" is refused as it may group thousands, the shop's decimals are suggested and enforced, and what is not an
 * amount says so under the field before it is saved.
 */
interface Props {
	label: string;
	value: string;
	onChange: ( value: string ) => void;
	help?: string | undefined;
	/** The label for screen readers only, in a table cell. */
	hideLabelFromVision?: boolean;
	/** What the empty field says; "0.00" by default. */
	placeholder?: string;
	/** The decimals amounts have; the shop's when not given. */
	decimals?: number;
	disabled?: boolean;
	/** Whether the amount may be below zero: a discount or a correction, typed with a minus. */
	negative?: boolean;
}

const shopDecimals = (): number =>
	typeof window === 'undefined'
		? 2
		: ( window.orillacartMoney?.decimals ?? 2 );

/**
 * The keyboard a phone shows for the field: a minus is on none of the number pads, so an amount that may be below
 * zero gets the full one.
 *
 * @param decimals The decimals amounts have.
 * @param negative Whether the amount may be below zero.
 */
const keyboard = (
	decimals: number,
	negative: boolean
): 'numeric' | 'decimal' | 'text' => {
	if ( negative ) {
		return 'text';
	}
	return decimals === 0 ? 'numeric' : 'decimal';
};

/** What the help line says of "1,299": the comma may group thousands or start the decimals. */
const AMBIGUOUS = (): string =>
	__(
		'A comma followed by three digits can be a thousands separator or decimals: write 1299 or 1.299.',
		'orillacart'
	);

/**
 * What the field shows and what its form holds: the text as typed stays in the field, and the form gets the amount
 * read from it (readAmount), or the text itself while it is not one, which the form's check then refuses. The
 * form's value, changed from outside (loaded, reset), shows as it is.
 *
 * @param value    The form's value.
 * @param onChange Receives the amount read, or the text typed.
 * @param negative Whether a minus is taken.
 */
function useTyped(
	value: string,
	onChange: ( value: string ) => void,
	negative: boolean
): [ string, ( typed: string ) => void ] {
	const [ typed, setTyped ] = useState( value );
	const read = readAmount( typed, negative ) ?? typed;
	const shown = read === value ? typed : value;
	if ( shown !== typed ) {
		setTyped( shown );
	}
	return [
		shown,
		( text: string ) => {
			setTyped( text );
			onChange( readAmount( text, negative ) ?? text );
		},
	];
}

/**
 * What is wrong with an amount, for the help line; null for a good one or none.
 *
 * @param value    The amount as entered, a point for the decimals.
 * @param decimals The most decimals it may have.
 * @param negative Whether it may be below zero.
 */
export function amountProblem(
	value: string,
	decimals: number,
	negative = false
): string | null {
	if ( value === '' ) {
		return null;
	}
	if ( ambiguousAmount( value ) ) {
		return AMBIGUOUS();
	}
	if (
		! ( negative ? /^-?\d{1,11}(\.\d+)?$/ : /^\d{1,11}(\.\d+)?$/ ).test(
			value
		)
	) {
		return negative
			? __( 'Use an amount such as 19.90 or -5.00.', 'orillacart' )
			: __( 'Use an amount such as 19.90.', 'orillacart' );
	}
	const fraction = value.split( '.' )[ 1 ] ?? '';
	if ( fraction.length > decimals ) {
		return decimals === 0
			? __(
					'Use a whole amount: the currency has no decimals.',
					'orillacart'
				)
			: sprintf(
					/* translators: %d: how many decimals the currency has */
					__( 'Use up to %d decimals.', 'orillacart' ),
					decimals
				);
	}
	return null;
}

export function MoneyControl( {
	label,
	value,
	onChange,
	help,
	hideLabelFromVision = false,
	placeholder,
	decimals = shopDecimals(),
	disabled = false,
	negative = false,
}: Props ) {
	const problem = amountProblem( value, decimals, negative );
	const [ shown, type ] = useTyped( value, onChange, negative );
	return (
		<TextControl
			__next40pxDefaultSize
			label={ label }
			hideLabelFromVision={ hideLabelFromVision }
			value={ shown }
			inputMode={ keyboard( decimals, negative ) }
			placeholder={ placeholder ?? ( 0 ).toFixed( decimals ) }
			className={ problem === null ? '' : 'is-invalid' }
			help={ problem ?? help }
			disabled={ disabled }
			onChange={ type }
		/>
	);
}

interface DecimalProps {
	label: string;
	value: string;
	onChange: ( value: string ) => void;
	help?: string | undefined;
	hideLabelFromVision?: boolean;
	placeholder?: string;
	disabled?: boolean;
	/** The most decimals it takes; any when not given. */
	decimals?: number;
}

/**
 * What is wrong with a number that is not money (a rate in percent, a weight), for the help line; null for a good
 * one or none.
 *
 * @param value    The number as entered, a point for the decimals.
 * @param decimals The most decimals it may have; any when not given.
 */
export function decimalProblem(
	value: string,
	decimals?: number
): string | null {
	if ( value === '' ) {
		return null;
	}
	if ( ambiguousAmount( value ) ) {
		return AMBIGUOUS();
	}
	if ( ! /^\d{1,11}(\.\d+)?$/.test( value ) ) {
		return __( 'Use a number such as 7.5.', 'orillacart' );
	}
	const fraction = value.split( '.' )[ 1 ] ?? '';
	if ( decimals !== undefined && fraction.length > decimals ) {
		return sprintf(
			/* translators: %d: how many decimals the number may have */
			__( 'Use up to %d decimals.', 'orillacart' ),
			decimals
		);
	}
	return null;
}

/**
 * A number with decimals that is not money, such as a tax rate or a weight: typed as MoneyControl's amounts are,
 * a decimal comma taken as the point, and what is not a number said under the field.
 *
 * @param props
 * @param props.label               The field's label.
 * @param props.value               The number, a point for the decimals.
 * @param props.onChange            Receives the number read (readAmount), or the text while it is not one.
 * @param props.help                The help line, when nothing is wrong.
 * @param props.hideLabelFromVision The label for screen readers only.
 * @param props.placeholder         What the empty field says.
 * @param props.disabled            Whether it can be changed.
 * @param props.decimals            The most decimals it takes.
 */
export function DecimalControl( {
	label,
	value,
	onChange,
	help,
	hideLabelFromVision = false,
	placeholder,
	disabled = false,
	decimals,
}: DecimalProps ) {
	const problem = decimalProblem( value, decimals );
	const [ shown, type ] = useTyped( value, onChange, false );
	return (
		<TextControl
			__next40pxDefaultSize
			label={ label }
			hideLabelFromVision={ hideLabelFromVision }
			value={ shown }
			inputMode={ keyboard( decimals ?? 1, false ) }
			placeholder={ placeholder }
			className={ problem === null ? '' : 'is-invalid' }
			help={ problem ?? help }
			disabled={ disabled }
			onChange={ type }
		/>
	);
}
