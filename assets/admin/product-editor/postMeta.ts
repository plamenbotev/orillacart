import apiFetch from '@wordpress/api-fetch';

/** The product post's meta the boxes edit, by key. */
type Meta = Record< string, unknown >;

const path = ( postId: number ) =>
	`/wp/v2/orillacart_product/${ postId }?context=edit&_fields=meta`;

/**
 * The product post's meta, for the classic editor, which keeps none in a store.
 *
 * @param postId The post's id.
 * @return The meta; undefined when the post has none.
 */
export function fetchPostMeta( postId: number ): Promise< Meta | undefined > {
	return apiFetch< { meta?: Meta } >( { path: path( postId ) } ).then(
		( post ) => post.meta
	);
}

/**
 * Saves changes of the product post's meta.
 *
 * @param postId The post's id.
 * @param edits  The keys changed.
 * @return The meta as saved; undefined when the answer has none.
 */
export function savePostMeta(
	postId: number,
	edits: Meta
): Promise< Meta | undefined > {
	return apiFetch< { meta?: Meta } >( {
		path: path( postId ),
		method: 'POST',
		data: { meta: edits },
	} ).then( ( post ) => post.meta );
}
