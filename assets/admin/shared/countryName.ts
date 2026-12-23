/**
 * A country's name in the admin's language, its code where the browser knows none.
 *
 * @param code ISO 3166 code.
 */
export function countryName( code: string ): string {
	try {
		return (
			new Intl.DisplayNames( [ document.documentElement.lang || 'en' ], {
				type: 'region',
			} ).of( code ) ?? code
		);
	} catch {
		return code;
	}
}
