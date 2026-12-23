import { __ } from '@wordpress/i18n';

import { currencyName } from '../shared/countryName';

/**
 * What stands under a currency's code: the currency it is, so that a mistyped one shows, or what to type.
 *
 * @param code The code as typed.
 */
export function currencyHelp( code: string ): string {
	const name = currencyName( code );
	return name === code
		? __( 'Three-letter ISO code, such as EUR or USD.', 'orillacart' )
		: name;
}
