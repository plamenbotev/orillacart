import { FormTokenField } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import { fetchProducts, type Named } from './catalogChoices';
import { useSearch, useServer } from './query';

export { fetchTerms, type Named } from './catalogChoices';

/*
 * Fields that pick products, categories or brands, for rules that apply to some of the catalog (coupons, price
 * rules). A field keeps ids: a token's text is only how it is shown, made unique, so two categories with one name
 * stay two, and an id whose name is not known yet stays as "#id".
 */

/**
 * Each item's token text, unique: its name, with its id beside it when another item has the same name.
 *
 * @param items The items whose names are known.
 * @param ids   The ids chosen, known or not.
 * @return The text of each id.
 */
function tokenTexts( items: Named[], ids: number[] ): Map< number, string > {
	const named = new Map< number, string >();
	for ( const item of items ) {
		named.set( item.id, item.name );
	}
	const uses = new Map< string, number >();
	named.forEach( ( name ) =>
		uses.set( name, ( uses.get( name ) ?? 0 ) + 1 )
	);
	const texts = new Map< number, string >();
	named.forEach( ( name, id ) =>
		texts.set(
			id,
			( uses.get( name ) ?? 0 ) > 1 ? `${ name } (#${ id })` : name
		)
	);
	for ( const id of ids ) {
		if ( ! texts.has( id ) ) {
			texts.set( id, `#${ id }` );
		}
	}
	return texts;
}

/**
 * The ids of the tokens the field has after a change: a token is known by its text, and a text no id has (typed
 * and not chosen) is left out.
 *
 * @param tokens The field's tokens.
 * @param texts  Each id's text (tokenTexts()).
 */
function idsOf(
	tokens: ( string | { value: string } )[],
	texts: Map< number, string >
): number[] {
	const byText = new Map< string, number >();
	texts.forEach( ( text, id ) => byText.set( text, id ) );
	const ids: number[] = [];
	for ( const token of tokens ) {
		const id = byText.get(
			typeof token === 'string' ? token : token.value
		);
		if ( id !== undefined && ! ids.includes( id ) ) {
			ids.push( id );
		}
	}
	return ids;
}

export function TermTokens( {
	label,
	help,
	terms,
	ids,
	onChange,
}: {
	label: string;
	/** In place of the field's own "Separate with commas" hint. */
	help?: string;
	terms: Named[];
	ids: number[];
	onChange: ( ids: number[] ) => void;
} ) {
	const texts = tokenTexts( terms, ids );
	return (
		<FormTokenField
			__next40pxDefaultSize
			label={ label }
			value={ ids.map( ( id ) => texts.get( id ) ?? `#${ id }` ) }
			suggestions={ terms.map( ( term ) => texts.get( term.id ) ?? '' ) }
			__experimentalExpandOnFocus
			help={ help }
			onChange={ ( tokens ) => onChange( idsOf( tokens, texts ) ) }
		/>
	);
}

const NONE: Named[] = [];

export function ProductTokens( {
	label,
	help,
	ids,
	onChange,
	onError,
}: {
	label: string;
	help?: string;
	ids: number[];
	onChange: ( ids: number[] ) => void;
	onError: ( error: unknown ) => void;
} ) {
	// The names of the ids the field had when it opened; picked ones join from the search.
	const [ opened ] = useState( ids );
	const known =
		useServer(
			[ 'product-choices', 'named', opened ],
			() => fetchProducts( { include: opened } ),
			{ onError }
		).data ?? NONE;
	const [ words, setWords ] = useState( '' );
	const found = useSearch(
		[ 'product-choices', 'search' ],
		words.trim(),
		( search ) => fetchProducts( { search } ),
		{ enabled: words.trim().length >= 2, onError }
	);
	const results = words.trim().length >= 2 ? ( found.data ?? NONE ) : NONE;
	const [ picked, setPicked ] = useState< Named[] >( [] );

	const all = [ ...known, ...picked, ...results ];
	const texts = tokenTexts( all, ids );
	return (
		<>
			<FormTokenField
				__next40pxDefaultSize
				label={ label }
				value={ ids.map( ( id ) => texts.get( id ) ?? `#${ id }` ) }
				suggestions={ results.map(
					( product ) => texts.get( product.id ) ?? ''
				) }
				onInputChange={ setWords }
				onChange={ ( tokens ) => {
					const next = idsOf( tokens, texts );
					setPicked( ( now ) => [
						...now,
						...results.filter(
							( product ) =>
								next.includes( product.id ) &&
								! now.some( ( kept ) => kept.id === product.id )
						),
					] );
					onChange( next );
				} }
			/>
			{ help !== undefined && (
				<p className="components-form-token-field__help">{ help }</p>
			) }
		</>
	);
}

// The products, categories and brands something is limited to, as coupons and price rules both pick them.
export function CatalogScope( {
	fields,
	categories,
	brands,
	onChange,
	onError,
}: {
	fields: {
		product_ids: number[];
		category_ids: number[];
		brand_ids: number[];
	};
	categories: Named[];
	brands: Named[];
	onChange: (
		field: 'product_ids' | 'category_ids' | 'brand_ids',
		ids: number[]
	) => void;
	onError: ( error: unknown ) => void;
} ) {
	return (
		<>
			<ProductTokens
				label={ __( 'Products', 'orillacart' ) }
				ids={ fields.product_ids }
				onChange={ ( ids ) => onChange( 'product_ids', ids ) }
				onError={ onError }
			/>
			<TermTokens
				label={ __( 'Categories', 'orillacart' ) }
				terms={ categories }
				ids={ fields.category_ids }
				onChange={ ( ids ) => onChange( 'category_ids', ids ) }
			/>
			<TermTokens
				label={ __( 'Brands', 'orillacart' ) }
				terms={ brands }
				ids={ fields.brand_ids }
				onChange={ ( ids ) => onChange( 'brand_ids', ids ) }
			/>
		</>
	);
}
