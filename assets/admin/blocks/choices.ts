import {
	fetchProducts,
	fetchTerms,
	termsKey,
	type Named,
} from '../shared/catalogChoices';
import { useSearch, useServer } from '../shared/query';

const NONE: Named[] = [];

/**
 * The terms of a product taxonomy, as a block's settings offer them; none while they load, or when they could not
 * be read (the block still works with what it has).
 *
 * @param taxonomy "orillacart_category" or "orillacart_brand".
 */
export function useTerms( taxonomy: string ): Named[] {
	return (
		useServer( termsKey( taxonomy ), () => fetchTerms( taxonomy ) ).data ??
		NONE
	);
}

/**
 * The products a block's product field offers: the chosen one, or those found for the words typed (two letters or
 * more), the answer for the latest words only.
 *
 * @param chosen The chosen product's id; 0 for none.
 * @param words  The words typed in the field.
 */
export function useProductChoices( chosen: number, words: string ): Named[] {
	const named = useServer(
		[ 'product-choices', 'named', [ chosen ] ],
		() => fetchProducts( { include: [ chosen ] } ),
		{ enabled: chosen > 0 }
	).data;
	const searching = words.trim().length >= 2;
	const found = useSearch(
		[ 'product-choices', 'search' ],
		words.trim(),
		( search ) => fetchProducts( { search } ),
		{ enabled: searching }
	).data;
	return ( searching ? found : undefined ) ?? named ?? NONE;
}
