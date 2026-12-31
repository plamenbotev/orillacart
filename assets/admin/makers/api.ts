import apiFetch from '@wordpress/api-fetch';
import { saveRecord } from '../shared/api';

/** A company the product pages name as a product's maker, or as its responsible person in the EU. */
export interface MakerFields {
	name: string;
	address: string;
	/** Two letters, such as DE. */
	country: string;
	/** An email address, or a web page with a way to write to them. */
	contact: string;
	/** For one outside the EU: the maker who answers for its products there. */
	responsible_id: number | null;
	brand_ids: number[];
	category_ids: number[];
	/** It makes every product that no other maker is named for. */
	makes_the_rest: boolean;
}

export interface Maker extends MakerFields {
	id: number;
	in_eu: boolean;
	/** Outside the EU, and nobody there answers for its products. */
	lacks_responsible: boolean;
}

/** A product's safety details, and what is missing of them. */
export interface ProductSafety {
	maker_id: number | null;
	maker: string | null;
	responsible_id: number | null;
	responsible: string | null;
	from: 'product' | 'brand' | 'category' | 'shop' | null;
	exemption: string | null;
	lacks: string[];
	exemptions: { value: string; label: string }[];
}

export const NEW_MAKER: MakerFields = {
	name: '',
	address: '',
	country: '',
	contact: '',
	responsible_id: null,
	brand_ids: [],
	category_ids: [],
	makes_the_rest: false,
};

const BASE = '/orillacart/v1';

/** The keys of the makers' data in the page's cache (shared/query). */
export const makerKeys = {
	makers: [ 'makers' ] as const,
	safety: ( productId: number ) => [ 'product-safety', productId ] as const,
};

export function fetchMakers(): Promise< Maker[] > {
	return apiFetch< Maker[] >( { path: `${ BASE }/makers` } );
}

export function fetchSafety( productId: number ): Promise< ProductSafety > {
	return apiFetch< ProductSafety >( {
		path: `${ BASE }/products/${ productId }/safety`,
	} );
}

export function saveMaker(
	id: number | null,
	maker: MakerFields | Maker
): Promise< Maker > {
	// A loaded maker also has what the shop worked out of it, which the API does not take back.
	const {
		id: _id,
		in_eu: _inEu,
		lacks_responsible: _lacks,
		...fields
	} = maker as Partial< Maker > & MakerFields;
	return saveRecord< Maker >( `${ BASE }/makers`, id, fields );
}

export function deleteMaker( id: number ): Promise< unknown > {
	return apiFetch( { path: `${ BASE }/makers/${ id }`, method: 'DELETE' } );
}
