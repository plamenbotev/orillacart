/**
 * The few small values an extension keeps in the shopper's browser (PLAN 1427): a size, a choice made, whether a line
 * was read. The owner says for the whole shop whether they are kept: never, once the visitor agreed, or always.
 */

export type Keeps = 'never' | 'agreed' | 'always';

const NAME = /^[a-z][a-z0-9_-]{0,39}$/i;
const MOST_NAMES = 10;
/** All of an extension's together, as they are written. */
const LONGEST = 4000;

/** What a cookie notice says through WordPress's Consent API; without a notice it has no type, and nobody agreed. */
type Consent = {
	wp_has_consent?: ( category: string ) => unknown;
	wp_consent_type?: unknown;
	wp_fallback_consent_type?: unknown;
};

function mayKeep( keeps: Keeps ): boolean {
	const consent = window as unknown as Consent;
	return (
		keeps === 'always' ||
		( keeps === 'agreed' &&
			Boolean(
				consent.wp_consent_type ?? consent.wp_fallback_consent_type
			) &&
			consent.wp_has_consent?.( 'preferences' ) === true )
	);
}

const keyOf = ( extension: string ): string =>
	`orillacart_extension_${ extension }`;

function valuesOf( extension: string ): Record< string, unknown > {
	try {
		const read: unknown = JSON.parse(
			window.localStorage.getItem( keyOf( extension ) ) ?? '{}'
		);
		return read && typeof read === 'object' && ! Array.isArray( read )
			? ( read as Record< string, unknown > )
			: {};
	} catch {
		return {};
	}
}

function forget( extension: string ): void {
	try {
		window.localStorage.removeItem( keyOf( extension ) );
	} catch {
		// Storage is off: nothing is there.
	}
}

/**
 * A value the extension kept; null for none, or where none may be kept: what was goes then.
 *
 * @param extension The extension.
 * @param keeps     The owner's choice.
 * @param name      The value's name.
 */
export function kept(
	extension: string,
	keeps: Keeps,
	name: unknown
): unknown {
	if ( ! mayKeep( keeps ) ) {
		forget( extension );
		return null;
	}
	const values = valuesOf( extension );
	return typeof name === 'string' && Object.hasOwn( values, name )
		? values[ name ]
		: null;
}

/**
 * Keeps a value, or forgets it when it is null; says whether it is kept.
 *
 * @param extension The extension.
 * @param keeps     The owner's choice.
 * @param name      The value's name.
 * @param value     What JSON holds.
 */
export function keep(
	extension: string,
	keeps: Keeps,
	name: unknown,
	value: unknown
): boolean {
	if ( typeof name !== 'string' || ! NAME.test( name ) ) {
		throw new Error(
			'A value is kept under a name of up to 40 letters, digits, "-" and "_", a letter first.'
		);
	}
	if ( ! mayKeep( keeps ) ) {
		forget( extension );
		return false;
	}
	const others = Object.entries( valuesOf( extension ) ).filter(
		( [ known ] ) => known !== name
	);
	const next =
		value === null || value === undefined
			? others
			: [ ...others, [ name, value ] ];
	const text = JSON.stringify( Object.fromEntries( next ) );
	if ( next.length > MOST_NAMES || text.length > LONGEST ) {
		throw new Error(
			`An extension keeps at most ${ MOST_NAMES } values, ${ LONGEST } characters together.`
		);
	}
	try {
		window.localStorage.setItem( keyOf( extension ), text );
		return true;
	} catch {
		// Storage off or full.
		return false;
	}
}
