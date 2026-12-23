import { FormTokenField } from '@wordpress/components';

import { type Country, fetchCountries, geographyKeys } from './geography';
import { useServer } from './query';

const NO_COUNTRIES: Country[] = [];

/**
 * Countries picked by name; a code such as BG typed in finds its country too. Keeps their codes.
 *
 * @param props
 * @param props.label    What the countries are for.
 * @param props.help     What an empty field means, or what is wrong with it.
 * @param props.value    The countries' codes.
 * @param props.onChange Receives them after a change.
 * @param props.onError  Hears that the list of countries did not come.
 */
export function CountriesControl( {
	label,
	help,
	value,
	onChange,
	onError,
}: {
	label: string;
	help?: string;
	value: string[];
	onChange: ( codes: string[] ) => void;
	onError?: ( error: unknown ) => void;
} ) {
	const countries =
		useServer( geographyKeys.countries, fetchCountries, {
			once: true,
			...( onError && { onError } ),
		} ).data ?? NO_COUNTRIES;
	const codeOf = ( text: string ): string | undefined =>
		countries.find(
			( country ) =>
				country.name.toLowerCase() === text.trim().toLowerCase() ||
				country.code === text.trim().toUpperCase()
		)?.code ?? value.find( ( code ) => code === text );

	return (
		<FormTokenField
			__next40pxDefaultSize
			__experimentalExpandOnFocus
			// What is typed before the names have come would be found in no list, and lost.
			disabled={ countries.length === 0 }
			label={ label }
			{ ...( help !== undefined && { help } ) }
			value={ value.map(
				( code ) =>
					countries.find( ( country ) => country.code === code )
						?.name ?? code
			) }
			suggestions={ countries.map( ( country ) => country.name ) }
			onChange={ ( tokens ) =>
				onChange( [
					...new Set(
						tokens.flatMap(
							( token ) =>
								codeOf(
									typeof token === 'string'
										? token
										: token.value
								) ?? []
						)
					),
				] )
			}
		/>
	);
}
