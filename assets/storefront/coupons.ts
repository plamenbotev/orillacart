/**
 * Coupon codes on the cart and checkout: applying and removing a code goes to the API, then the page shows its
 * prices anew. A code that does not hold says why.
 */
import { __ } from '@wordpress/i18n';

import { bindCodeBox } from './code-box';

/**
 * @param scope   The cart region's document or the checkout form; the coupon field is inside it.
 * @param refresh Shows the prices anew after a change.
 */
export function bindCoupons(
	scope: Document | HTMLElement,
	refresh: () => Promise< void >
): void {
	bindCodeBox( scope, refresh, {
		box: 'data-orillacart-coupons',
		field: 'data-orillacart-coupon-code',
		apply: 'data-orillacart-apply-coupon',
		remove: 'data-orillacart-remove-coupon',
		path: '/cart/coupons',
		empty: __( 'Enter a code.', 'orillacart' ),
	} );
}
