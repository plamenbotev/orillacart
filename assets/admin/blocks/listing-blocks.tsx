/**
 * The Products block in the editor (design 86): the listing's settings, and inside it the choices, the card and the
 * row of a product, and what shows when nothing is found, as the owner arranges them. The sort, the count and the like
 * may also stand elsewhere on the page: they then follow its first Products block.
 */
import {
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { registerPage, registerPart, registerState } from './page-blocks';

type ProductsAttributes = {
	perPage: number;
	columns: number;
	layout: 'grid' | 'list';
	category: string;
	tag: string;
	sort: 'order' | 'newest' | 'name' | 'price_asc' | 'price_desc';
	featured: boolean;
	onSale: boolean;
};

function ProductsSettings( {
	attributes,
	setAttributes,
}: {
	attributes: ProductsAttributes;
	setAttributes: ( next: Partial< ProductsAttributes > ) => void;
} ) {
	return (
		<>
			<RangeControl
				__next40pxDefaultSize
				label={ __( 'Products per page', 'orillacart' ) }
				value={ attributes.perPage }
				min={ 1 }
				max={ 60 }
				onChange={ ( perPage ) =>
					setAttributes( { perPage: perPage ?? 12 } )
				}
			/>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'Shown as', 'orillacart' ) }
				help={ __(
					'A category can choose its own on its edit screen, and shoppers can switch.',
					'orillacart'
				) }
				value={ attributes.layout }
				options={ [
					{
						label: __( 'A grid of cards', 'orillacart' ),
						value: 'grid',
					},
					{
						label: __( 'A list of rows', 'orillacart' ),
						value: 'list',
					},
				] }
				onChange={ ( layout ) =>
					setAttributes( {
						layout,
					} )
				}
			/>
			<RangeControl
				__next40pxDefaultSize
				label={ __( 'Columns', 'orillacart' ) }
				value={ attributes.columns }
				min={ 1 }
				max={ 6 }
				onChange={ ( columns ) =>
					setAttributes( { columns: columns ?? 3 } )
				}
			/>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Only this category (slug)', 'orillacart' ) }
				help={ __(
					'Empty: every category, with links to choose one.',
					'orillacart'
				) }
				value={ attributes.category }
				onChange={ ( category ) => setAttributes( { category } ) }
			/>
			<TextControl
				__next40pxDefaultSize
				label={ __( 'Only this tag (slug)', 'orillacart' ) }
				help={ __( 'Empty: products with any tag.', 'orillacart' ) }
				value={ attributes.tag }
				onChange={ ( tag ) => setAttributes( { tag } ) }
			/>
			<SelectControl
				__next40pxDefaultSize
				label={ __( 'First sorted by', 'orillacart' ) }
				help={ __( 'Shoppers can sort differently.', 'orillacart' ) }
				value={ attributes.sort }
				options={ [
					{
						label: __(
							'Recommended (the products’ Order)',
							'orillacart'
						),
						value: 'order',
					},
					{
						label: __( 'Newest', 'orillacart' ),
						value: 'newest',
					},
					{
						label: __( 'Name', 'orillacart' ),
						value: 'name',
					},
					{
						label: __( 'Price: low to high', 'orillacart' ),
						value: 'price_asc',
					},
					{
						label: __( 'Price: high to low', 'orillacart' ),
						value: 'price_desc',
					},
				] }
				onChange={ ( sort ) =>
					setAttributes( {
						sort,
					} )
				}
			/>
			<ToggleControl
				label={ __( 'Featured products only', 'orillacart' ) }
				checked={ attributes.featured }
				onChange={ ( featured ) => setAttributes( { featured } ) }
			/>
			<ToggleControl
				label={ __( 'Products on sale only', 'orillacart' ) }
				checked={ attributes.onSale }
				onChange={ ( onSale ) => setAttributes( { onSale } ) }
			/>
		</>
	);
}

registerState(
	'orillacart/products',
	'orillacart-products',
	( { attributes, setAttributes } ) => (
		<ProductsSettings
			attributes={ attributes as ProductsAttributes }
			setAttributes={ setAttributes }
		/>
	)
);
registerPage( 'orillacart/products-list', {
	'orillacart/product-card': __( 'Card of the grid', 'orillacart' ),
	'orillacart/product-row': __( 'Row of the list', 'orillacart' ),
} );
registerState( 'orillacart/product-card', 'orillacart-product-card' );
registerState( 'orillacart/product-row' );
registerState( 'orillacart/products-none' );

registerPart(
	'orillacart/products-sort',
	__( 'Products sort', 'orillacart' ),
	__( 'Shoppers choose here how the products are sorted.', 'orillacart' ),
	( { attributes, setAttributes } ) => (
		<ToggleControl
			label={ __( 'Show the label', 'orillacart' ) }
			help={ __(
				'Hidden, screen readers still say what the choice is.',
				'orillacart'
			) }
			checked={ attributes.showLabel !== false }
			onChange={ ( showLabel ) => setAttributes( { showLabel } ) }
		/>
	)
);
registerPart(
	'orillacart/products-count',
	__( 'Products count', 'orillacart' ),
	__(
		'Says how many products are shown: “Showing 13–24 of 57”.',
		'orillacart'
	)
);
registerPart(
	'orillacart/products-pagination',
	__( 'Products pagination', 'orillacart' ),
	__(
		'The links to the pages of the products, when they fill more than one.',
		'orillacart'
	)
);
registerPart(
	'orillacart/active-filters',
	__( 'Active filters', 'orillacart' ),
	__(
		'The choices that narrow the products, each one removable, with a link that clears them all. Shoppers see it once they choose something.',
		'orillacart'
	)
);
registerPart(
	'orillacart/product-filters',
	__( 'Product filters', 'orillacart' ),
	__(
		'Shoppers narrow the products here by brand, the shop’s filters, price and stock, with how many products each choice leaves.',
		'orillacart'
	)
);
registerPart(
	'orillacart/products-categories',
	__( 'Category links', 'orillacart' ),
	__( 'Links to the shop’s categories, once it has some.', 'orillacart' )
);
registerPart(
	'orillacart/products-layouts',
	__( 'Grid or list switch', 'orillacart' ),
	__(
		'Shoppers choose here whether they see the products in a grid or a list.',
		'orillacart'
	)
);
