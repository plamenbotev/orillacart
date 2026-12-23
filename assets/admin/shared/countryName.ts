/**
 * What a code stands for, in the admin's language; the code where the browser knows no name for it.
 *
 * @param type What kind of code it is.
 * @param code The code.
 */
function named( type: 'region' | 'currency', code: string ): string {
	try {
		return (
			new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], {
				type,
			} ).of( code ) ?? code
		);
	} catch {
		return code;
	}
}

/**
 * A country's name in the admin's language, its code where the browser knows none.
 *
 * @param code ISO 3166 code.
 */
export const countryName = ( code: string ): string => named( 'region', code );

/**
 * A currency as one picks it: its name with its code, such as "Euro (EUR)"; the code alone where the browser knows
 * no name.
 *
 * @param code ISO 4217 code.
 */
export function currencyName( code: string ): string {
	const name = named( 'currency', code );
	return name === code ? code : `${ name } (${ code })`;
}
