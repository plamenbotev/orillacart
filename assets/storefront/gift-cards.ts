/**
 * Gift cards and store credit at checkout: entering and removing a code, and paying with store credit, go to the
 * API, then the page shows its totals anew. A code that cannot pay says why.
 */
import { __ } from '@wordpress/i18n';

import { api } from './api';
import { bindCodeBox, refreshed } from './code-box';
import { send } from './send';
import { failure, showMessage } from './dom';

/**
 * @param scope   The checkout form; the gift card box is inside it.
 * @param refresh Shows the totals anew after a change.
 */
export function bindGiftCards(
	scope: HTMLElement,
	refresh: () => Promise< void >
): void {
	bindCodeBox( scope, refresh, {
		box: 'data-orillacart-gift-cards',
		field: 'data-orillacart-gift-card-code',
		apply: 'data-orillacart-apply-gift-card',
		remove: 'data-orillacart-remove-gift-card',
		path: '/cart/gift-cards',
		empty: __( 'Enter the code of the gift card.', 'orillacart' ),
	} );

	bindStoreCredit( scope, refresh );
}

/**
 * Paying with store credit: the box's checkbox, turned back when the shop refuses.
 * @param scope   The checkout form.
 * @param refresh Shows the totals anew after a change.
 */
function bindStoreCredit(
	scope: HTMLElement,
	refresh: () => Promise< void >
): void {
	scope.addEventListener( 'change', async ( event ) => {
		const target = event.target;
		if (
			! ( target instanceof HTMLInputElement ) ||
			! target.matches( '[data-orillacart-store-credit]' )
		) {
			return;
		}
		const result = await send( target, () =>
			api( 'PUT', '/cart/store-credit', { use: target.checked } )
		);
		if ( result === null ) {
			return;
		}
		const box = target.closest( '[data-orillacart-gift-cards]' );
		if ( ! result.ok ) {
			target.checked = ! target.checked;
			showMessage( box, failure( result ), 'error' );
			return;
		}
		await refreshed( box, refresh );
	} );
}
