import type { Address } from './address';
import { countryName } from './countryName';

/**
 * A postal address to read, a line for each part it has, as it stands on a parcel; the phone can be called.
 *
 * @param props
 * @param props.address The address.
 */
export function AddressText( { address }: { address: Address } ) {
	const lines = [
		`${ address.first_name } ${ address.last_name }`.trim(),
		address.street,
		[ address.postcode, address.city, address.state ]
			.filter( Boolean )
			.join( ' ' ),
		address.country === '' ? '' : countryName( address.country ),
	].filter( ( line ) => line !== '' );

	return (
		<address className="oc-address">
			{ lines.map( ( line, index ) => (
				<span key={ index }>{ line }</span>
			) ) }
			{ address.phone !== '' && (
				<a href={ `tel:${ address.phone.replace( /[^\d+]/g, '' ) }` }>
					{ address.phone }
				</a>
			) }
		</address>
	);
}
