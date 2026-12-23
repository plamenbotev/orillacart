/**
 * Puts the shop's blocks in the editor's inserter. The server registers them and renders them on the site
 * (BlockDefinition); in the editor they show a placeholder, since they display one shopper's cart or account.
 */
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { registerBlockType } from '@wordpress/blocks';
import {
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ServerSideRender from '@wordpress/server-side-render';

import { TermTokens } from '../shared/CatalogTokens';
import { useTerms } from './choices';
import './product-blocks';
import './shop-blocks';
import './listing-blocks';
import './site-blocks';
import './cart-blocks';
import './checkout-blocks';
import './account-blocks';

type SearchAttributes = { placeholder: string };

type CategoriesAttributes = {
	source: 'top' | 'below' | 'chosen';
	parent: number;
	include: number[];
	followPage: boolean;
	columns: number;
	showImage: boolean;
	showCount: boolean;
	showEmpty: boolean;
};

const notes: Record< string, string > = {
	'orillacart/recently-viewed': __(
		'Shoppers see the products they viewed lately here, which their browser keeps. Product pages show them by themselves.',
		'orillacart'
	),
	'orillacart/currency-switcher': __(
		'Shoppers choose the currency they see prices and pay in here, among those the shop offers (Settings → Currencies). It shows nothing while the shop offers only its own.',
		'orillacart'
	),
	'orillacart/legal-notice': __(
		'Shows who sells: the name, address, contacts, registration and VAT number given in Settings → Invoices.',
		'orillacart'
	),
	'orillacart/withdrawal': __(
		'Customers withdraw from a purchase here, without logging in, and get a confirmation by email at once, as the EU asks of online shops.',
		'orillacart'
	),
	'orillacart/shipping-payment': __(
		'Shows where the shop ships and what it costs, and the ways to pay, as the shop has them now.',
		'orillacart'
	),
};

function Note( { name }: { name: string } ) {
	return (
		<div { ...useBlockProps() }>
			<Placeholder
				label={ name.replace( 'orillacart/', '' ) }
				instructions={ notes[ name ] ?? '' }
			/>
		</div>
	);
}

function MiniCartEdit( {
	attributes,
	setAttributes,
}: {
	attributes: { showButtons: boolean };
	setAttributes: ( next: { showButtons: boolean } ) => void;
} ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Mini cart', 'orillacart' ) }>
					<ToggleControl
						label={ __( 'Show buttons', 'orillacart' ) }
						help={ __(
							'How many items are in the cart, with buttons to the cart and the checkout: for sidebars. Off: a compact link for headers.',
							'orillacart'
						) }
						checked={ attributes.showButtons }
						onChange={ ( showButtons ) =>
							setAttributes( { showButtons } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Placeholder
				label={ __( 'Mini cart', 'orillacart' ) }
				instructions={
					attributes.showButtons
						? __(
								'How many items are in the cart, with buttons to the cart and the checkout.',
								'orillacart'
							)
						: __(
								'A link to the cart with the number of items in it.',
								'orillacart'
							)
				}
			/>
		</div>
	);
}

function SearchEdit( {
	attributes,
	setAttributes,
}: {
	attributes: SearchAttributes;
	setAttributes: ( next: Partial< SearchAttributes > ) => void;
} ) {
	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Product search', 'orillacart' ) }>
					<TextControl
						__next40pxDefaultSize
						label={ __( 'Placeholder', 'orillacart' ) }
						value={ attributes.placeholder }
						onChange={ ( placeholder ) =>
							setAttributes( { placeholder } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<Placeholder
				label={ __( 'Product search', 'orillacart' ) }
				instructions={ __(
					'A search box that lists the matching products on the shop page.',
					'orillacart'
				) }
			/>
		</div>
	);
}

function CategoriesEdit( {
	attributes,
	setAttributes,
}: {
	attributes: CategoriesAttributes;
	setAttributes: ( next: Partial< CategoriesAttributes > ) => void;
} ) {
	const categories = useTerms( 'orillacart_category' );

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'Product categories', 'orillacart' ) }>
					<SelectControl
						__next40pxDefaultSize
						label={ __( 'Show', 'orillacart' ) }
						value={ attributes.source }
						options={ [
							{
								label: __( 'The top categories', 'orillacart' ),
								value: 'top',
							},
							{
								label: __(
									'The categories below one',
									'orillacart'
								),
								value: 'below',
							},
							{
								label: __(
									'The categories I choose',
									'orillacart'
								),
								value: 'chosen',
							},
						] }
						onChange={ ( source ) =>
							setAttributes( {
								source,
							} )
						}
					/>
					{ attributes.source === 'below' && (
						<SelectControl
							__next40pxDefaultSize
							label={ __( 'Below', 'orillacart' ) }
							value={ String( attributes.parent ) }
							options={ [
								{
									label: __(
										'Choose a category',
										'orillacart'
									),
									value: '0',
								},
								...categories.map( ( category ) => ( {
									label: category.name,
									value: String( category.id ),
								} ) ),
							] }
							onChange={ ( parent ) =>
								setAttributes( {
									parent: Number.parseInt( parent, 10 ) || 0,
								} )
							}
						/>
					) }
					{ attributes.source === 'chosen' && (
						<TermTokens
							label={ __( 'Categories', 'orillacart' ) }
							help={ __(
								'Shown in the order chosen.',
								'orillacart'
							) }
							terms={ categories }
							ids={ attributes.include }
							onChange={ ( include ) =>
								setAttributes( { include } )
							}
						/>
					) }
					<ToggleControl
						label={ __(
							'On a category’s page, the categories below it',
							'orillacart'
						) }
						help={ __(
							'In a category template or a sidebar: shoppers go further into the category they are in.',
							'orillacart'
						) }
						checked={ attributes.followPage }
						onChange={ ( followPage ) =>
							setAttributes( { followPage } )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						label={ __( 'Columns', 'orillacart' ) }
						value={ attributes.columns }
						min={ 1 }
						max={ 6 }
						onChange={ ( columns ) =>
							setAttributes( { columns: columns ?? 4 } )
						}
					/>
					<ToggleControl
						label={ __( 'Show pictures', 'orillacart' ) }
						checked={ attributes.showImage }
						onChange={ ( showImage ) =>
							setAttributes( { showImage } )
						}
					/>
					<ToggleControl
						label={ __( 'Show how many products', 'orillacart' ) }
						checked={ attributes.showCount }
						onChange={ ( showCount ) =>
							setAttributes( { showCount } )
						}
					/>
					<ToggleControl
						label={ __(
							'Show categories without products',
							'orillacart'
						) }
						checked={ attributes.showEmpty }
						onChange={ ( showEmpty ) =>
							setAttributes( { showEmpty } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<ServerSideRender
				block="orillacart/product-categories"
				attributes={ attributes }
				EmptyResponsePlaceholder={ () => (
					<Placeholder
						label={ __( 'Product categories', 'orillacart' ) }
						instructions={ __(
							'No categories with products to show here yet.',
							'orillacart'
						) }
					/>
				) }
			/>
		</div>
	);
}

// Title, icon and attributes come from the server's registration.
registerBlockType( 'orillacart/mini-cart', {
	edit: MiniCartEdit,
	save: () => null,
} as never );
registerBlockType< CategoriesAttributes >( 'orillacart/product-categories', {
	edit: CategoriesEdit,
	save: () => null,
} as never );
registerBlockType< SearchAttributes >( 'orillacart/product-search', {
	edit: SearchEdit,
	save: () => null,
} as never );
for ( const name of Object.keys( notes ) ) {
	registerBlockType( name, {
		edit: () => <Note name={ name } />,
		save: () => null,
	} as never );
}
