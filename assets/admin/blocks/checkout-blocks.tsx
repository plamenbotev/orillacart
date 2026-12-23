/**
 * The checkout page in the editor: the form that takes the order, and the order once it is placed with the parts of
 * it (design 86).
 */
import { __ } from '@wordpress/i18n';

import {
	registerPage,
	registerPart,
	registerState,
	registerWhole,
} from './page-blocks';

registerPage( 'orillacart/checkout', {
	'orillacart/checkout-form': __( 'Checkout', 'orillacart' ),
	'orillacart/order': __( 'Order placed', 'orillacart' ),
} );
registerWhole(
	'orillacart/checkout-form',
	__( 'Checkout', 'orillacart' ),
	__( 'Shoppers enter their addresses and pay here.', 'orillacart' )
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
