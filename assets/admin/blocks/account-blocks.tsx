/**
 * The customer's account in the editor (design 86): what a visitor sees, and what a customer does, with a block for
 * each of its sections.
 */
import { __ } from '@wordpress/i18n';

import { registerPage, registerPart, registerState } from './page-blocks';

registerPage(
	'orillacart/account',
	{
		'orillacart/account-visitor': __( 'Logged out', 'orillacart' ),
		'orillacart/account-customer': __( 'Logged in', 'orillacart' ),
	},
	'orillacart-account'
);
registerState( 'orillacart/account-visitor' );
registerState( 'orillacart/account-customer' );
registerPage( 'orillacart/account-sections', {
	'orillacart/account-orders': __( 'Orders', 'orillacart' ),
	'orillacart/account-order': __( 'One order', 'orillacart' ),
	'orillacart/account-downloads': __( 'Downloads', 'orillacart' ),
	'orillacart/account-addresses': __( 'Addresses', 'orillacart' ),
	'orillacart/account-emails': __( 'Emails', 'orillacart' ),
	'orillacart/account-wishlist': __( 'Wishlist', 'orillacart' ),
	'orillacart/account-assistants': __( 'Assistants', 'orillacart' ),
	'orillacart/account-tax-exemptions': __( 'Tax exemption', 'orillacart' ),
} );
registerState( 'orillacart/account-orders' );
registerState( 'orillacart/account-order' );
registerState( 'orillacart/account-downloads' );
registerState( 'orillacart/account-addresses' );
registerState( 'orillacart/account-emails' );
registerState( 'orillacart/account-wishlist' );
registerState( 'orillacart/account-assistants' );
registerState( 'orillacart/account-tax-exemptions' );

registerPart(
	'orillacart/account-login',
	__( 'Log in', 'orillacart' ),
	__( 'The log-in of your customers.', 'orillacart' )
);
registerPart(
	'orillacart/account-register',
	__( 'Make an account', 'orillacart' ),
	__( 'Asks for an account. Nothing when the shop makes none.', 'orillacart' )
);
registerPart(
	'orillacart/account-find-order',
	__( 'Find an order', 'orillacart' ),
	__( 'Emails the link to an order placed without an account.', 'orillacart' )
);
registerPart(
	'orillacart/account-menu',
	__( 'Account menu', 'orillacart' ),
	__( 'The sections of the account, and the way to log out.', 'orillacart' )
);
registerPart(
	'orillacart/account-order-list',
	__( 'Order list', 'orillacart' ),
	__( 'The customer’s orders, a page of them at a time.', 'orillacart' )
);
registerPart(
	'orillacart/account-order-heading',
	__( 'Order heading', 'orillacart' ),
	__(
		'The number of the order, and the way back to all orders.',
		'orillacart'
	)
);
registerPart(
	'orillacart/account-files',
	__( 'Bought files', 'orillacart' ),
	__(
		'The files the customer bought, with how long they can be downloaded.',
		'orillacart'
	)
);
registerPart(
	'orillacart/account-address-book',
	__( 'Address book', 'orillacart' ),
	__( 'The customer’s saved addresses, and a form for each.', 'orillacart' )
);
registerPart(
	'orillacart/account-email-choices',
	__( 'Email choices', 'orillacart' ),
	__(
		'Whether the customer gets the newsletter and reminders of a cart they left.',
		'orillacart'
	)
);
registerPart(
	'orillacart/account-assistant-list',
	__( 'Linked assistants', 'orillacart' ),
	__(
		'The assistants that may shop as the customer. Nothing when they linked none.',
		'orillacart'
	)
);
registerPart(
	'orillacart/account-tax-certificates',
	__( 'Tax certificates', 'orillacart' ),
	__(
		'The customer’s tax exemption certificates, and the form to send one.',
		'orillacart'
	)
);
