import { __ } from '@wordpress/i18n';

import { EMAIL_LABELS } from '../orders/labels';

/** The emails the settings do not turn off, or of which a kind has several. */
const LABELS: Record< string, string > = {
	'order-refunded': __( 'Order refunded in full', 'orillacart' ),
	'order-refunded-in-part': __( 'Order refunded in part', 'orillacart' ),
	'exemption-approved': __( 'Tax exemption approved', 'orillacart' ),
	'exemption-refused': __( 'Tax exemption not approved', 'orillacart' ),
	'account-confirm': __( 'Link to make an account', 'orillacart' ),
	'account-invited': __(
		'Link to make an account, sent by the shop',
		'orillacart'
	),
	'account-exists': __(
		'Sign-up with an email that has an account',
		'orillacart'
	),
	'email-confirmation': __(
		'Link to confirm an email before ordering',
		'orillacart'
	),
	'newsletter-confirm': __(
		'Link to confirm a newsletter sign-up',
		'orillacart'
	),
	'withdrawal-link': __( 'Link to withdraw from an order', 'orillacart' ),
	'withdrawal-received': __( 'Withdrawal received', 'orillacart' ),
};

/**
 * An email's name for the shop.
 *
 * @param name The email, "order-shipped".
 */
export function emailName( name: string ): string {
	return (
		LABELS[ name ] ?? EMAIL_LABELS[ name.replaceAll( '-', '_' ) ] ?? name
	);
}
