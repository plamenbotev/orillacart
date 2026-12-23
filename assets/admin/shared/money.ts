/**
 * Amounts as the shop shows them, on every screen as on the storefront.
 */
declare global {
	interface Window {
		/** How the shop shows amounts; printed by AdminScripts. */
		orillacartMoney?: {
			currency: string;
			sign: string;
			position: string;
			decimals: number;
			/** The site language's separators, as the storefront uses them. */
			thousands?: string;
			point?: string;
		};
	}
}

/**
 * The decimals of a currency's amounts, as ISO 4217 has them (yen none, Kuwaiti dinars three).
 *
 * @param currency The currency code.
 */
export function currencyDecimals( currency: string ): number {
	try {
		return (
			new Intl.NumberFormat( 'en', {
				style: 'currency',
				currency,
			} ).resolvedOptions().maximumFractionDigits ?? 2
		);
	} catch {
		return 2;
	}
}

/**
 * The decimals the shop charges amounts of a currency in, as the server's SettingsView::decimalsOf() has them: the
 * shop's choice for its own (whole forints, as PayPal takes them), ISO 4217's for another (an old order's). Amounts
 * typed, shown and refunded use these, never ISO's alone: a whole-forint shop refunds 967, not 966.67.
 *
 * @param currency The currency code.
 */
export function amountDecimals( currency: string ): number {
	const shop = window.orillacartMoney;
	return shop !== undefined && currency === shop.currency
		? shop.decimals
		: currencyDecimals( currency );
}

/**
 * A decimal string rounded half away from zero to the decimals, exactly, as the storefront rounds: 1.005 is 1.01,
 * where a float would make it 1.00. Null for what is not a decimal.
 *
 * @param amount   A decimal string, "-12.3456".
 * @param decimals How many decimals to keep.
 */
export function roundDecimal(
	amount: string,
	decimals: number
): string | null {
	const parts = /^(-?)(\d+)(?:\.(\d+))?$/.exec( amount.trim() );
	if ( parts === null ) {
		return null;
	}
	const [ , sign = '', whole = '0', fraction = '' ] = parts;
	const kept = ( fraction + '0'.repeat( decimals + 1 ) ).slice(
		0,
		decimals + 1
	);
	let units = BigInt( whole + kept.slice( 0, decimals ) );
	if ( Number( kept.charAt( decimals ) ) >= 5 ) {
		units += BigInt( 1 );
	}
	const digits = units.toString().padStart( decimals + 1, '0' );
	const rounded =
		decimals === 0
			? digits
			: `${ digits.slice( 0, -decimals ) }.${ digits.slice( -decimals ) }`;

	return sign === '-' && units !== BigInt( 0 ) ? `-${ rounded }` : rounded;
}

/**
 * An amount as the shop shows it, as the storefront does: the shop's decimals for its own currency and the
 * currency's for another (an old order's), the site language's separators, and the currency sign where the shop
 * puts it (another currency shows its code).
 *
 * @param amount   A decimal string from the API.
 * @param currency The amount's currency code.
 * @return The formatted amount.
 */
export function money( amount: string, currency: string ): string {
	const shop = window.orillacartMoney ?? {
		currency,
		sign: '',
		position: 'after_space',
		decimals: 2,
	};
	const decimals = amountDecimals( currency );
	const exact = roundDecimal( amount, decimals );
	let digits = amount;
	let minus = '';
	if ( exact !== null ) {
		// Before the sign too: -$9.00, as the storefront writes it.
		minus = exact.startsWith( '-' ) ? '-' : '';
		const [ whole = '0', fraction = '' ] = exact
			.replace( '-', '' )
			.split( '.' );
		const grouped = whole.replace(
			/\B(?=(\d{3})+(?!\d))/g,
			shop.thousands ?? ','
		);
		digits =
			grouped +
			( fraction === '' ? '' : ( shop.point ?? '.' ) + fraction );
	}
	const sign =
		currency === shop.currency && shop.sign !== '' ? shop.sign : currency;
	switch ( shop.position ) {
		case 'before':
			return `${ minus }${ sign }${ digits }`;
		case 'before_space':
			return `${ minus }${ sign } ${ digits }`;
		case 'after':
			return `${ minus }${ digits }${ sign }`;
		default:
			return `${ minus }${ digits } ${ sign }`;
	}
}

/**
 * An amount or a measure as a person typed it, read in the ways it is known to be written and no other, as the
 * server reads it (Catalog's AmountText): whole (1299), with a decimal point (1299.5), or with a decimal comma
 * followed by one, two or four digits (19,90). A comma followed by three digits ("1,299") is refused: it is a
 * thousands separator as often as a decimal one. Grouped digits ("1.299,00", "1 299") are refused too.
 *
 * @param text     What was typed.
 * @param negative Whether a minus is taken.
 * @return The amount with a decimal point; null when it is not written in a known way.
 */
export function readAmount( text: string, negative = false ): string | null {
	const trimmed = text.trim();
	const sign = negative && trimmed.startsWith( '-' ) ? '-' : '';
	const digits = trimmed.slice( sign.length );
	if ( /^\d+(\.\d+)?$/.test( digits ) ) {
		return sign + digits;
	}
	const comma = /^(\d+),(\d{1,2}|\d{4})$/.exec( digits );
	return comma === null ? null : `${ sign }${ comma[ 1 ] }.${ comma[ 2 ] }`;
}

/**
 * Whether what was typed could be a whole number with a thousands separator as well as a decimal one: "1,299".
 *
 * @param text What was typed.
 */
export const ambiguousAmount = ( text: string ): boolean =>
	/^-?\d{1,3}(,\d{3})+$/.test( text.trim() );
