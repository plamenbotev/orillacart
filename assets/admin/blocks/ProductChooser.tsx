import { ComboboxControl } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { useProductChoices } from './choices';

/**
 * A product chosen by its name in a block's settings: the product's own blocks, and the blocks that take one.
 *
 * @param props          The field.
 * @param props.label    What it is called.
 * @param props.help     What it is for.
 * @param props.value    The chosen product's id; 0 for none.
 * @param props.onChange Receives the id; 0 when emptied.
 */
export function ProductChooser( {
	label,
	help,
	value,
	onChange,
}: {
	label: string;
	help: string;
	value: number;
	onChange: ( id: number ) => void;
} ) {
	const [ words, setWords ] = useState( '' );
	const found = useProductChoices( value, words );

	return (
		<ComboboxControl
			__next40pxDefaultSize
			label={ label }
			help={ help }
			value={ value > 0 ? String( value ) : null }
			options={ found.map( ( product ) => ( {
				label: product.name,
				value: String( product.id ),
			} ) ) }
			onFilterValueChange={ setWords }
			onChange={ ( id ) => onChange( Number( id ) || 0 ) }
		/>
	);
}
