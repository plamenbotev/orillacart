/**
 * What an extension's scripts say as the shop does (design 83): its prices, and the extension's own words in the
 * language shown. The server gives both with the frame's page (FrameSettings).
 */

export type PriceFormat = {
	before: string;
	thousands: string;
	point: string;
	after: string;
	decimals: number;
};

export type ShopSettings = {
	/** As a browser names it: de-DE. */
	language: string;
	/** What the visitor sees prices in. */
	currency: string;
	/** By currency: the shop's own, and the visitor's. */
	prices: Record< string, PriceFormat >;
	words: Record< string, string >;
	plurals: Record< string, { forms: string[]; by: number[] } >;
};

/**
 * An amount in so many decimals, a half away from zero; as text, where numbers of a computer's lose cents.
 *
 * @param amount   "12.345"
 * @param decimals How many.
 */
export function rounded( amount: string, decimals: number ): string {
	const [ , minus = '', whole = '0', fraction = '' ] =
		/^\s*(-?)(\d+)(?:\.(\d+))?\s*$/.exec( amount ) ?? [];
	const kept = fraction.slice( 0, decimals ).padEnd( decimals, '0' );
	let digits = BigInt( whole + kept );
	if ( Number( fraction[ decimals ] ?? 0 ) >= 5 ) {
		digits += BigInt( 1 );
	}
	const all = digits.toString().padStart( decimals + 1, '0' );
	const at = all.length - decimals;
	return `${ digits === BigInt( 0 ) ? '' : minus }${ all.slice( 0, at ) }${
		decimals > 0 ? `.${ all.slice( at ) }` : ''
	}`;
}

/**
 * A number as the amount it stands for. A computer's number is exact to fifteen digits: they give 10000.005 back as
 * it was typed, and 1.495 for 1.3 * 1.15, which it holds a little under that.
 *
 * @param value The number.
 */
function decimal( value: number ): string {
	const near = Number( value.toPrecision( 15 ) );
	return Math.abs( near ) < 1e-6
		? // Written with a power otherwise; twelve decimals are more than any currency has.
			near.toFixed( 12 ).replace( /\.?0+$/, '' )
		: String( near );
}

/**
 * An amount as a script has it, without the sign of a power: 1e21 and what is no number are not amounts.
 *
 * @param value What the script gave: text is kept as it is.
 */
function amountOf( value: unknown ): string {
	const text = typeof value === 'number' ? decimal( value ) : String( value );
	if ( ! /^\s*-?\d+(\.\d+)?\s*$/.test( text ) ) {
		throw new TypeError( `${ text } is not an amount: "12.50" is one.` );
	}
	return text;
}

/**
 * Puts values in the places a text keeps for them: %s and %d in their order, %1$s by number, %% for a sign.
 *
 * @param text   The text.
 * @param values The values.
 */
function filled( text: string, values: unknown[] ): string {
	let next = 0;
	return values.length === 0
		? text
		: text.replace( /%(?:%|(?:(\d+)\$)?[sd])/g, ( place, at?: string ) =>
				place === '%%'
					? '%'
					: String(
							values[ at ? Number( at ) - 1 : next++ ] ?? place
						)
			);
}

/**
 * The part of `orillacart` that writes.
 *
 * @param shop What the server said of the shop.
 */
export function writing( shop: ShopSettings ) {
	const of = ( from: object, key: string ): boolean =>
		Object.hasOwn( from, key );
	return {
		// "12.50" as the shop writes a price, in the visitor's currency or the one named; never converted.
		price: (
			amount: string | number,
			currency = shop.currency
		): string => {
			const format = of( shop.prices, currency )
				? shop.prices[ currency ]
				: undefined;
			const written = amountOf( amount );
			if ( ! format ) {
				return `${ written.trim() } ${ currency }`;
			}
			const [ whole = '', fraction ] = rounded(
				written,
				format.decimals
			).split( '.' );
			const minus = whole.startsWith( '-' ) ? '-' : '';
			return (
				minus +
				format.before +
				whole
					.slice( minus.length )
					.replace( /\B(?=(\d{3})+$)/g, () => format.thousands ) +
				( fraction ? format.point + fraction : '' ) +
				format.after
			);
		},
		__: ( text: string, ...values: unknown[] ): string => {
			const key = `\u0004${ text }`;
			return filled(
				( of( shop.words, key ) ? shop.words[ key ] : undefined ) ??
					text,
				values
			);
		},
		_x: ( text: string, context: string, ...values: unknown[] ): string => {
			const key = `${ context }\u0004${ text }`;
			return filled(
				( of( shop.words, key ) ? shop.words[ key ] : undefined ) ??
					text,
				values
			);
		},
		_n: (
			single: string,
			plural: string,
			count: number,
			...values: unknown[]
		): string => {
			const key = `\u0004${ single }\0${ plural }`;
			const forms = of( shop.plurals, key )
				? shop.plurals[ key ]
				: undefined;
			const at = Math.abs( Math.trunc( count ) );
			const text =
				forms?.forms[
					forms.by[
						at < forms.by.length ? at : 100 + ( at % 100 )
					] ?? 0
				] ?? ( count === 1 ? single : plural );
			return filled( text, values.length > 0 ? values : [ count ] );
		},
	};
}
