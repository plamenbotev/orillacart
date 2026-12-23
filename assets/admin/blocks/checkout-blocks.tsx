/**
 * The checkout page in the editor: the form that takes the order, and the order once it is placed with the parts of
 * it (design 86).
 */
import { __ } from '@wordpress/i18n';

import { registerPage, registerPart, registerState } from './page-blocks';

registerPage( 'orillacart/checkout', {
	'orillacart/checkout-form': __( 'Checkout', 'orillacart' ),
	'orillacart/order': __( 'Order placed', 'orillacart' ),
} );
registerState( 'orillacart/checkout-form', 'orillacart-checkout' );
registerPart(
	'orillacart/checkout-contact',
	__( 'Contact', 'orillacart' ),
	__( 'Who orders: their email, and the way to log in.', 'orillacart' )
);
registerPart(
	'orillacart/checkout-billing-address',
	__( 'Billing address', 'orillacart' ),
	__(
		'Whom the order is for, with your further questions about them.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-business',
	__( 'Business details', 'orillacart' ),
	__(
		'The VAT number and the reference of a business. Nothing when the shop does not ask for them.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-shipping-address',
	__( 'Shipping address', 'orillacart' ),
	__(
		'Where the order goes, when not to the billing address. Nothing for an order that is not shipped.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-note',
	__( 'Order note', 'orillacart' ),
	__( 'A field for the customer’s words about the order.', 'orillacart' )
);
registerPart(
	'orillacart/checkout-questions',
	__( 'Further questions', 'orillacart' ),
	__(
		'What you and your extensions ask about the order. Nothing when there are no such questions.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-account',
	__( 'Account', 'orillacart' ),
	__(
		'An account made with the order. Nothing when the shop makes none.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-items',
	__( 'Checkout items', 'orillacart' ),
	__( 'What is being ordered.', 'orillacart' )
);
registerPart(
	'orillacart/checkout-totals',
	__( 'Checkout totals', 'orillacart' ),
	__( 'What the order comes to, with shipping and taxes.', 'orillacart' )
);
registerPart(
	'orillacart/checkout-coupons',
	__( 'Coupon code', 'orillacart' ),
	__( 'A field for a coupon code, and the codes entered.', 'orillacart' )
);
registerPart(
	'orillacart/checkout-gift-cards',
	__( 'Gift card', 'orillacart' ),
	__(
		'A field for a gift card, and the customer’s store credit.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-shipping',
	__( 'Shipping choice', 'orillacart' ),
	__(
		'The ways to ship the order, and the day or the place it is delivered.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-payment',
	__( 'Payment choice', 'orillacart' ),
	__( 'The ways to pay for the order.', 'orillacart' )
);
registerPart(
	'orillacart/checkout-terms',
	__( 'Terms of sale', 'orillacart' ),
	__(
		'The box that accepts your terms of sale. Nothing when the shop does not ask for it.',
		'orillacart'
	)
);
registerPart(
	'orillacart/checkout-place-order',
	__( 'Order button', 'orillacart' ),
	__(
		'The button that places the order. Its words come from the legal settings.',
		'orillacart'
	)
);

registerState( 'orillacart/order', 'orillacart-receipt' );

registerPart(
	'orillacart/order-thanks',
	__( 'Thank you', 'orillacart' ),
	__(
		'Thanks the customer for the order, or says it was not completed.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-facts',
	__( 'Order facts', 'orillacart' ),
	__(
		'The order’s number, day, status, total and payment, and its invoices.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-notices',
	__( 'Order notices', 'orillacart' ),
	__(
		'How to pay an order that waits for its payment, and a newsletter to confirm. Nothing otherwise.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-pay-now',
	__( 'Pay now', 'orillacart' ),
	__(
		'The ways to pay an order still unpaid. Nothing for one that is paid.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-downloads',
	__( 'Order downloads', 'orillacart' ),
	__(
		'The files bought with the order. Nothing when it has none.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-items',
	__( 'Order items', 'orillacart' ),
	__( 'What was ordered.', 'orillacart' )
);
registerPart(
	'orillacart/order-totals',
	__( 'Order totals', 'orillacart' ),
	__(
		'What the order came to: discounts, shipping, taxes, and what was given back.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-messages',
	__( 'Order messages', 'orillacart' ),
	__( 'The customer’s note, and what the shop wrote to them.', 'orillacart' )
);
registerPart(
	'orillacart/order-addresses',
	__( 'Order addresses', 'orillacart' ),
	__( 'Where the order is billed and sent.', 'orillacart' )
);
registerPart(
	'orillacart/order-delivery',
	__( 'Order delivery', 'orillacart' ),
	__(
		'What was sent and how to follow it, the day chosen for delivery and the pickup point.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-returns',
	__( 'Order returns', 'orillacart' ),
	__(
		'The order’s returns, and asking to send items back while the shop takes them.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-answers',
	__( 'Order answers', 'orillacart' ),
	__(
		'What the customer answered to your further questions at the checkout.',
		'orillacart'
	)
);
registerPart(
	'orillacart/order-again',
	__( 'Order again', 'orillacart' ),
	__( 'A button that puts the same items in the cart again.', 'orillacart' )
);
