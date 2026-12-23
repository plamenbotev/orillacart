import { Button, FormToggle } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { chevronDown, chevronUp } from '@wordpress/icons';

import { useIntent } from '../useIntent';
import type { Column } from './DataTable';

/**
 * Turns a thing of a list on or off where it is listed (design 88): saved at once, without opening it.
 *
 * @param props
 * @param props.name    What is turned on or off, for those who do not see the row.
 * @param props.on      Whether it is on, as the server has it.
 * @param props.save    Saves it; resolves with what the server has now.
 * @param props.onError Hears of a refusal; the switch goes back.
 */
export function OnOff( {
	name,
	on,
	save,
	onError,
}: {
	name: string;
	on: boolean;
	save: ( on: boolean ) => Promise< boolean >;
	onError: ( error: unknown ) => void;
} ) {
	const [ shown, change ] = useIntent( on, save, { onError } );

	return (
		<span className="oc-on-off">
			<FormToggle
				aria-label={ name }
				checked={ shown }
				onChange={ () => change( ( current ) => ! current ) }
			/>
			<span aria-hidden="true">
				{ shown ? __( 'On', 'orillacart' ) : __( 'Off', 'orillacart' ) }
			</span>
		</span>
	);
}

/**
 * Moves a thing of a list one place up or down.
 *
 * @param props
 * @param props.name   What moves.
 * @param props.index  Its place, from 0.
 * @param props.count  How many the list has.
 * @param props.onMove Receives the place it goes to.
 */
function MoveButtons( {
	name,
	index,
	count,
	onMove,
}: {
	name: string;
	index: number;
	count: number;
	onMove: ( to: number ) => void;
} ) {
	return (
		<span className="oc-move">
			<Button
				size="small"
				icon={ chevronUp }
				label={ sprintf(
					/* translators: %s: what moves in the list, such as a payment method */
					__( 'Move %s up', 'orillacart' ),
					name
				) }
				accessibleWhenDisabled
				disabled={ index === 0 }
				onClick={ () => onMove( index - 1 ) }
			/>
			<Button
				size="small"
				icon={ chevronDown }
				label={ sprintf(
					/* translators: %s: what moves in the list, such as a payment method */
					__( 'Move %s down', 'orillacart' ),
					name
				) }
				accessibleWhenDisabled
				disabled={ index >= count - 1 }
				onClick={ () => onMove( index + 1 ) }
			/>
		</span>
	);
}

/**
 * A list its owner puts in order by moving its rows: the rows as they stand, the last move shown at once and saved
 * behind it, and the column with the buttons that move one.
 *
 * @param list            The list, in the order the server has.
 * @param save            Saves the list in a new order; resolves with it as the server has it now.
 * @param nameOf          What a row is, for those who do not see it.
 * @param options
 * @param options.onSaved Receives the list the server answered with.
 * @param options.onError Hears of a refusal; the rows go back.
 */
export function useSortedByMoving< T >(
	list: T[],
	save: ( list: T[] ) => Promise< T[] >,
	nameOf: ( row: T ) => string,
	options: {
		onSaved: ( list: T[] ) => void;
		onError: ( error: unknown ) => void;
	}
): { rows: T[]; column: Column< T > } {
	const [ rows, sort ] = useIntent( list, save, options );

	return {
		rows,
		column: {
			id: 'position',
			label: __( 'Order', 'orillacart' ),
			align: 'end',
			render: ( row ) => {
				const index = rows.indexOf( row );
				return (
					<MoveButtons
						name={ nameOf( row ) }
						index={ index }
						count={ rows.length }
						onMove={ ( to ) =>
							sort( ( current ) => {
								const rest = current.filter(
									( _, place ) => place !== index
								);
								return [
									...rest.slice( 0, to ),
									...current.slice( index, index + 1 ),
									...rest.slice( to ),
								];
							} )
						}
					/>
				);
			},
		},
	};
}
