import apiFetch from '@wordpress/api-fetch';

/** A language of the site's content, as Polylang or WPML names it. */
export interface ContentLanguage {
	code: string;
	locale: string;
	name: string;
	/** The fields' own values are in it. */
	default: boolean;
}

/**
 * Whether the server's answer is a language, as /content-languages lists them.
 *
 * @param value One entry of the answer.
 */
const isLanguage = ( value: unknown ): value is ContentLanguage =>
	typeof value === 'object' &&
	value !== null &&
	typeof ( value as ContentLanguage ).locale === 'string' &&
	typeof ( value as ContentLanguage ).name === 'string' &&
	typeof ( value as ContentLanguage ).default === 'boolean';

/**
 * The site's content languages; none when they could not be read (the fields work without translations).
 */
export function fetchContentLanguages(): Promise< ContentLanguage[] > {
	return apiFetch< unknown >( { path: '/orillacart/v1/content-languages' } )
		.then( ( answer ) =>
			Array.isArray( answer ) ? answer.filter( isLanguage ) : []
		)
		.catch( () => [] );
}
