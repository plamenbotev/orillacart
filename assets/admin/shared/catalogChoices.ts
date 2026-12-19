import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

/*
 * The catalog's products, categories and brands as the pickers choose them, by id (shared/CatalogTokens).
 */

export interface Named {
	id: number;
	name: string;
}

const decoded = ( html: string ): string => {
	const decode = document.createElement( 'textarea' );
	decode.innerHTML = html;
	return decode.value;
};

/**
 * The key of a taxonomy's terms in the page's cache of server data (shared/query), with fetchTerms as its loader.
 *
 * @param taxonomy "orillacart_category" or "orillacart_brand".
 */
export const termsKey = ( taxonomy: string ) =>
	[ 'catalog-terms', taxonomy ] as const;

/**
 * The terms of a product taxonomy, by name.
 *
 * @param taxonomy "orillacart_category" or "orillacart_brand".
 */
export async function fetchTerms( taxonomy: string ): Promise< Named[] > {
	// Every term, past the API's 100 a page: apiFetch reads each page for per_page=-1.
	const terms = await apiFetch< { id: number; name: string }[] >( {
		path: `/wp/v2/${ taxonomy }?per_page=-1&_fields=id,name&orderby=name`,
	} );
	return terms.map( ( term ) => ( {
		id: term.id,
		name: decoded( term.name ),
	} ) );
}

/**
 * Products by name or by id, at most 20 found: each product once, by its own id, found by its name in any of the
 * site's languages and named in the admin's (GET /orillacart/v1/product-choices).
 *
 * @param query A name to search, or the ids to name.
 */
export async function fetchProducts(
	query: { search: string } | { include: number[] }
): Promise< Named[] > {
	if ( 'include' in query && query.include.length === 0 ) {
		return [];
	}
	const products = await apiFetch< Named[] >( {
		path: addQueryArgs(
			'/orillacart/v1/product-choices',
			'search' in query
				? { search: query.search }
				: { include: query.include.join( ',' ) }
		),
	} );
	return products.map( ( product ) => ( {
		id: product.id,
		name: product.name || `#${ product.id }`,
	} ) );
}
