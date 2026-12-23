/**
 * The cart page in the editor: with items and empty, and the parts of the first (design 86).
 */
import { TextControl, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import { registerPage, registerPart, registerState } from './page-blocks';

registerPage(
	'orillacart/cart',
	{
		'orillacart/filled-cart': __( 'Cart with items', 'orillacart' ),
		'orillacart/empty-cart': __( 'Empty cart', 'orillacart' ),
	},
	'orillacart-cart'
);
registerState( 'orillacart/filled-cart' );
registerState( 'orillacart/empty-cart' );

registerPart(
	'orillacart/cart-items',
	__( 'Cart items', 'orillacart' ),
	__(
		'What is in the cart, with quantities and a way to remove each.',
		'orillacart'
	)
);
registerPart(
	'orillacart/cart-totals',
	__( 'Cart totals', 'orillacart' ),
	__(
		'What the cart comes to, with the tax and shipping estimated so far.',
		'orillacart'
	)
);
registerPart(
	'orillacart/cart-notices',
	__( 'Cart notices', 'orillacart' ),
	__(
		'How much more the least order or free shipping needs, and why the cart cannot be ordered. It shows nothing otherwise.',
		'orillacart'
	)
);
registerPart(
	'orillacart/cart-coupons',
	__( 'Cart coupons', 'orillacart' ),
	__( 'The coupon codes entered, and the field for another.', 'orillacart' )
);
registerPart(
	'orillacart/cart-actions',
	__( 'Cart buttons', 'orillacart' ),
	__( 'The way to the checkout, and back to the shop.', 'orillacart' ),
	( { attributes, setAttributes } ) => (
		<ToggleControl
			label={ __( 'Show “Continue shopping”', 'orillacart' ) }
			checked={ attributes.showShop !== false }
			onChange={ ( showShop ) => setAttributes( { showShop } ) }
		/>
	)
);
registerPart(
	'orillacart/cart-cross-sells',
	__( 'Products to add', 'orillacart' ),
	__(
		'The cross-sells of the products in the cart, as chosen on each product. It shows nothing when they have none.',
		'orillacart'
	),
	( { attributes, setAttributes } ) => (
		<TextControl
			__next40pxDefaultSize
			label={ __( 'Heading', 'orillacart' ) }
			placeholder={ __( 'You may also need', 'orillacart' ) }
			value={
				typeof attributes.title === 'string' ? attributes.title : ''
			}
			onChange={ ( title ) => setAttributes( { title } ) }
		/>
	)
);
