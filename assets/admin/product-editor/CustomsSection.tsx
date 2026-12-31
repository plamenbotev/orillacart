import {
	CheckboxControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import type { ProductInput } from '../catalog/api';
import {
	type Country,
	fetchCountries,
	geographyKeys,
} from '../shared/geography';
import { useServer } from '../shared/query';
import { orNull } from './fields';

const NO_COUNTRIES: Country[] = [];

type CustomsFields = Pick<
	ProductInput,
	'customs_code' | 'origin_country' | 'customs_description' | 'no_barcode'
>;

/**
 * What customs asks about the product, and all its variations, in a parcel to another country.
 *
 * @param props
 * @param props.fields   The details as edited.
 * @param props.onChange Receives the fields changed.
 * @param props.onError  Hears what could not be read.
 */
export function CustomsSection( {
	fields,
	onChange,
	onError,
}: {
	fields: CustomsFields;
	onChange: ( fields: Partial< CustomsFields > ) => void;
	onError: ( error: unknown ) => void;
} ) {
	const countries =
		useServer( geographyKeys.countries, fetchCountries, {
			once: true,
			onError,
		} ).data ?? NO_COUNTRIES;

	return (
		<>
			<p className="components-base-control__help">
				{ __(
					'For parcels that leave the customs area you send from, such as from outside the EU into it. The courier is given these with the parcel. Its weight, barcode and part number are asked for too.',
					'orillacart'
				) }
			</p>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Customs code (HS)', 'orillacart' ) }
				help={ __(
					'6 to 10 digits, such as 850440 for a charger. Countries share the first six.',
					'orillacart'
				) }
				inputMode="numeric"
				value={ fields.customs_code ?? '' }
				onChange={ ( value ) =>
					onChange( {
						customs_code: orNull( value.replace( /\D/g, '' ) ),
					} )
				}
			/>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Made in', 'orillacart' ) }
				help={ __(
					'Where it was made, not where you send it from.',
					'orillacart'
				) }
				value={ fields.origin_country ?? '' }
				options={ [
					{ value: '', label: __( 'Not said', 'orillacart' ) },
					...countries.map( ( one ) => ( {
						value: one.code,
						label: one.name,
					} ) ),
				] }
				onChange={ ( value ) =>
					onChange( { origin_country: orNull( value ) } )
				}
			/>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Description for customs', 'orillacart' ) }
				help={ __(
					'What it is, in English: “USB-C wall charger, 65 W”, not “gift” or “accessories”.',
					'orillacart'
				) }
				maxLength={ 100 }
				value={ fields.customs_description ?? '' }
				onChange={ ( value ) =>
					onChange( { customs_description: orNull( value ) } )
				}
			/>
			<CheckboxControl
				label={ __( 'No barcode exists for it', 'orillacart' ) }
				help={ __(
					'Such as for something you make yourself. Customs is told so, instead of being given a barcode. If it has one, leave this and fill in the barcode.',
					'orillacart'
				) }
				checked={ fields.no_barcode }
				onChange={ ( value ) => onChange( { no_barcode: value } ) }
			/>
		</>
	);
}
